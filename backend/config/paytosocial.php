<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    // Website contact messages go only to this address.
    'support_email' => env('SUPPORT_EMAIL', 'support@paytosocial.com'),
    'assistant' => [
        'daily_user_limit' => 100,
        'daily_workspace_limit' => 500,
    ],
    'webhooks' => [
        'max_per_workspace' => 10,
        // Lets local development send webhooks to localhost or private
        // addresses. Ignored in production.
        'allow_private_networks' => (bool) env('WEBHOOKS_ALLOW_PRIVATE_NETWORKS', false),
    ],
    'request_id_header' => 'X-Request-ID',
    'workspace_header' => 'X-Workspace-ID',
    'machine_secret' => env('MACHINE_SECRET'),
    'media_disk' => env('MEDIA_DISK', 'public'),
    'profile_image_url' => env('PROFILE_IMAGE_URL'),
    'billing' => [
        // The only plan: $49 USD per month, with one 30-day no-card trial per account.
        'price_id' => env('STRIPE_PRICE_ID'),
        'price_cents' => 4900,
        'currency' => 'usd',
        'interval' => 'month',
        'trial_days' => 30,
    ],
    'platform_admin' => [
        'name' => env('PLATFORM_ADMIN_NAME', 'PayToSocial Admin'),
        'email' => env('PLATFORM_ADMIN_EMAIL'),
        'password' => env('PLATFORM_ADMIN_PASSWORD'),
    ],
];
