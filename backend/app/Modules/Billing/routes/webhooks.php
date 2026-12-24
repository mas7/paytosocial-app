<?php

use App\Modules\Billing\Http\Middleware\IgnoreStaleSubscriptionEvents;
use App\Modules\Billing\Http\Middleware\RequireStripeWebhookSecret;
use Illuminate\Support\Facades\Route;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Laravel\Cashier\Http\Middleware\VerifyWebhookSignature;

// Cashier's own webhook controller, registered here so the secret is required
// and the signature is checked before any stale-event bookkeeping. It is not
// in the "web" group, so CSRF never applies; Stripe's signature protects it.
Route::post(config('cashier.path').'/webhook', [WebhookController::class, 'handleWebhook'])
    ->middleware([RequireStripeWebhookSecret::class, VerifyWebhookSignature::class, IgnoreStaleSubscriptionEvents::class])
    ->name('cashier.webhook');
