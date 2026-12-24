<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

/** A signed_request as Meta sends it: base64url(HMAC-SHA256(payload)) . '.' . base64url(payload). */
function threadsSignedRequest(string $userId, string $secret = 'threads-secret', string $algorithm = 'HMAC-SHA256'): string
{
    $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    $payload = $encode((string) json_encode(['user_id' => $userId, 'algorithm' => $algorithm, 'issued_at' => time()]));

    return $encode(hash_hmac('sha256', $payload, $secret, true)).'.'.$payload;
}

/** A Threads login in its own workspace with one channel, reached with the login's token. */
function threadsLogin(string $remoteUserId, ConnectionProvider $provider = ConnectionProvider::Threads): array
{
    $connection = SocialConnection::factory()->create([
        'workspace_id' => Workspace::factory(),
        'provider' => $provider,
        'remote_user_id' => $remoteUserId,
        'name' => 'Quinn Tester',
        'avatar_url' => 'https://cdn.threads.test/quinn.jpg',
    ]);
    $channel = Channel::factory()->viaConnection($connection, ['external_id' => $remoteUserId, 'access_token' => 'channel-token'])->create([
        'workspace_id' => $connection->workspace_id,
        'platform' => 'threads',
        'name' => 'Quinn Tester',
        'handle' => 'quinnposts',
        'avatar_url' => 'https://cdn.threads.test/quinn.jpg',
    ]);

    return [$connection, $channel];
}

beforeEach(function () {
    config(['services.social.threads.app_secret' => 'threads-secret']);
});

it('asks for a new sign-in on every workspace that used a Threads login removed from the app', function () {
    [$first, $firstChannel] = threadsLogin('th-1');
    [$second] = threadsLogin('th-1');
    [$other] = threadsLogin('th-2');

    $this->post('/api/v1/social-accounts/threads/uninstall', ['signed_request' => threadsSignedRequest('th-1')])
        ->assertOk();

    foreach ([$first, $second] as $connection) {
        $connection->refresh();
        expect($connection->status)->toBe(ConnectionStatus::NeedsReconnect)
            ->and($connection->hasAccessToken())->toBeFalse();
    }
    expect(ChannelOfficial::query()->findOrFail($firstChannel->id)->access_token)->toBeNull()
        ->and($other->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($other->hasAccessToken())->toBeTrue();
});

it('erases what it kept about a Threads user who asks for their data to be deleted', function () {
    [$connection, $channel] = threadsLogin('th-1');
    [$removedEarlier, $oldChannel] = threadsLogin('th-1');
    $oldChannel->delete();
    $removedEarlier->forgetTokens();
    $removedEarlier->save();
    $removedEarlier->delete();
    [$other] = threadsLogin('th-2');
    [$facebookNamesake] = threadsLogin('th-1', ConnectionProvider::FacebookLogin);
    $post = Post::factory()->forChannel($channel)->create(['workspace_id' => $connection->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addDay()]);

    $response = $this->post('/api/v1/social-accounts/threads/data-deletion', ['signed_request' => threadsSignedRequest('th-1')])
        ->assertOk()
        ->assertJsonStructure(['url', 'confirmation_code']);

    foreach ([$connection, $removedEarlier] as $login) {
        $login = SocialConnection::withTrashed()->findOrFail($login->id);
        expect($login->trashed())->toBeTrue()
            ->and($login->remote_user_id)->not->toBe('th-1')
            ->and($login->name)->toBe('Deleted Threads account')
            ->and($login->avatar_url)->toBeNull()
            ->and($login->hasAccessToken())->toBeFalse();
    }
    foreach ([$channel, $oldChannel] as $removed) {
        $removed = Channel::withTrashed()->findOrFail($removed->id);
        expect($removed->trashed())->toBeTrue()
            ->and($removed->name)->toBe('Deleted Threads account')
            ->and($removed->handle)->toBeNull()
            ->and($removed->avatar_url)->toBeNull()
            ->and(ChannelOfficial::query()->findOrFail($removed->id)->external_id)->not->toBe('th-1');
    }
    expect($post->targets()->count())->toBe(0)
        ->and($other->refresh()->trashed())->toBeFalse()
        ->and($facebookNamesake->refresh()->remote_user_id)->toBe('th-1');

    $this->getJson($response->json('url'))
        ->assertOk()
        ->assertJsonPath('confirmation_code', $response->json('confirmation_code'))
        ->assertJsonPath('status', 'completed');
});

it('answers a deletion request for someone it never knew, so Meta can confirm it', function () {
    $this->post('/api/v1/social-accounts/threads/data-deletion', ['signed_request' => threadsSignedRequest('never-connected')])
        ->assertOk()
        ->assertJsonStructure(['url', 'confirmation_code']);
});

it('removes cached profile photos when the provider asks to erase a user', function () {
    Storage::fake('public');
    [$connection] = threadsLogin('th-photo');
    $paths = [];
    foreach (['threads:th-photo', 'login:threads:th-photo'] as $identity) {
        $path = 'avatars/'.$connection->workspace_id.'/'.hash_hmac('sha256', $identity, config('app.key')).'.img';
        Storage::disk('public')->put($path, 'cached-photo');
        $paths[] = $path;
    }

    $this->post('/api/v1/social-accounts/threads/data-deletion', ['signed_request' => threadsSignedRequest('th-photo')])->assertOk();
    Storage::disk('public')->assertMissing($paths);
});

it('ignores a request that Meta did not sign', function (string $path, Closure $signedRequest) {
    [$connection] = threadsLogin('th-1');

    $this->post($path, ['signed_request' => $signedRequest()])->assertBadRequest()
        ->assertJsonPath('error.code', 'INVALID_SIGNED_REQUEST');

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($connection->trashed())->toBeFalse();
})->with([
    'uninstall, wrong secret' => ['/api/v1/social-accounts/threads/uninstall', fn () => threadsSignedRequest('th-1', 'someone-else')],
    'deletion, wrong secret' => ['/api/v1/social-accounts/threads/data-deletion', fn () => threadsSignedRequest('th-1', 'someone-else')],
    'deletion, other algorithm' => ['/api/v1/social-accounts/threads/data-deletion', fn () => threadsSignedRequest('th-1', 'threads-secret', 'MD5')],
    'deletion, not a signed request' => ['/api/v1/social-accounts/threads/data-deletion', fn () => 'garbage'],
]);

it('requires the signed request', function () {
    $this->postJson('/api/v1/social-accounts/threads/uninstall')->assertUnprocessable();
});

it('says nothing about a confirmation code it never issued', function () {
    $this->getJson('/api/v1/social-accounts/threads/data-deletion/NOPE1234')->assertNotFound();
});

it('gives Meta an https status link when a trusted proxy says the request came over https', function () {
    config(['trustedproxy.proxies' => '127.0.0.1']);

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'callbacks.paytosocial.test', 'X-Forwarded-Port' => '443'])
        ->post('/api/v1/social-accounts/threads/data-deletion', ['signed_request' => threadsSignedRequest('th-9')])
        ->assertOk()
        ->assertJsonPath('url', fn (string $url): bool => str_starts_with($url, 'https://callbacks.paytosocial.test/api/v1/social-accounts/threads/data-deletion/'));
});

it('ignores forwarded headers from addresses it does not trust', function () {
    config(['trustedproxy.proxies' => null]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.test'])
        ->post('/api/v1/social-accounts/threads/data-deletion', ['signed_request' => threadsSignedRequest('th-9')])
        ->assertOk()
        ->assertJsonPath('url', fn (string $url): bool => ! str_contains($url, 'evil.test'));
});
