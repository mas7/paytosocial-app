<?php

namespace App\Modules\SocialAccounts\Models;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One OAuth round trip in progress. provider is the login route chosen
 * (Instagram Login), or null for the platform's default.
 * reconnect_connection_id is the login a Reconnect started from, or null.
 * browser_hash is the hash of the cookie of the browser that started it.
 */
#[Fillable([
    'workspace_id',
    'user_id',
    'platform',
    'provider',
    'reconnect_connection_id',
    'state_hash',
    'browser_hash',
    'pkce_verifier',
    'expires_at',
    'consumed_at',
    'return_url',
])]
#[Hidden(['state_hash', 'browser_hash', 'pkce_verifier'])]
class SocialOAuthAttempt extends Model
{
    use HasUuids;

    private ?string $rawState = null;

    protected $table = 'social_oauth_attempts';

    /** @return array{platform: SocialPlatform::class, provider: ConnectionProvider::class, pkce_verifier: 'encrypted', expires_at: 'immutable_datetime', consumed_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'provider' => ConnectionProvider::class,
            'pkce_verifier' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function withRawState(string $state): self
    {
        $this->rawState = $state;

        return $this;
    }

    public function rawState(): string
    {
        return $this->rawState ?? throw new LogicException('The raw OAuth state is not available on this attempt.');
    }

    public function pkceVerifier(): ?string
    {
        return is_string($this->pkce_verifier) && $this->pkce_verifier !== ''
            ? $this->pkce_verifier
            : null;
    }

    public function pkceChallenge(): ?string
    {
        $verifier = $this->pkceVerifier();

        return $verifier === null
            ? null
            : rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
