<?php

namespace App\Modules\Publishing\Models;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'workspace_id', 'content', 'media_urls', 'status', 'scheduled_for', 'published_at'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }

    /** @return array{status: PostStatus::class, media_urls: 'array', scheduled_for: 'immutable_datetime', published_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'media_urls' => 'array',
            'scheduled_for' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<PublishingTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(PublishingTarget::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /** @param Builder<Post> $query */
    public function scopeForWorkspace(Builder $query, string $workspaceId): void
    {
        $query->where($query->qualifyColumn('workspace_id'), $workspaceId);
    }

    /** @param Builder<Post> $query */
    public function scopeCreatedBetween(Builder $query, DateTimeInterface $from, DateTimeInterface $to): void
    {
        $query->whereBetween($query->qualifyColumn('created_at'), [$from, $to]);
    }

    public function schedule(DateTimeInterface $scheduledFor): void
    {
        if ($this->status !== PostStatus::Draft) {
            throw new DomainException("Cannot schedule a post with status [{$this->status->value}].");
        }

        if (CarbonImmutable::instance($scheduledFor)->lt(now()->addMinutes(5))) {
            throw new DomainException('Posts must be scheduled at least five minutes in the future.', 'validation_error', 'SCHEDULE_TOO_SOON', 422);
        }

        $this->status = PostStatus::Scheduled;
        $this->scheduled_for = CarbonImmutable::instance($scheduledFor);
    }

    public function updateContent(string $content): void
    {
        $this->ensureMutable();
        if (trim($content) === '') {
            throw new DomainException('Post content cannot be empty.', 'validation_error', 'VALIDATION_FAILED', 422);
        }
        $this->content = $content;
    }

    /** @param list<string> $mediaUrls */
    public function updateMediaUrls(array $mediaUrls): void
    {
        $this->ensureMutable();
        $this->media_urls = $mediaUrls;
    }

    public function updateSchedule(?DateTimeInterface $scheduledFor): void
    {
        $this->ensureMutable();
        if ($scheduledFor === null) {
            $this->scheduled_for = null;
            $this->status = PostStatus::Draft;

            return;
        }

        if (CarbonImmutable::instance($scheduledFor)->lt(now()->addMinutes(5))) {
            throw new DomainException('Posts must be scheduled at least five minutes in the future.', 'validation_error', 'SCHEDULE_TOO_SOON', 422);
        }

        $this->scheduled_for = CarbonImmutable::instance($scheduledFor);
        $this->status = PostStatus::Scheduled;
    }

    public function markAsDraft(): void
    {
        $this->ensureMutable();
        $this->scheduled_for = null;
        $this->status = PostStatus::Draft;
    }

    public function markAsScheduled(): void
    {
        $this->ensureMutable();
        if (! $this->scheduled_for) {
            throw new DomainException('A scheduled post requires a scheduled time.', 'validation_error', 'SCHEDULE_REQUIRED', 422);
        }
        $this->status = PostStatus::Scheduled;
    }

    /** True right after a save that made the post scheduled or moved its scheduled time. */
    public function wasJustScheduled(): bool
    {
        return $this->status === PostStatus::Scheduled
            && ($this->wasRecentlyCreated || $this->wasChanged(['status', 'scheduled_for']));
    }

    public function canBeRetried(): bool
    {
        return $this->status->canBeRetried();
    }

    /**
     * Once publishing has started, the post status summarizes its targets:
     * still in progress while any target is pending, publishing, or
     * processing; otherwise published, partially published, or failed.
     *
     * @param  Collection<int, PublishingTarget>  $targets
     */
    public function summarizeTargets(Collection $targets): void
    {
        $statuses = $targets->map(fn (PublishingTarget $target): PublishingTargetStatus => $target->status);
        $published = $statuses->filter(fn (PublishingTargetStatus $status): bool => $status === PublishingTargetStatus::Published)->count();

        $this->status = match (true) {
            $statuses->contains(fn (PublishingTargetStatus $status): bool => $this->isInProgress($status)) => PostStatus::Publishing,
            $published === $statuses->count() => PostStatus::Published,
            $published > 0 => PostStatus::PartiallyPublished,
            default => PostStatus::Failed,
        };

        $this->published_at = $published > 0 ? $targets->max('published_at') : null;
    }

    private function isInProgress(PublishingTargetStatus $status): bool
    {
        return in_array($status, [PublishingTargetStatus::Pending, PublishingTargetStatus::Publishing, PublishingTargetStatus::Processing], true);
    }

    public function ensureMutable(): void
    {
        if ($this->status->isImmutable()) {
            throw new DomainException("Cannot modify a post with status [{$this->status->value}].");
        }
    }
}
