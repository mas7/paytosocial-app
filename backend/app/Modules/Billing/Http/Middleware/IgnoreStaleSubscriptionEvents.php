<?php

namespace App\Modules\Billing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Subscription;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe may deliver events out of order, and Cashier applies each
 * subscription event's payload as-is, so a late, older event could bring back
 * a cancelled subscription. This acknowledges and skips subscription events
 * older than the newest one already applied, and records the newest one.
 */
class IgnoreStaleSubscriptionEvents
{
    public function handle(Request $request, Closure $next): Response
    {
        $event = json_decode($request->getContent(), true);

        if (! $this->isSubscriptionEvent($event)) {
            return $next($request);
        }

        $subscriptionId = $event['data']['object']['id'];
        $eventAt = Carbon::createFromTimestamp($event['created']);

        if ($this->hasNewerEventThan($subscriptionId, $eventAt)) {
            return new HttpResponse('Stale event ignored', 200);
        }

        $response = $next($request);

        if ($response->isSuccessful()) {
            Subscription::query()
                ->where('stripe_id', $subscriptionId)
                ->update(['stripe_event_at' => $eventAt]);
        }

        return $response;
    }

    private function isSubscriptionEvent(mixed $event): bool
    {
        return is_array($event)
            && is_string($event['type'] ?? null)
            && str_starts_with($event['type'], 'customer.subscription.')
            && is_string($event['data']['object']['id'] ?? null)
            && is_int($event['created'] ?? null);
    }

    private function hasNewerEventThan(string $subscriptionId, Carbon $eventAt): bool
    {
        return Subscription::query()
            ->where('stripe_id', $subscriptionId)
            ->where('stripe_event_at', '>', $eventAt)
            ->exists();
    }
}
