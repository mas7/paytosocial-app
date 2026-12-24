<?php

use App\Modules\Publishing\Actions\ReconcilePublishingTarget;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Events\PostPublished;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Jobs\ConfirmPublishingTargetJob;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\MediaUnavailable;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

/** @param array<string, FakePublisher> $publishers */
function usePublishers(array $publishers): void
{
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: $publishers));
}

function publishUrl(WorkspaceMember $member, Post $post): string
{
    return "/api/v1/workspaces/{$member->workspace_id}/posts/{$post->id}/publish";
}

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $this->linkedin = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
    $this->post = Post::factory()->forChannel($this->twitter)->forChannel($this->linkedin)->create([
        'workspace_id' => $this->owner->workspace_id,
        'user_id' => $this->owner->user_id,
        'content' => 'Launch day',
    ]);
});

it('publishes every target and marks the post published', function () {
    Event::fake([PostPublished::class, PostPublishFailed::class]);
    usePublishers(['twitter' => $twitter = FakePublisher::publishing('tweet-1'), 'linkedin' => $linkedin = FakePublisher::publishing('share-1')]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.targets.0.status', 'published')
        ->assertJsonPath('data.targets.0.external_post_id', 'tweet-1')
        ->assertJsonPath('data.targets.1.external_url', 'https://social.test/share-1');

    expect($twitter->calls)->toHaveCount(1)
        ->and($twitter->calls[0]['payload']->content)->toBe('Launch day')
        ->and($linkedin->calls)->toHaveCount(1)
        ->and($this->post->fresh()->published_at)->not->toBeNull()
        ->and(PublishingTarget::query()->first()->activities->pluck('type.value')->all())->toBe(['claimed', 'published']);
    Event::assertDispatchedTimes(PostPublished::class, 2);
    Event::assertNotDispatched(PostPublishFailed::class);
});

it('lets invited members publish through the owner plan and refuses viewers', function () {
    usePublishers(['twitter' => FakePublisher::publishing(), 'linkedin' => FakePublisher::publishing()]);
    $member = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);
    $viewer = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'viewer']);

    $this->actingAs($viewer->user)->postJson(publishUrl($viewer, $this->post))->assertForbidden();
    $this->actingAs($member->user)->postJson(publishUrl($member, $this->post))
        ->assertAccepted()->assertJsonPath('data.status', 'published');
});

it('passes each target its own platform settings', function () {
    $tiktok = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'tiktok']);
    $post = Post::factory()->forChannel($tiktok, ['platform_settings' => ['privacy_level' => 'SELF_ONLY']])->create(['workspace_id' => $this->owner->workspace_id]);
    usePublishers(['tiktok' => $publisher = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))->assertAccepted();

    expect($publisher->calls[0]['payload']->platformSettings)->toBe(['privacy_level' => 'SELF_ONLY']);
});

it('marks a rejected target failed and keeps the others published', function () {
    usePublishers(['twitter' => new FakePublisher(new PermanentPlatformFailure), 'linkedin' => FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.status', 'partially_published')
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', 'PLATFORM_REQUEST_FAILED')
        ->assertJsonPath('data.targets.1.status', 'published');
});

it('fails a target when the provider refuses the post before publishing anything', function (Throwable $exception, string $errorCode) {
    usePublishers(['twitter' => new FakePublisher($exception), 'linkedin' => FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', $errorCode);
})->with([
    'invalid request' => [fn () => new InvalidPublishRequest('TikTok posts need a video.'), 'PUBLISH_REQUEST_INVALID'],
    'media unavailable' => [fn () => new MediaUnavailable, 'MEDIA_UNAVAILABLE'],
    'upload interrupted' => [fn () => new PublicationNotStarted(new TemporaryPlatformFailure), 'PLATFORM_UPLOAD_FAILED'],
]);

it('never retries a target whose outcome is unknown', function () {
    usePublishers(['twitter' => $twitter = new FakePublisher(new TemporaryPlatformFailure), 'linkedin' => $linkedin = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'reconciliation_required');

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))->assertAccepted();

    expect($twitter->calls)->toHaveCount(1)->and($linkedin->calls)->toHaveCount(1);
});

it('retries only failed targets and never republishes published ones', function () {
    $attempts = 0;
    usePublishers([
        'twitter' => $twitter = new FakePublisher(function () use (&$attempts): PublishResult {
            return ++$attempts === 1 ? throw new PermanentPlatformFailure : new PublishResult('tweet-2', 'https://social.test/tweet-2');
        }),
        'linkedin' => $linkedin = FakePublisher::publishing(),
    ]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))->assertJsonPath('data.status', 'partially_published');
    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.targets.0.attempts', 2);

    expect($twitter->calls)->toHaveCount(2)
        ->and($twitter->calls[0]['key'])->not->toBe($twitter->calls[1]['key'])
        ->and($linkedin->calls)->toHaveCount(1);
});

it('retries only the failed targets it is given and leaves the other failures as they are', function () {
    $instagram = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'instagram']);
    $post = Post::factory()
        ->forChannel($this->twitter, ['status' => 'published', 'external_post_id' => 'tweet-1'])
        ->forChannel($this->linkedin, ['status' => 'failed', 'error_code' => 'PLATFORM_REQUEST_FAILED'])
        ->forChannel($instagram, ['status' => 'failed', 'error_code' => 'PLATFORM_UPLOAD_FAILED'])
        ->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->owner->user_id, 'status' => 'partially_published']);
    usePublishers([
        'twitter' => $twitter = FakePublisher::publishing(),
        'linkedin' => $linkedin = FakePublisher::publishing(),
        'instagram' => $ig = FakePublisher::publishing('ig-1'),
    ]);
    $igTarget = $post->targets()->where('channel_id', $instagram->id)->firstOrFail();

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post), ['target_ids' => [$igTarget->id]])
        ->assertAccepted()
        ->assertJsonPath('data.status', 'partially_published');

    expect($ig->calls)->toHaveCount(1)
        ->and($linkedin->calls)->toHaveCount(0)
        ->and($twitter->calls)->toHaveCount(0)
        ->and($igTarget->fresh()->status->value)->toBe('published')
        ->and($post->targets()->where('channel_id', $this->linkedin->id)->firstOrFail()->status->value)->toBe('failed');
});

it('refuses to retry a target on its own unless it failed and belongs to the post', function (Closure $target) {
    $failed = Post::factory()
        ->forChannel($this->twitter, ['status' => 'published'])
        ->forChannel($this->linkedin, ['status' => 'failed'])
        ->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->owner->user_id, 'status' => 'partially_published']);
    usePublishers(['twitter' => $twitter = FakePublisher::publishing(), 'linkedin' => $linkedin = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $failed), ['target_ids' => [$target($failed, $this)]])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', fn (array $errors): bool => $errors['target_ids.0'][0] === 'Only this post\'s failed channels can be retried on their own.');

    expect($twitter->calls)->toHaveCount(0)->and($linkedin->calls)->toHaveCount(0);
})->with([
    'a published target' => [fn (Post $post, $test) => $post->targets()->where('channel_id', $test->twitter->id)->value('id')],
    'another post\'s target' => [fn (Post $post, $test) => $test->post->targets()->value('id')],
]);

it('treats publishing an already published post as a no-op', function () {
    usePublishers(['twitter' => $twitter = FakePublisher::publishing(), 'linkedin' => $linkedin = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))->assertAccepted();
    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()->assertJsonPath('data.status', 'published');

    expect($twitter->calls)->toHaveCount(1)->and($linkedin->calls)->toHaveCount(1);
});

it('fails a target without calling the provider when its channel was removed', function () {
    $this->twitter->delete();
    usePublishers(['twitter' => $twitter = FakePublisher::publishing(), 'linkedin' => FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', 'ACCOUNT_DISCONNECTED');

    expect($twitter->calls)->toBe([]);
});

it('fails a target with a code saying why its channel cannot be published to', function (Closure $breakChannel, string $code) {
    $breakChannel($this->twitter);
    usePublishers(['twitter' => $twitter = FakePublisher::publishing(), 'linkedin' => FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $this->post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', $code);

    expect($twitter->calls)->toBe([]);
})->with([
    'lost access' => [fn (Channel $channel) => $channel->update(['status' => 'lost_access']), 'CHANNEL_LOST_ACCESS'],
    'login needs reconnecting' => [fn (Channel $channel) => $channel->socialConnection()->update(['status' => 'needs_reconnect']), 'CHANNEL_NEEDS_RECONNECT'],
]);

it('fails a target without calling the provider when its media is not workspace media', function () {
    $post = Post::factory()->forChannel($this->twitter)->create([
        'workspace_id' => $this->owner->workspace_id,
        'media_urls' => ['http://169.254.169.254/latest/meta-data'],
    ]);
    usePublishers(['twitter' => $twitter = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', 'MEDIA_NOT_ALLOWED');

    expect($twitter->calls)->toBe([]);
});

it('refreshes an expiring token before publishing', function () {
    $this->twitter->official->socialConnection->update(['access_token_expires_at' => now()->addMinute(), 'refresh_token' => 'refresh-1']);
    $post = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id]);
    $refresher = new class implements RefreshesSocialTokens
    {
        public function refresh(TokenSet $tokens): TokenSet
        {
            return new TokenSet('fresh-token', 'refresh-2', now()->addHour()->toImmutable(), null);
        }
    };
    $twitter = FakePublisher::publishing();
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        refreshProviders: ['twitter' => $refresher],
        publisherProviders: ['twitter' => $twitter],
    ));

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))
        ->assertAccepted()->assertJsonPath('data.targets.0.status', 'published');

    expect($this->twitter->official->socialConnection->fresh()->access_token)->toBe('fresh-token')
        ->and($twitter->calls[0]['channel']->accessToken())->toBe('fresh-token')
        ->and($twitter->calls)->toHaveCount(1);
});

it('fails a target whose expiring token cannot be refreshed', function () {
    $facebook = Channel::factory()->connected(['access_token_expires_at' => now()->addMinute()])->create([
        'workspace_id' => $this->owner->workspace_id,
        'platform' => 'facebook',
    ]);
    $post = Post::factory()->forChannel($facebook)->create(['workspace_id' => $this->owner->workspace_id]);
    usePublishers(['facebook' => $publisher = FakePublisher::publishing()]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))
        ->assertAccepted()
        ->assertJsonPath('data.targets.0.status', 'failed')
        ->assertJsonPath('data.targets.0.error_code', 'PLATFORM_AUTHENTICATION_EXPIRED');

    expect($publisher->calls)->toBe([]);
});

it('keeps asynchronous publications processing until the provider confirms them', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    $post = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id]);
    usePublishers(['twitter' => $twitter = new FakePublisher(PublishResult::processing('publish-9'), new PublishResult('video-9', 'https://social.test/video-9'))]);

    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))
        ->assertAccepted()
        ->assertJsonPath('data.status', 'publishing')
        ->assertJsonPath('data.targets.0.status', 'processing');

    $target = $post->targets()->firstOrFail();
    app(ReconcilePublishingTarget::class)->execute($target->id);

    expect($twitter->confirmations)->toBe(['publish-9'])
        ->and($target->fresh()->status->value)->toBe('published')
        ->and($target->fresh()->external_post_id)->toBe('video-9')
        ->and($post->fresh()->status->value)->toBe('published');
});

it('fails a processing target when the provider reports the publication failed', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    $post = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id]);
    usePublishers(['twitter' => new FakePublisher(PublishResult::processing('publish-9'), new PermanentPlatformFailure)]);
    $this->actingAs($this->owner->user)->postJson(publishUrl($this->owner, $post))->assertAccepted();
    $target = $post->targets()->firstOrFail();

    app(ReconcilePublishingTarget::class)->execute($target->id);

    expect($target->fresh()->status->value)->toBe('failed')
        ->and($target->fresh()->error_code)->toBe('PLATFORM_REQUEST_FAILED')
        ->and($post->fresh()->status->value)->toBe('failed');
});

it('lets a member resolve a target whose outcome is unknown', function (string $outcome, string $status) {
    $post = Post::factory()->forChannel($this->twitter, ['status' => 'reconciliation_required'])->create([
        'workspace_id' => $this->owner->workspace_id,
        'status' => 'failed',
    ]);
    $target = $post->targets()->firstOrFail();

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/publishing-targets/{$target->id}/resolve", array_filter([
            'outcome' => $outcome,
            'external_url' => $outcome === 'published' ? 'https://social.test/found-it' : null,
        ]))
        ->assertOk()
        ->assertJsonPath('data.targets.0.status', $status);

    expect($target->activities()->latest('id')->first()->type->value)->toBe('resolved');
})->with([
    'it went live' => ['published', 'published'],
    'it did not' => ['not_published', 'failed'],
]);

it('only resolves targets whose outcome is unknown', function () {
    $post = Post::factory()->forChannel($this->twitter, ['status' => 'published'])->create(['workspace_id' => $this->owner->workspace_id, 'status' => 'published']);
    $target = $post->targets()->firstOrFail();

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/publishing-targets/{$target->id}/resolve", ['outcome' => 'not_published'])
        ->assertConflict();
});
