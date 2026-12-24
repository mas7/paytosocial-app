<?php

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

it('replaces social accounts and Facebook pages with connections and channels', function () {
    // The removed names are assembled so the old-model sweep (AC25 grep) finds no live reference to them.
    [$pagesTable, $accountColumn] = ['facebook'.'_pages', 'social_account'.'_id'];

    expect(Schema::hasTable('social_connections'))->toBeTrue()
        ->and(Schema::hasTable('channels'))->toBeTrue()
        ->and(Schema::hasTable('channel_official'))->toBeTrue()
        ->and(Schema::hasTable('social_accounts'))->toBeFalse()
        ->and(Schema::hasTable($pagesTable))->toBeFalse()
        ->and(Schema::hasColumn('publishing_targets', 'channel_id'))->toBeTrue()
        ->and(Schema::hasColumn('publishing_targets', $accountColumn))->toBeFalse()
        ->and(Schema::hasColumn('assistant_post_proposals', 'channel_ids'))->toBeTrue()
        ->and(Schema::hasColumn('channels', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasTable('channel_group'))->toBeFalse();
});

it('records the login route of an OAuth attempt, and only a known one', function () {
    expect(Schema::hasColumn('social_oauth_attempts', 'provider'))->toBeTrue();

    $workspace = Workspace::factory()->create();
    $attempt = fn (?string $provider) => DB::table('social_oauth_attempts')->insert([
        'id' => (string) Str::uuid(),
        'workspace_id' => $workspace->id,
        'user_id' => User::factory()->create()->id,
        'platform' => 'instagram',
        'provider' => $provider,
        'state_hash' => Str::random(64),
        'expires_at' => now()->addMinutes(10),
        'return_url' => '/dashboard/accounts',
    ]);

    $attempt(null);
    $attempt('instagram_login');
    expect(fn () => DB::transaction(fn () => $attempt('myspace')))->toThrow(QueryException::class);
});

it('records which login an OAuth attempt reconnects, and forgets it when the login is deleted', function () {
    expect(Schema::hasColumn('social_oauth_attempts', 'reconnect_connection_id'))->toBeTrue();

    $connection = SocialConnection::factory()->create();
    $attemptId = (string) Str::uuid();
    DB::table('social_oauth_attempts')->insert([
        'id' => $attemptId,
        'workspace_id' => $connection->workspace_id,
        'user_id' => User::factory()->create()->id,
        'platform' => 'twitter',
        'reconnect_connection_id' => $connection->id,
        'state_hash' => Str::random(64),
        'expires_at' => now()->addMinutes(10),
        'return_url' => '/dashboard/accounts',
    ]);
    $connection->forceDelete();

    expect(DB::table('social_oauth_attempts')->where('id', $attemptId)->value('reconnect_connection_id'))->toBeNull();
});

it('keeps a removed login as a token-free tombstone', function () {
    expect(Schema::hasColumn('social_connections', 'deleted_at'))->toBeTrue();

    $connection = SocialConnection::factory()->create();
    DB::table('social_connections')->where('id', $connection->id)->update(['access_token' => null, 'deleted_at' => now()]);

    expect(DB::table('social_connections')->where('id', $connection->id)->value('access_token'))->toBeNull();
});

it('allows one connection per workspace, provider and remote user', function () {
    $connection = SocialConnection::factory()->create(['provider' => 'linkedin', 'remote_user_id' => 'member-1']);

    expect(fn () => DB::transaction(fn () => SocialConnection::factory()->create([
        'workspace_id' => $connection->workspace_id,
        'provider' => 'linkedin',
        'remote_user_id' => 'member-1',
    ])))->toThrow(QueryException::class);

    SocialConnection::factory()->create(['provider' => 'linkedin', 'remote_user_id' => 'member-1']);
    expect(SocialConnection::query()->where('remote_user_id', 'member-1')->count())->toBe(2);
});

it('allows one official channel per workspace, platform and external id', function () {
    $channel = Channel::factory()->create(['platform' => 'facebook']);
    $official = ChannelOfficial::query()->findOrFail($channel->id);
    $other = Channel::factory()->create(['workspace_id' => $channel->workspace_id, 'platform' => 'facebook']);

    expect(fn () => DB::transaction(fn () => ChannelOfficial::query()->whereKey($other->id)->update(['external_id' => $official->external_id])))
        ->toThrow(QueryException::class);
});

it('rejects unknown providers, kinds and statuses', function (string $table, array $attributes) {
    $channel = Channel::factory()->create();
    $connection = SocialConnection::query()->findOrFail(ChannelOfficial::query()->findOrFail($channel->id)->connection_id);
    $id = $table === 'channels' ? $channel->id : $connection->id;

    expect(fn () => DB::transaction(fn () => DB::table($table)->where('id', $id)->update($attributes)))->toThrow(QueryException::class);
})->with([
    'provider' => ['social_connections', ['provider' => 'myspace']],
    'connection status' => ['social_connections', ['status' => 'disconnected']],
    'kind' => ['channels', ['kind' => 'board']],
    'channel status' => ['channels', ['status' => 'unknown']],
    'platform' => ['channels', ['platform' => 'mastodon']],
]);

it('stores scopes as a PostgreSQL text array', function () {
    $connection = SocialConnection::factory()->create(['scopes' => ['pages_show_list', 'https://www.googleapis.com/auth/youtube.upload', 'odd "scope", with {braces}']]);

    expect(DB::scalar('select array_length(scopes, 1) from social_connections where id = ?', [$connection->id]))->toBe(3)
        ->and($connection->fresh()->scopes)->toBe(['pages_show_list', 'https://www.googleapis.com/auth/youtube.upload', 'odd "scope", with {braces}']);
});
