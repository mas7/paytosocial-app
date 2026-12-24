<?php

namespace App\Modules\SocialAccounts\Models;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Casts\TextArray;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Database\Factories\SocialConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One OAuth login (the credential). The channels it reaches are listed through channel_official.
 * A removed login is soft-deleted with every token wiped: a tombstone only the
 * same remote user connecting again restores. The default scope hides it everywhere.
 *
 * @property list<string> $scopes the permissions granted, kept in a PostgreSQL text[] column
 */
#[Fillable([
    'workspace_id',
    'connected_by_user_id',
    'provider',
    'remote_user_id',
    'name',
    'avatar_url',
    'access_token',
    'refresh_token',
    'access_token_expires_at',
    'refresh_token_expires_at',
    'scopes',
    'status',
])]
#[Hidden(['access_token', 'refresh_token', 'refresh_token_expires_at'])]
class SocialConnection extends Model
{
    /** @use HasFactory<SocialConnectionFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected static function newFactory(): SocialConnectionFactory
    {
        return SocialConnectionFactory::new();
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_user_id');
    }

    /** @return HasMany<ChannelOfficial, $this> */
    public function officialChannels(): HasMany
    {
        return $this->hasMany(ChannelOfficial::class, 'connection_id');
    }

    /**
     * The channels this login reaches, not counting removed ones.
     *
     * @return HasManyThrough<Channel, ChannelOfficial, $this>
     */
    public function channels(): HasManyThrough
    {
        return $this->hasManyThrough(Channel::class, ChannelOfficial::class, 'connection_id', 'id', 'id', 'channel_id');
    }

    public function isActive(): bool
    {
        return $this->status === ConnectionStatus::Active;
    }

    /** A removed login keeps no token. */
    public function hasAccessToken(): bool
    {
        return is_string($this->access_token) && $this->access_token !== '';
    }

    /**
     * Whether the scheduled refresh keeps this login's access token fresh: its
     * platform refreshes tokens and it holds a refresh token that has not
     * expired. QueueTokenRefreshes picks logins by the same rule.
     */
    public function isRefreshedAutomatically(SocialPlatformRegistry $platforms): bool
    {
        return $platforms->get($this->provider->tokenPlatform())->supportsTokenRefresh
            && $this->tokens()->refreshToken() !== null
            && ($this->refresh_token_expires_at === null || $this->refresh_token_expires_at->isFuture());
    }

    /**
     * Whether this login's token can be renewed now: Instagram Login renews
     * with the token itself; other logins need refresh support on their
     * platform and a refresh token.
     */
    public function canRenewToken(SocialPlatformRegistry $platforms): bool
    {
        return $this->provider->renewsWithAccessToken()
            || ($platforms->canRenewTokens($this->provider) && $this->tokens()->refreshToken() !== null);
    }

    public function tokens(): TokenSet
    {
        return new TokenSet(
            accessToken: (string) $this->access_token,
            refreshToken: is_string($this->refresh_token) && $this->refresh_token !== '' ? $this->refresh_token : null,
            accessTokenExpiresAt: $this->access_token_expires_at instanceof CarbonImmutable ? $this->access_token_expires_at : null,
            refreshTokenExpiresAt: $this->refresh_token_expires_at instanceof CarbonImmutable ? $this->refresh_token_expires_at : null,
        );
    }

    /** A login without a token (a removed one) is never handed to a provider. */
    public function credentials(): ConnectionCredentials
    {
        if (! $this->hasAccessToken()) {
            throw new AuthenticationExpired;
        }

        return new ConnectionCredentials($this->provider, $this->remote_user_id, $this->scopes, $this->tokens());
    }

    /** Stores new tokens and marks the login as working again. */
    public function replaceTokens(TokenSet $tokens): void
    {
        $this->access_token = $tokens->accessToken();
        $this->refresh_token = $tokens->refreshToken();
        $this->access_token_expires_at = $tokens->accessTokenExpiresAt();
        $this->refresh_token_expires_at = $tokens->refreshTokenExpiresAt();
        $this->status = ConnectionStatus::Active;
    }

    /** Drops every token, as when the login is removed. */
    public function forgetTokens(): void
    {
        $this->access_token = null;
        $this->refresh_token = null;
        $this->access_token_expires_at = null;
        $this->refresh_token_expires_at = null;
    }

    public function requireReconnect(): void
    {
        $this->status = ConnectionStatus::NeedsReconnect;
    }

    /** @return array{provider: ConnectionProvider::class, status: ConnectionStatus::class, scopes: TextArray::class, access_token: 'encrypted', refresh_token: 'encrypted', access_token_expires_at: 'immutable_datetime', refresh_token_expires_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'provider' => ConnectionProvider::class,
            'status' => ConnectionStatus::class,
            'scopes' => TextArray::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'immutable_datetime',
            'refresh_token_expires_at' => 'immutable_datetime',
        ];
    }
}
