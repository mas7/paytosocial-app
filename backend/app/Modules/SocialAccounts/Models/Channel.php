<?php

namespace App\Modules\SocialAccounts\Models;

use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One destination a post is published to: a Page, an Organization, a profile, a YouTube channel. */
#[Fillable(['workspace_id', 'platform', 'kind', 'name', 'handle', 'avatar_url', 'status', 'last_synced_at'])]
class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected static function newFactory(): ChannelFactory
    {
        return ChannelFactory::new();
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasOne<ChannelOfficial, $this> */
    public function official(): HasOne
    {
        return $this->hasOne(ChannelOfficial::class, 'channel_id');
    }

    /** @return HasMany<PublishingTarget, $this> */
    public function publishingTargets(): HasMany
    {
        return $this->hasMany(PublishingTarget::class);
    }

    /** @return HasMany<PublishingTarget, $this> */
    public function publishedTargets(): HasMany
    {
        return $this->hasMany(PublishingTarget::class)->whereNotNull('published_at');
    }

    /**
     * Channels customers may see: none on a platform staff have switched off.
     *
     * @param  Builder<Channel>  $query
     */
    public function scopeOnEnabledPlatforms(Builder $query): void
    {
        $query->whereNotIn($query->qualifyColumn('platform'), PlatformSetting::query()->where('enabled', false)->select('platform'));
    }

    /**
     * Adds scheduled_posts: how many scheduled posts are still to go to the channel.
     *
     * @param  Builder<Channel>  $query
     */
    public function scopeWithScheduledPostCount(Builder $query): void
    {
        $query->withCount(['publishingTargets as scheduled_posts' => fn (Builder $targets) => self::awaitingScheduledPost($targets)]);
    }

    /**
     * @param  Builder<PublishingTarget>  $targets
     * @return Builder<PublishingTarget>
     */
    private static function awaitingScheduledPost(Builder $targets): Builder
    {
        return $targets->awaitingScheduledPost();
    }

    public function socialConnection(): ?SocialConnection
    {
        return $this->official?->socialConnection;
    }

    /**
     * When the channel's access runs out: its own token's expiry if it has
     * one; for a login whose short-lived access token is refreshed
     * automatically, its refresh token's expiry (null when it has none);
     * otherwise the login's access token expiry.
     */
    public function tokenExpiresAt(): ?CarbonImmutable
    {
        $official = $this->official;
        $connection = $official?->socialConnection;

        return match (true) {
            $official === null => null,
            $official->hasOwnToken() => $official->token_expires_at,
            $connection === null => null,
            $connection->isRefreshedAutomatically(app(SocialPlatformRegistry::class)) => $connection->refresh_token_expires_at,
            default => $connection->access_token_expires_at,
        };
    }

    /**
     * healthy, needs_attention or disconnected, from the channel's own status,
     * its login's status and when its access runs out (tokenExpiresAt).
     */
    public function healthStatus(): string
    {
        $expiresAt = $this->tokenExpiresAt();

        return match (true) {
            $this->status === ChannelStatus::LostAccess => 'disconnected',
            $this->status === ChannelStatus::NeedsReconnect,
            $this->socialConnection()?->status === ConnectionStatus::NeedsReconnect => 'needs_attention',
            $expiresAt?->isPast() === true => 'disconnected',
            $expiresAt?->lte(now()->addDays(7)) === true => 'needs_attention',
            default => 'healthy',
        };
    }

    /** @return array{platform: SocialPlatform::class, kind: ChannelKind::class, status: ChannelStatus::class, last_synced_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'kind' => ChannelKind::class,
            'status' => ChannelStatus::class,
            'last_synced_at' => 'immutable_datetime',
        ];
    }
}
