<?php

namespace Tests\Support;

use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Logs in a fixed user on every code exchange, or throws the given failure;
 * that login publishes to one profile. Tests can change who logs in
 * (remoteUserId) and what the login lists (destinationList, or
 * destinationFailure to throw) between calls.
 */
final class FakeOAuthProvider implements ListsDestinations, SocialOAuthProvider
{
    public int $exchangeCalls = 0;

    public int $destinationCalls = 0;

    public string $remoteUserId = 'remote-id';

    /** @var list<Destination>|null null lists the one profile of the logged-in user */
    public ?array $destinationList = null;

    public ?Throwable $destinationFailure = null;

    public function __construct(
        private ?Throwable $failure = null,
        private SocialPlatform $platform = SocialPlatform::Twitter,
    ) {}

    /** Registers a fake provider for Twitter and returns it. */
    public static function forTwitter(?Throwable $failure = null): self
    {
        $provider = new self($failure);
        app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
            oauthProviders: ['twitter' => $provider],
            destinationProviders: ['twitter' => $provider],
        ));

        return $provider;
    }

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        return 'https://provider.test/authorize';
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $this->exchangeCalls++;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new ConnectedLogin(
            provider: ConnectionProvider::forPlatform($attempt->platform) ?? ConnectionProvider::X,
            remoteUserId: $this->remoteUserId,
            name: 'Account',
            avatarUrl: 'https://provider.test/avatar.png',
            scopes: ['tweet.read', 'tweet.write'],
            tokens: new TokenSet('access-secret', 'refresh-secret', CarbonImmutable::now()->addHour(), CarbonImmutable::now()->addDay()),
        );
    }

    public function destinations(ConnectionCredentials $credentials): array
    {
        $this->destinationCalls++;

        if ($this->destinationFailure !== null) {
            throw $this->destinationFailure;
        }

        return $this->destinationList
            ?? [new Destination($this->remoteUserId, $this->platform, ChannelKind::Profile, 'Account', 'username', 'https://provider.test/avatar.png')];
    }
}
