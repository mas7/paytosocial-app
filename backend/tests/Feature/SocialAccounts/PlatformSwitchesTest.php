<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalRole;
use App\Modules\PlatformAccess\Models\InternalAuditLog;
use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Database\Seeders\InternalRoleSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\FakeOAuthProvider;
use Tests\Support\FakePublisher;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

const X_UNAVAILABLE = "Twitter / X isn't available on PayToSocial right now.";

beforeEach(function () {
    OAuthBrowser::use($this);
    $this->seed(InternalRoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(InternalRole::SuperAdmin->value);
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
});

function disableX(): void
{
    PlatformSetting::query()->updateOrCreate(['platform' => 'twitter'], ['enabled' => false]);
}

describe('staff switches', function () {
    it('lists every platform with its switch and whether it is built', function () {
        disableX();

        $platforms = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/platforms')->assertOk()->json('data.platforms'))->keyBy('platform');

        expect($platforms->keys()->sort()->values()->all())->toBe(collect(SocialPlatform::cases())->map->value->sort()->values()->all())
            ->and($platforms['twitter'])->toMatchArray(['name' => 'Twitter / X', 'enabled' => false, 'available' => true])
            ->and($platforms['linkedin'])->toMatchArray(['enabled' => true, 'available' => true])
            ->and($platforms['snapchat'])->toMatchArray(['available' => false]);
    });

    it('turns a platform off and on, and audits who did it', function () {
        $this->actingAs($this->admin)->patchJson('/api/v1/admin/platforms/twitter', ['enabled' => false])
            ->assertOk()->assertJsonPath('data.platform', 'twitter')->assertJsonPath('data.enabled', false);

        expect(PlatformSetting::query()->find('twitter'))->enabled->toBeFalse()->updated_by->toBe($this->admin->id);
        $audit = InternalAuditLog::query()->latest('id')->firstOrFail();
        expect($audit->target_type)->toBe('social_platform')->and($audit->target_id)->toBe('twitter');

        $this->actingAs($this->admin)->patchJson('/api/v1/admin/platforms/twitter', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);
    });

    it('refuses to switch on a platform that is not built yet', function () {
        $this->actingAs($this->admin)->patchJson('/api/v1/admin/platforms/snapchat', ['enabled' => true])
            ->assertUnprocessable()->assertJsonPath('error.details.errors.enabled.0', "Snapchat isn't available yet.");
    });

    it('keeps the switches away from staff without the permission and from customers', function (Closure $actor) {
        $user = $actor();

        $this->actingAs($user)->getJson('/api/v1/admin/platforms')->assertForbidden();
        $this->actingAs($user)->patchJson('/api/v1/admin/platforms/twitter', ['enabled' => false])->assertForbidden();
        expect(PlatformSetting::query()->count())->toBe(0);
    })->with([
        'support staff' => [fn () => tap(User::factory()->create())->assignRole(InternalRole::Support->value)],
        'workspace owner' => [fn () => test()->owner->user],
    ]);
});

describe('customers', function () {
    it('offers only switched-on platforms to connect, and marks the ones not built yet', function () {
        disableX();

        $platforms = collect($this->actingAs($this->owner->user)->getJson("/api/v1/workspaces/{$this->owner->workspace_id}/social-accounts/platforms")
            ->assertOk()->json('data.platforms'))->keyBy('platform');

        expect($platforms->has('twitter'))->toBeFalse()
            ->and($platforms['linkedin'])->toMatchArray(['name' => 'LinkedIn', 'connectable' => true])
            ->and($platforms['snapchat'])->toMatchArray(['connectable' => false]);
    });

    it('will not start or finish a connection to a switched-off platform', function () {
        FakeOAuthProvider::forTwitter();
        $state = app(BeginSocialOAuth::class)->execute($this->owner->user, $this->owner->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN, '/dashboard/accounts')['state'];
        disableX();

        $this->actingAs($this->owner->user)->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/social-accounts/oauth/twitter")
            ->assertConflict()->assertJsonPath('error.code', 'PLATFORM_DISABLED')->assertJsonPath('error.message', X_UNAVAILABLE);
        $this->get('/api/v1/social-accounts/oauth/twitter/callback?state='.$state.'&code=authorization-code')
            ->assertRedirectContains('error=PLATFORM_DISABLED');

        expect(Channel::query()->count())->toBe(0);
    });

    it('hides channels on a switched-off platform from the dashboard and the public API', function () {
        $x = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
        $linkedIn = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
        $rawKey = 'ptsl_live_'.Str::random(20);
        WorkspaceApiKey::factory()->create(['workspace_id' => $this->owner->workspace_id, 'key_hash' => hash('sha256', $rawKey), 'scopes' => ['accounts:read']]);
        disableX();

        $dashboard = $this->actingAs($this->owner->user)->getJson("/api/v1/workspaces/{$this->owner->workspace_id}/channels")->assertOk();
        expect(collect($dashboard->json('data.channels'))->pluck('id')->all())->toBe([$linkedIn->id]);

        auth()->forgetGuards();
        $api = $this->withToken($rawKey)->getJson('/api/v1/channels')->assertOk();
        expect(collect($api->json('data.channels'))->pluck('id')->all())->toBe([$linkedIn->id])
            ->and(json_encode($api->json()))->not->toContain($x->id);
    });

    it('refuses a new post to a channel on a switched-off platform', function () {
        $x = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
        disableX();

        $this->actingAs($this->owner->user)->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts", [
            'content' => 'Hello',
            'targets' => [['channel_id' => $x->id]],
        ])->assertUnprocessable()->assertJsonPath('error.details.errors', fn (array $errors): bool => $errors['targets.0.channel_id'] === [X_UNAVAILABLE]);
    });

    it('fails a scheduled target on a switched-off platform without calling it, and still publishes the others', function () {
        $x = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
        $linkedIn = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
        $post = Post::factory()->forChannel($x)->forChannel($linkedIn)->create(['workspace_id' => $this->owner->workspace_id]);
        app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: [
            'twitter' => $xPublisher = FakePublisher::publishing('tweet-1'),
            'linkedin' => $linkedInPublisher = FakePublisher::publishing('share-1'),
        ]));
        disableX();

        foreach ($post->targets as $target) {
            app(PublishTarget::class)->execute($target->id, (string) Str::uuid());
        }

        $targets = $post->targets()->get()->keyBy('platform');
        expect($targets['twitter']->status->value)->toBe('failed')
            ->and($targets['twitter']->error_code)->toBe('PLATFORM_DISABLED')
            ->and($targets['twitter']->error_message)->toBe(X_UNAVAILABLE)
            ->and($xPublisher->calls)->toBe([])
            ->and($targets['linkedin']->status->value)->toBe('published')
            ->and($linkedInPublisher->calls)->toHaveCount(1);
    });
});
