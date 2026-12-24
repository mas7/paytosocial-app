<?php

use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\FakePublisher;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $account = Channel::factory()->create(['workspace_id' => $owner->workspace_id, 'platform' => 'twitter']);
    $this->post = Post::factory()->forChannel($account)->create(['workspace_id' => $owner->workspace_id]);
    $this->publisher = FakePublisher::publishing('tweet-1');
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $this->publisher]));
});

// Each attempt claims the target under a row lock first, so concurrent workers
// serialize and only the first claim reaches the provider. PHPUnit cannot run
// them in parallel; this replays 50 attempts against that lock-protected path.
it('delivers a target to the provider exactly once across 50 attempts', function () {
    $target = $this->post->targets()->firstOrFail();

    foreach (range(1, 50) as $ignored) {
        app(PublishTarget::class)->execute($target->id, (string) Str::uuid());
    }

    $target->refresh();
    expect($this->publisher->calls)->toHaveCount(1)
        ->and($target->external_post_id)->toBe('tweet-1')
        ->and($target->attempts)->toBe(1)
        ->and($target->activities->pluck('type.value')->all())->toBe(['claimed', 'published']);
});

it('does nothing while another worker holds the claim', function () {
    $target = $this->post->targets()->firstOrFail();
    $target->forceFill(['status' => 'publishing', 'attempts' => 1])->save();

    app(PublishTarget::class)->execute($target->id, (string) Str::uuid());

    expect($this->publisher->calls)->toBe([])
        ->and($target->fresh()->status->value)->toBe('publishing');
});
