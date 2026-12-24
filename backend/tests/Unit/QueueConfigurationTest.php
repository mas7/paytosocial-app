<?php

use App\Modules\Publishing\Jobs\ConfirmPublishingTargetJob;
use App\Modules\Publishing\Jobs\PublishTargetJob;
use App\Modules\SocialAccounts\Jobs\RefreshConnectionTokenJob;
use Tests\TestCase;

uses(TestCase::class);

it('runs publishing jobs once with a timeout long enough for large uploads', function () {
    $job = new PublishTargetJob('target-1');

    expect($job->queue)->toBe('publishing')
        ->and($job->tries)->toBe(1)
        ->and($job->timeout)->toBeGreaterThanOrEqual(1800)
        ->and((new ConfirmPublishingTargetJob('target-1', 0))->tries)->toBe(1);
});

it('gives every queue a Horizon worker that outlasts its longest job', function () {
    $supervisors = config('horizon.defaults');
    $workerFor = fn (string $queue): ?array => collect($supervisors)->first(fn (array $supervisor): bool => in_array($queue, $supervisor['queue'], true));

    foreach (['publishing', 'webhooks', 'tokens', 'notifications', 'default'] as $queue) {
        expect($workerFor($queue))->not->toBeNull();
    }

    expect($workerFor('publishing')['timeout'])->toBeGreaterThan((new PublishTargetJob('target-1'))->timeout)
        ->and($workerFor('tokens')['timeout'])->toBeGreaterThan((new RefreshConnectionTokenJob('connection-1'))->timeout);
});

it('does not hand a running publishing job to a second worker', function () {
    expect(config('queue.connections.redis.retry_after'))->toBeGreaterThan(config('horizon.defaults.publishing.timeout'));
});
