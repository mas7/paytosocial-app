<?php

use App\Modules\Publishing\Jobs\PublishTargetJob;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $this->linkedin = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
});

/** @param array<string, mixed> $attributes */
function scheduledPost(Channel ...$accounts): Post
{
    $factory = Post::factory();
    foreach ($accounts as $account) {
        $factory = $factory->forChannel($account);
    }

    return $factory->create([
        'workspace_id' => $accounts[0]->workspace_id,
        'status' => 'scheduled',
        'scheduled_for' => now()->subMinute(),
    ]);
}

it('queues one job per target of every due post and marks the posts publishing', function () {
    Queue::fake();
    $due = scheduledPost($this->twitter, $this->linkedin);
    $later = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addHour()]);
    $draft = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id]);

    $this->artisan('publishing:dispatch-due-posts')->assertSuccessful();

    Queue::assertPushedTimes(PublishTargetJob::class, 2);
    Queue::assertPushed(PublishTargetJob::class, fn (PublishTargetJob $job): bool => $due->targets->pluck('id')->contains($job->targetId)
        && $job->queue === 'publishing');
    expect($due->fresh()->status->value)->toBe('publishing')
        ->and($later->fresh()->status->value)->toBe('scheduled')
        ->and($draft->fresh()->status->value)->toBe('draft');
});

it('puts only IDs in the job payload, never credentials', function () {
    Queue::fake();
    scheduledPost($this->twitter);

    $this->artisan('publishing:dispatch-due-posts')->assertSuccessful();

    $token = $this->twitter->official->socialConnection->access_token;
    Queue::assertPushed(PublishTargetJob::class, fn (PublishTargetJob $job): bool => $token !== '' && ! str_contains(serialize($job), $token));
});

it('publishes a due post end to end through the queued jobs', function () {
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $publisher = FakePublisher::publishing('tweet-1')]));
    $post = scheduledPost($this->twitter);

    $this->artisan('publishing:dispatch-due-posts')->assertSuccessful();

    expect($post->fresh()->status->value)->toBe('published')
        ->and($publisher->calls)->toHaveCount(1);
});

it('fails a due post without calling the platform when the owner has lost access', function () {
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $publisher = FakePublisher::publishing()]));
    $this->owner->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
    $post = scheduledPost($this->twitter);

    $this->artisan('publishing:dispatch-due-posts')->assertSuccessful();

    expect($post->fresh()->status->value)->toBe('failed')
        ->and($post->targets()->first()->error_code)->toBe('SUBSCRIPTION_REQUIRED')
        ->and($publisher->calls)->toBe([]);
});

it('runs the publishing commands on one server without overlapping', function (string $command, string $expression) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
})->with([
    'due posts every minute' => ['publishing:dispatch-due-posts', '* * * * *'],
    'stalled targets every five minutes' => ['publishing:flag-stalled-targets', '*/5 * * * *'],
    'token refreshes every fifteen minutes' => ['social-accounts:dispatch-token-refreshes', '*/15 * * * *'],
]);
