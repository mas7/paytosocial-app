<?php

use App\Modules\Publishing\Actions\ReconcilePublishingTarget;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Jobs\ConfirmPublishingTargetJob;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->freezeTime();
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->account = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'tiktok']);
});

function targetIn(string $status, CarbonImmutable $lastActivityAt, string $workspaceId, Channel $account): PublishingTarget
{
    $post = Post::factory()->forChannel($account, [
        'status' => $status,
        'attempts' => 1,
        'provider_reference' => $status === 'processing' ? 'publish-1' : null,
        'last_activity_at' => $lastActivityAt,
    ])->create(['workspace_id' => $workspaceId, 'status' => 'publishing']);

    return $post->targets()->firstOrFail();
}

it('checks an asynchronous publication one minute after the platform accepts it', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['tiktok' => new FakePublisher(PublishResult::processing('publish-1'))]));
    $post = Post::factory()->forChannel($this->account, ['platform_settings' => ['privacy_level' => 'SELF_ONLY']])->create(['workspace_id' => $this->owner->workspace_id]);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts/{$post->id}/publish")
        ->assertAccepted()->assertJsonPath('data.targets.0.status', 'processing');

    Queue::assertPushed(ConfirmPublishingTargetJob::class, fn (ConfirmPublishingTargetJob $job): bool => $job->check === 0
        && $job->queue === 'publishing'
        && $job->delay->equalTo(now()->addMinute()));
});

it('checks again on the 1, 2, 5 ... 480 minute schedule while the platform is still processing', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['tiktok' => new FakePublisher(PublishResult::processing('publish-1'))]));
    $target = targetIn('processing', now()->toImmutable(), $this->owner->workspace_id, $this->account);

    (new ConfirmPublishingTargetJob($target->id, 2))->handle(app(ReconcilePublishingTarget::class));

    Queue::assertPushed(ConfirmPublishingTargetJob::class, fn (ConfirmPublishingTargetJob $job): bool => $job->check === 3
        && $job->delay->equalTo(now()->addMinutes(10)));
    expect($target->fresh()->status->value)->toBe('processing');
});

it('stops checking once the platform confirms the post', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: [
        'tiktok' => new FakePublisher(PublishResult::processing('publish-1'), new PublishResult('7300', 'https://www.tiktok.com/@writer/video/7300')),
    ]));
    $target = targetIn('processing', now()->toImmutable(), $this->owner->workspace_id, $this->account);

    (new ConfirmPublishingTargetJob($target->id, 0))->handle(app(ReconcilePublishingTarget::class));

    Queue::assertNothingPushed();
    expect($target->fresh()->status->value)->toBe('published');
});

it('asks a person to resolve the post when the last check is still processing', function () {
    Queue::fake([ConfirmPublishingTargetJob::class]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['tiktok' => new FakePublisher(PublishResult::processing('publish-1'))]));
    $target = targetIn('processing', now()->toImmutable(), $this->owner->workspace_id, $this->account);

    (new ConfirmPublishingTargetJob($target->id, 9))->handle(app(ReconcilePublishingTarget::class));

    Queue::assertNothingPushed();
    expect($target->fresh()->status->value)->toBe('reconciliation_required')
        ->and($target->fresh()->error_code)->toBe('PUBLISH_NOT_CONFIRMED');
});

it('flags targets whose worker stopped or whose confirmation never came', function () {
    $stalled = targetIn('publishing', now()->subMinutes(46)->toImmutable(), $this->owner->workspace_id, $this->account);
    $working = targetIn('publishing', now()->subMinutes(10)->toImmutable(), $this->owner->workspace_id, Channel::factory()->create(['workspace_id' => $this->owner->workspace_id]));
    $unconfirmed = targetIn('processing', now()->subHours(19)->toImmutable(), $this->owner->workspace_id, Channel::factory()->create(['workspace_id' => $this->owner->workspace_id]));
    $checking = targetIn('processing', now()->subHours(2)->toImmutable(), $this->owner->workspace_id, Channel::factory()->create(['workspace_id' => $this->owner->workspace_id]));

    $this->artisan('publishing:flag-stalled-targets')->assertSuccessful();

    expect($stalled->fresh()->status->value)->toBe('reconciliation_required')
        ->and($stalled->fresh()->error_code)->toBe('PUBLISH_STALLED')
        ->and($working->fresh()->status->value)->toBe('publishing')
        ->and($unconfirmed->fresh()->status->value)->toBe('reconciliation_required')
        ->and($unconfirmed->fresh()->error_code)->toBe('PUBLISH_NOT_CONFIRMED')
        ->and($checking->fresh()->status->value)->toBe('processing')
        ->and($stalled->post->fresh()->status->value)->toBe('failed');
});
