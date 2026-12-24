<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Media\Queries\WorkspaceMediaLocation;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Jobs\ConfirmPublishingTargetJob;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Actions\PrepareChannelForPublishing;
use App\Modules\SocialAccounts\Actions\RederiveChannelToken;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\MediaUnavailable;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Throwable;

/**
 * Delivers one publishing target to its channel, at most once per claim.
 *
 * It claims a pending target under row locks (other workers then skip it),
 * re-checks subscription access, the media, and the channel (resolving its
 * token through SocialAccounts) before the provider call, and fails the
 * target without calling the provider when any check fails. When a channel
 * with its own token (a Facebook Page) is refused for expired
 * authentication, the token is fetched again from the channel's login and
 * the call retried once with the same idempotency key. A provider
 * rejection, a post the adapter refuses before sending (invalid for the
 * platform, media not downloadable), or an error before the step that makes
 * the post live marks the target failed. Any other provider error leaves the
 * outcome unknown (reconciliation_required), which is never retried
 * automatically. The provider result is kept even when access ends during
 * the call.
 */
class PublishTarget
{
    public function __construct(
        private SavePublishingOutcome $saveOutcome,
        private SocialPlatformRegistry $platforms,
        private SubscriptionAccess $subscriptionAccess,
        private WorkspaceMediaLocation $mediaLocation,
        private PlatformAvailability $availability,
        private PrepareChannelForPublishing $prepareChannel,
        private RederiveChannelToken $rederiveToken,
    ) {}

    public function execute(string $targetId, ?string $requestId = null): void
    {
        $claimed = $this->saveOutcome->execute(
            $targetId,
            [PublishingTargetStatus::Pending],
            fn (PublishingTarget $target) => $target->claim(),
            PublishingTargetActivityType::Claimed,
            requestId: $requestId,
        );

        if ($claimed === null) {
            return;
        }

        try {
            $channel = $this->prepareChannel($claimed);
        } catch (Throwable $exception) {
            $this->fail($claimed, $this->errorCode($exception, 'PUBLISH_PREPARATION_FAILED'), $exception, $requestId);

            return;
        }

        try {
            $result = $this->publish($claimed, $channel);
        } catch (AuthenticationExpired|RateLimited|PermanentPlatformFailure|InvalidPublishRequest|MediaUnavailable|PublicationNotStarted $exception) {
            $this->fail($claimed, $exception->errorCode, $exception, $requestId);

            return;
        } catch (Throwable $exception) {
            $this->markOutcomeUnknown($claimed, $exception, $requestId);

            return;
        }

        $this->saveResult($claimed, $result, $requestId);
    }

    /** Runs every check that must pass before the provider is called, and resolves the channel's token. */
    private function prepareChannel(PublishingTarget $target): PublishingChannel
    {
        $workspace = Workspace::query()
            ->whereKey($target->workspace_id)
            ->firstOrFail();

        $this->subscriptionAccess->ensureCanReachPlatforms($workspace);
        $this->availability->ensureEnabled($target->platform);
        $this->ensureMediaBelongsToWorkspace($target);

        return $this->prepareChannel->execute($workspace, $target->channel_id);
    }

    /**
     * Calls the provider. A channel's own token that the provider rejects is
     * re-derived once from the channel's login and the call retried with the
     * same idempotency key; when that fails too, the original rejection stands.
     */
    private function publish(PublishingTarget $target, PublishingChannel $channel): PublishResult
    {
        $publisher = $this->platforms->publisherProvider($target->platform);
        $idempotencyKey = "{$target->id}:{$target->attempts}";

        try {
            return $publisher->publish($channel, $this->payload($target), $idempotencyKey);
        } catch (AuthenticationExpired $exception) {
            if (! $channel->hasOwnToken) {
                throw $exception;
            }

            return $publisher->publish($this->rederivedChannel($target, $exception), $this->payload($target), $idempotencyKey);
        }
    }

    private function rederivedChannel(PublishingTarget $target, AuthenticationExpired $rejection): PublishingChannel
    {
        try {
            return $this->rederiveToken->execute(Workspace::query()->findOrFail($target->workspace_id), $target->channel_id);
        } catch (Throwable) {
            throw $rejection;
        }
    }

    private function ensureMediaBelongsToWorkspace(PublishingTarget $target): void
    {
        foreach ($target->post->media_urls ?? [] as $url) {
            if (! $this->mediaLocation->contains($target->workspace_id, $url)) {
                throw new DomainException('Posts can only publish media uploaded to this workspace.', 'validation_error', 'MEDIA_NOT_ALLOWED', 422);
            }
        }
    }

    private function payload(PublishingTarget $target): PublishPayload
    {
        return new PublishPayload($target->post->content, $target->post->media_urls ?? [], $target->platform_settings);
    }

    private function saveResult(PublishingTarget $target, PublishResult $result, ?string $requestId): void
    {
        if ($result->isProcessing()) {
            $processing = $this->saveOutcome->execute(
                $target->id,
                [PublishingTargetStatus::Publishing],
                fn (PublishingTarget $target) => $target->markProcessing((string) $result->providerReference),
                PublishingTargetActivityType::Processing,
                ['provider_reference' => $result->providerReference],
                $requestId,
            );

            if ($processing !== null) {
                ConfirmPublishingTargetJob::schedule($target->id);
            }

            return;
        }

        $this->saveOutcome->execute(
            $target->id,
            [PublishingTargetStatus::Publishing],
            fn (PublishingTarget $target) => $target->markPublished($result),
            PublishingTargetActivityType::Published,
            ['external_post_id' => $result->platformPostId],
            $requestId,
        );
    }

    private function fail(PublishingTarget $target, string $errorCode, Throwable $exception, ?string $requestId): void
    {
        $message = $exception instanceof DomainException ? $exception->getMessage() : 'The post could not be prepared for publishing.';

        if (! $exception instanceof DomainException) {
            report($exception);
        }

        $this->saveOutcome->execute(
            $target->id,
            [PublishingTargetStatus::Publishing],
            fn (PublishingTarget $target) => $target->markFailed($errorCode, $message),
            PublishingTargetActivityType::Failed,
            ['error_code' => $errorCode],
            $requestId,
        );
    }

    private function markOutcomeUnknown(PublishingTarget $target, Throwable $exception, ?string $requestId): void
    {
        $errorCode = $this->errorCode($exception, 'PUBLISH_OUTCOME_UNKNOWN');

        if (! $exception instanceof DomainException) {
            report($exception);
        }

        $this->saveOutcome->execute(
            $target->id,
            [PublishingTargetStatus::Publishing],
            fn (PublishingTarget $target) => $target->markOutcomeUnknown($errorCode, 'The platform did not confirm whether the post went live. Check the account, then resolve it.'),
            PublishingTargetActivityType::ReconciliationRequired,
            ['error_code' => $errorCode],
            $requestId,
        );
    }

    private function errorCode(Throwable $exception, string $fallback): string
    {
        return $exception instanceof DomainException ? $exception->errorCode : $fallback;
    }
}
