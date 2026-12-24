<?php

namespace App\Modules\Billing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cashier verifies Stripe signatures only when a signing secret is set, so a
 * missing secret would silently accept forged events. Fail closed instead:
 * Stripe keeps retrying until STRIPE_WEBHOOK_SECRET is configured.
 */
class RequireStripeWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        if (blank(config('cashier.webhook.secret'))) {
            throw new RuntimeException('STRIPE_WEBHOOK_SECRET is not configured; refusing the Stripe webhook.');
        }

        return $next($request);
    }
}
