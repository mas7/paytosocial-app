<?php

namespace App\Modules\DeveloperPlatform\Enums;

enum ApiScope: string
{
    case PostsRead = 'posts:read';
    case PostsWrite = 'posts:write';
    case AccountsRead = 'accounts:read';
    case AccountsWrite = 'accounts:write';
    case MediaRead = 'media:read';
    case MediaWrite = 'media:write';
    case WebhooksRead = 'webhooks:read';
    case WebhooksWrite = 'webhooks:write';
    case BillingRead = 'billing:read';
    case AnalyticsRead = 'analytics:read';
    case WorkspacesRead = 'workspaces:read';
    case WorkspacesWrite = 'workspaces:write';
    case Admin = 'admin';
}
