<?php

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('encrypts and hides oauth state and pkce verifier values', function () {
    $member = WorkspaceMember::factory()->create();
    $attempt = SocialOAuthAttempt::create([
        'workspace_id' => $member->workspace_id,
        'user_id' => $member->user_id,
        'platform' => 'twitter',
        'state_hash' => hash('sha256', 'oauth-state'),
        'pkce_verifier' => 'pkce-verifier-secret',
        'expires_at' => CarbonImmutable::now()->addMinutes(10),
        'return_url' => '/dashboard/accounts',
    ]);

    $stored = DB::table('social_oauth_attempts')->where('id', $attempt->id)->first();

    expect($stored->pkce_verifier)->not->toBe('pkce-verifier-secret')
        ->and($attempt->fresh()->pkce_verifier)->toBe('pkce-verifier-secret')
        ->and($attempt->fresh()->platform)->toBe(SocialPlatform::Twitter)
        ->and($attempt->fresh()->expires_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($attempt->fresh()->toArray())->not->toHaveKey('state_hash')
        ->and($attempt->fresh()->toArray())->not->toHaveKey('pkce_verifier');
});

it('enforces one oauth attempt per state hash', function () {
    $member = WorkspaceMember::factory()->create();
    $attributes = [
        'workspace_id' => $member->workspace_id,
        'user_id' => $member->user_id,
        'platform' => 'linkedin',
        'state_hash' => hash('sha256', 'duplicate-state'),
        'pkce_verifier' => 'verifier',
        'expires_at' => CarbonImmutable::now()->addMinutes(10),
        'return_url' => '/dashboard/accounts',
    ];

    SocialOAuthAttempt::create($attributes);

    expect(fn () => SocialOAuthAttempt::create($attributes))->toThrow(QueryException::class);
});

it('keeps connection tokens encrypted and absent from serialized output', function () {
    $connection = SocialConnection::factory()->create([
        'access_token' => 'access-secret',
        'refresh_token' => 'refresh-secret',
    ]);
    $stored = DB::table('social_connections')->where('id', $connection->id)->first();

    expect($stored->access_token)->not->toBe('access-secret')
        ->and($stored->refresh_token)->not->toBe('refresh-secret')
        ->and($connection->fresh()->access_token)->toBe('access-secret')
        ->and($connection->fresh()->refresh_token)->toBe('refresh-secret')
        ->and($connection->fresh()->toArray())->not->toHaveKey('access_token')
        ->and($connection->fresh()->toArray())->not->toHaveKey('refresh_token');
});

it('keeps a channel\'s own token encrypted and absent from serialized output', function () {
    $channel = Channel::factory()->connected(official: ['access_token' => 'page-secret'])->create(['platform' => 'facebook']);
    $stored = DB::table('channel_official')->where('channel_id', $channel->id)->first();
    $official = ChannelOfficial::query()->findOrFail($channel->id);

    expect($stored->access_token)->not->toBe('page-secret')
        ->and($official->access_token)->toBe('page-secret')
        ->and($official->toArray())->not->toHaveKey('access_token');
});

it('keeps no token of a removed login or of its channels', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'admin']);
    $connection = SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'access_token' => 'access-secret', 'refresh_token' => 'refresh-secret', 'refresh_token_expires_at' => now()->addMonth()]);
    $channel = Channel::factory()->viaConnection($connection, ['access_token' => 'page-secret', 'token_expires_at' => now()->addMonth()])->create(['workspace_id' => $member->workspace_id, 'platform' => 'facebook']);

    test()->actingAs($member->user)->deleteJson("/api/v1/workspaces/{$member->workspace_id}/connections/{$connection->id}")->assertOk();

    $stored = DB::table('social_connections')->where('id', $connection->id)->first();
    $official = DB::table('channel_official')->where('channel_id', $channel->id)->first();
    expect($stored->deleted_at)->not->toBeNull()
        ->and([$stored->access_token, $stored->refresh_token, $stored->access_token_expires_at, $stored->refresh_token_expires_at])->toBe([null, null, null, null])
        ->and([$official->access_token, $official->token_expires_at])->toBe([null, null]);
});
