<?php

namespace App\Modules\Webhooks\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Notifications\Notifications\WebhookEndpointFailedNotification;
use App\Modules\Webhooks\Enums\WebhookDeliveryStatus;
use App\Modules\Webhooks\Enums\WebhookStatus;
use App\Modules\Webhooks\Jobs\DeliverWebhookJob;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use App\Modules\Webhooks\Support\WebhookSignature;
use App\Modules\Webhooks\Support\WebhookUrlGuard;
use App\Modules\Workspaces\Queries\WorkspaceManagers;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Makes one attempt to deliver a due webhook delivery.
 *
 * The attempt is claimed under a row lock (other workers then skip it). The
 * URL is checked again and curl is pinned to the checked address; the
 * request carries Standard Webhooks headers, times out after 15 seconds, and
 * never follows redirects. A 2xx response succeeds and clears the
 * endpoint's failure count. A 410 Gone disables the endpoint. Any other
 * outcome schedules the next attempt (1 m, 5 m, 30 m, 2 h, 6 h, 12 h, plus up
 * to 10% jitter, or longer when the receiver sends Retry-After, up to a
 * day); after the seventh attempt the delivery fails, and ten such failures
 * in a row mark the endpoint failed and tell its owner and admins. Pending
 * deliveries stop, without counting as failures, once the workspace owner
 * has no access. Response bodies are never stored.
 */
class AttemptWebhookDelivery
{
    /** Seconds to wait after each failed attempt; the delivery fails after the last one. */
    public const RETRY_DELAYS = [60, 300, 1800, 7200, 21600, 43200];

    /** The longest wait a receiver's Retry-After header can ask for. */
    private const MAX_RETRY_AFTER = 86400;

    public function __construct(
        private WebhookUrlGuard $urlGuard,
        private WorkspaceManagers $workspaceManagers,
        private SubscriptionAccess $subscriptionAccess,
    ) {}

    public function execute(string $deliveryId): void
    {
        $delivery = $this->claim($deliveryId);

        if ($delivery === null) {
            return;
        }

        $webhook = $delivery->webhook;

        try {
            $destination = $this->urlGuard->check($webhook->url);
        } catch (InvalidArgumentException) {
            $this->recordFailure($delivery, null, 'The endpoint address is not allowed.');

            return;
        }

        $timestamp = now()->timestamp;

        try {
            $response = Http::timeout(15)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => $destination->curlResolve]])
                ->withUserAgent('PayToSocial-Webhooks/1.0')
                ->withHeaders([
                    'webhook-id' => $delivery->event_id,
                    'webhook-timestamp' => (string) $timestamp,
                    'webhook-signature' => WebhookSignature::sign($webhook->secret, $delivery->event_id, $timestamp, $delivery->payload),
                ])
                ->withBody($delivery->payload, 'application/json')
                ->post($webhook->url);
        } catch (ConnectionException) {
            $this->recordFailure($delivery, null, 'Could not connect to the endpoint.');

            return;
        }

        match (true) {
            $response->successful() => $this->recordSuccess($delivery, $response->status()),
            $response->status() === 410 => $this->recordGone($delivery),
            default => $this->recordFailure($delivery, $response->status(), "The endpoint answered HTTP {$response->status()}.", $this->retryAfterSeconds($response)),
        };
    }

    private function claim(string $deliveryId): ?WebhookDelivery
    {
        return DB::transaction(function () use ($deliveryId): ?WebhookDelivery {
            $delivery = WebhookDelivery::query()
                ->with('webhook')
                ->whereKey($deliveryId)
                ->lockForUpdate()
                ->first();

            if ($delivery === null || ! $delivery->isDue()) {
                return null;
            }

            if (! $delivery->webhook->isActive()) {
                $delivery->forceFill(['status' => WebhookDeliveryStatus::Failed, 'next_attempt_at' => null, 'last_error' => 'The endpoint is not active.'])->save();

                return null;
            }

            if (! $this->subscriptionAccess->hasWorkspaceAccess($delivery->webhook->workspace)) {
                $delivery->forceFill(['status' => WebhookDeliveryStatus::Failed, 'next_attempt_at' => null, 'last_error' => 'The workspace subscription has ended.'])->save();

                return null;
            }

            $delivery->forceFill(['attempts' => $delivery->attempts + 1, 'next_attempt_at' => null])->save();

            return $delivery;
        });
    }

    private function recordSuccess(WebhookDelivery $delivery, int $status): void
    {
        DB::transaction(function () use ($delivery, $status): void {
            $delivery->forceFill([
                'status' => WebhookDeliveryStatus::Succeeded,
                'last_response_status' => $status,
                'last_error' => null,
                'delivered_at' => now(),
            ])->save();

            $this->lockWebhook($delivery)->forceFill(['failure_count' => 0, 'last_success_at' => now()])->save();
        });
    }

    private function recordGone(WebhookDelivery $delivery): void
    {
        DB::transaction(function () use ($delivery): void {
            $delivery->forceFill(['status' => WebhookDeliveryStatus::Failed, 'last_response_status' => 410, 'last_error' => 'The endpoint answered 410 Gone and was disabled.'])->save();

            $this->lockWebhook($delivery)->forceFill(['status' => WebhookStatus::Disabled])->save();
        });
    }

    private function recordFailure(WebhookDelivery $delivery, ?int $status, string $error, int $retryAfter = 0): void
    {
        DB::transaction(function () use ($delivery, $status, $error, $retryAfter): void {
            $delivery->forceFill(['last_response_status' => $status, 'last_error' => $error]);

            if ($delivery->attempts <= count(self::RETRY_DELAYS)) {
                $delay = max($this->delayAfter($delivery->attempts), min($retryAfter, self::MAX_RETRY_AFTER));
                $delivery->next_attempt_at = now()->addSeconds($delay)->toImmutable();
                $delivery->save();

                DeliverWebhookJob::dispatch($delivery->id)->delay($delivery->next_attempt_at)->afterCommit();

                return;
            }

            $delivery->status = WebhookDeliveryStatus::Failed;
            $delivery->save();

            $this->recordExhaustedDelivery($this->lockWebhook($delivery));
        });
    }

    private function recordExhaustedDelivery(Webhook $webhook): void
    {
        $webhook->forceFill(['failure_count' => $webhook->failure_count + 1, 'last_failure_at' => now()]);

        if ($webhook->isActive() && $webhook->failure_count >= Webhook::FAILURE_LIMIT) {
            $webhook->status = WebhookStatus::Failed;

            Notification::send(
                $this->workspaceManagers->execute($webhook->workspace_id),
                new WebhookEndpointFailedNotification($webhook->id, $webhook->workspace_id, $webhook->url),
            );
        }

        $webhook->save();
    }

    private function lockWebhook(WebhookDelivery $delivery): Webhook
    {
        return Webhook::query()
            ->whereKey($delivery->webhook_id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** Seconds the receiver asked to wait (Retry-After as seconds or an HTTP date), or 0. */
    private function retryAfterSeconds(Response $response): int
    {
        $value = trim($response->header('Retry-After'));

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $date = $value === '' ? false : strtotime($value);

        return $date === false ? 0 : max(0, $date - now()->timestamp);
    }

    /** The scheduled delay after the given attempt, plus up to 10% jitter so retries do not arrive in bursts. */
    private function delayAfter(int $attempt): int
    {
        $delay = self::RETRY_DELAYS[$attempt - 1];

        return $delay + random_int(0, intdiv($delay, 10));
    }
}
