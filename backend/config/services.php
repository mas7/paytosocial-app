<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'social' => [
        'twitter' => [
            'client_id' => env('TWITTER_CLIENT_ID'),
            'client_secret' => env('TWITTER_CLIENT_SECRET'),
            'redirect_uri' => env('TWITTER_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/twitter/callback'),
        ],
        'linkedin' => [
            'client_id' => env('LINKEDIN_CLIENT_ID'),
            'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
            'redirect_uri' => env('LINKEDIN_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/linkedin/callback'),
            'api_version' => env('LINKEDIN_API_VERSION', '202606'),
        ],
        'facebook' => [
            'app_id' => env('FACEBOOK_APP_ID'),
            'app_secret' => env('FACEBOOK_APP_SECRET'),
            'redirect_uri' => env('FACEBOOK_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/facebook/callback'),
        ],
        'instagram' => [
            'app_id' => env('INSTAGRAM_APP_ID', env('FACEBOOK_APP_ID')),
            'app_secret' => env('INSTAGRAM_APP_SECRET', env('FACEBOOK_APP_SECRET')),
            'redirect_uri' => env('INSTAGRAM_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/instagram/callback'),
        ],
        // Instagram Login (one professional account, no Facebook Page): the Instagram app id and secret from the
        // Meta app's "API setup with Instagram login", sharing the Instagram callback URL.
        'instagram_login' => [
            'app_id' => env('INSTAGRAM_LOGIN_APP_ID'),
            'app_secret' => env('INSTAGRAM_LOGIN_APP_SECRET'),
            // .env.example leaves this empty, so an empty value also falls back to the Instagram callback.
            'redirect_uri' => env('INSTAGRAM_LOGIN_REDIRECT_URI') ?: env('INSTAGRAM_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/instagram/callback'),
        ],
        'threads' => [
            'app_id' => env('THREADS_APP_ID'),
            'app_secret' => env('THREADS_APP_SECRET'),
            'redirect_uri' => env('THREADS_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/threads/callback'),
        ],
        'youtube' => [
            'client_id' => env('YOUTUBE_CLIENT_ID'),
            'client_secret' => env('YOUTUBE_CLIENT_SECRET'),
            'redirect_uri' => env('YOUTUBE_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/youtube/callback'),
        ],
        'pinterest' => [
            'app_id' => env('PINTEREST_APP_ID'),
            'app_secret' => env('PINTEREST_APP_SECRET'),
            'redirect_uri' => env('PINTEREST_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/pinterest/callback'),
            'use_sandbox' => env('PINTEREST_USE_SANDBOX', false),
        ],
        'tiktok' => [
            'client_key' => env('TIKTOK_CLIENT_KEY'),
            'client_secret' => env('TIKTOK_CLIENT_SECRET'),
            'redirect_uri' => env('TIKTOK_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/tiktok/callback'),
        ],
        'snapchat' => [
            'client_id' => env('SNAPCHAT_CLIENT_ID', env('SNAPCHAT_LOGIN_CLIENT_ID')),
            'client_secret' => env('SNAPCHAT_CLIENT_SECRET', env('SNAPCHAT_LOGIN_CLIENT_SECRET')),
            'redirect_uri' => env('SNAPCHAT_REDIRECT_URI', env('APP_URL').'/api/v1/social-accounts/oauth/snapchat/callback'),
        ],
    ],

    // The assistant uses the Gemini Interactions API; it is unavailable without a key.
    'gemini' => [
        'api_key' => env('GOOGLE_GENERATIVE_AI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

];
