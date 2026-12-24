<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Publishing\Contracts\ConfirmsPublication;
use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Actions\PrepareChannelForPublishing;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\Workspaces\Models\Workspace;
use Closure;

/**
 * Asks the provider whether a processing target went live.
 *
 * A confirmed post marks the target published and a provider-reported
 * failure marks it failed. Anything else (still processing, rate limited, a
 * temporary error, an unreadable reply, a channel that cannot be reached
 * right now) leaves it processing for the next check, or, on the last check, hands it to a person to resolve. The provider
 * call runs outside any transaction. Returns the target status afterwards.
 */
class ReconcilePublishingTarget
{
    public function __construct(
        private SavePublishingOutcome $saveOutcome,
        private SocialPlatformRegistry $platforms,
        private PrepareChannelForPublishing $prepareChannel,
    ) {}

    public function execute(string $targetId, bool $isLastCheck = false): PublishingTargetStatus
    {
        $target = PublishingTarget::query()
            ->whereKey($targetId)
            ->firstOrFail();

        $publisher = $this->platforms->publisherProvider($target->platform);

        if ($target->status !== PublishingTargetStatus::Processing || ! $publisher instanceof ConfirmsPublication) {
            return $target->status;
        }

        $channel = $this->channel($target);

        try {
            $result = $channel === null ? null : $publisher->confirm($channel, (string) $target->provider_reference);
        } catch (PermanentPlatformFailure $exception) {
            return $this->save(
                $target,
                fn (PublishingTarget $target) => $target->markFailed($exception->errorCode, $exception->getMessage()),
                PublishingTargetActivityType::Failed,
                ['error_code' => $exception->errorCode],
            );
        } catch (AuthenticationExpired|RateLimited|TemporaryPlatformFailure|InvalidPlatformPayload) {
            $result = null;
        }

        if ($result === null || $result->isProcessing()) {
            return $isLastCheck
                ? $this->save($target, fn (PublishingTarget $target) => $target->markUnconfirmed(), PublishingTargetActivityType::ReconciliationRequired, ['error_code' => 'PUBLISH_NOT_CONFIRMED'])
                : PublishingTargetStatus::Processing;
        }

        return $this->save(
            $target,
            fn (PublishingTarget $target) => $target->markPublished($result),
            PublishingTargetActivityType::Published,
            ['external_post_id' => $result->platformPostId],
        );
    }

    /** The target's channel with its token resolved, or null when it cannot be reached right now (the post then reads as not confirmed yet). */
    private function channel(PublishingTarget $target): ?PublishingChannel
    {
        try {
            return $this->prepareChannel->execute(Workspace::query()->findOrFail($target->workspace_id), $target->channel_id);
        } catch (DomainException) {
            return null;
        }
    }

    /**
     * @param  Closure(PublishingTarget): void  $change
     * @param  array<string, mixed>  $details
     */
    private function save(PublishingTarget $target, Closure $change, PublishingTargetActivityType $activity, array $details): PublishingTargetStatus
    {
        $saved = $this->saveOutcome->execute($target->id, [PublishingTargetStatus::Processing], $change, $activity, $details);

        return ($saved ?? $target->refresh())->status;
    }
}
