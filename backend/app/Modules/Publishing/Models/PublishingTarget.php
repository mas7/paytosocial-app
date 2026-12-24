<?php

namespace App\Modules\Publishing\Models;

use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use Carbon\CarbonImmutable;
use Database\Factories\PublishingTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One post's delivery to one channel. */
#[Fillable(['post_id', 'workspace_id', 'channel_id', 'platform', 'status', 'platform_settings'])]
class PublishingTarget extends Model
{
    /** @use HasFactory<PublishingTargetFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): PublishingTargetFactory
    {
        return PublishingTargetFactory::new();
    }

    /** @return array{platform: SocialPlatform::class, status: PublishingTargetStatus::class, attempts: 'integer', published_at: 'immutable_datetime', last_activity_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'status' => PublishingTargetStatus::class,
            'attempts' => 'integer',
            'published_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
        ];
    }

    /**
     * Stored as a JSON object, including when empty.
     *
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function platformSettings(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => $value === null ? [] : (array) json_decode($value, true),
            set: fn (array $value): string => json_encode((object) $value, JSON_THROW_ON_ERROR),
        );
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<Channel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class)->withTrashed();
    }

    /**
     * Targets still waiting to go out with a scheduled post: what removing a
     * channel cancels, and what the scheduled counts on channels count.
     *
     * @param  Builder<PublishingTarget>  $query
     */
    public function scopeAwaitingScheduledPost(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PublishingTargetStatus::Pending)
            ->whereHas('post', fn (Builder $post) => $post->where('status', PostStatus::Scheduled));
    }

    /** @return HasMany<PublishingTargetActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(PublishingTargetActivity::class)->orderBy('id');
    }

    /** Queues a failed target for another attempt; its errors stay in the activity log. */
    public function queueRetry(): void
    {
        $this->status = PublishingTargetStatus::Pending;
        $this->error_code = null;
        $this->error_message = null;
    }

    /** Starts a new delivery attempt. */
    public function claim(): void
    {
        $this->status = PublishingTargetStatus::Publishing;
        $this->attempts++;
        $this->error_code = null;
        $this->error_message = null;
    }

    public function markPublished(PublishResult $result): void
    {
        $this->status = PublishingTargetStatus::Published;
        $this->external_post_id = $result->platformPostId;
        $this->external_url = $result->platformPostUrl;
        $this->provider_reference = null;
        $this->published_at = CarbonImmutable::now();
        $this->error_code = null;
        $this->error_message = null;
    }

    public function markProcessing(string $providerReference): void
    {
        $this->status = PublishingTargetStatus::Processing;
        $this->provider_reference = $providerReference;
    }

    /** The provider clearly did not publish the post; it can be retried. */
    public function markFailed(string $errorCode, string $errorMessage): void
    {
        $this->status = PublishingTargetStatus::Failed;
        $this->error_code = $errorCode;
        $this->error_message = $errorMessage;
    }

    /** The platform accepted the post but never confirmed it went live. */
    public function markUnconfirmed(): void
    {
        $this->markOutcomeUnknown('PUBLISH_NOT_CONFIRMED', 'The platform did not confirm the post in time. Check the account, then resolve it.');
    }

    /** The post may or may not be live; a person must resolve it before any retry. */
    public function markOutcomeUnknown(string $errorCode, string $errorMessage): void
    {
        $this->status = PublishingTargetStatus::ReconciliationRequired;
        $this->error_code = $errorCode;
        $this->error_message = $errorMessage;
    }
}
