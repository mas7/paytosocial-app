<?php

use App\Modules\Publishing\Actions\QueueDuePosts;
use App\Modules\Publishing\Jobs\PublishTargetJob;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

beforeEach(function () {
    Queue::fake();
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $account = Channel::factory()->create(['workspace_id' => $owner->workspace_id, 'platform' => 'twitter']);
    $this->post = Post::factory()->forChannel($account)->create([
        'workspace_id' => $owner->workspace_id,
        'status' => 'scheduled',
        'scheduled_for' => now()->subMinute(),
    ]);
});

it('claims a due post once across repeated scheduler runs', function () {
    $queued = collect(range(1, 5))->sum(fn (): int => app(QueueDuePosts::class)->execute());

    expect($queued)->toBe(1);
    Queue::assertPushedTimes(PublishTargetJob::class, 1);
});

it('skips a due post another scheduler has locked instead of waiting for it', function () {
    config(['database.connections.competitor' => config('database.connections.'.config('database.default'))]);
    $competitor = DB::connection('competitor');
    $competitor->beginTransaction();
    $competitor->table('posts')->where('id', $this->post->id)->lockForUpdate()->first();
    DB::statement("SET lock_timeout = '2s'");

    try {
        expect(app(QueueDuePosts::class)->execute())->toBe(0);
        Queue::assertNothingPushed();
    } finally {
        $competitor->rollBack();
        $competitor->disconnect();
    }

    expect(app(QueueDuePosts::class)->execute())->toBe(1);
});
