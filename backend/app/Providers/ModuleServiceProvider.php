<?php

namespace App\Providers;

use App\Modules\Assistant\AssistantServiceProvider;
use App\Modules\Billing\BillingServiceProvider;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\DeveloperPlatform\Policies\ApiKeyPolicy;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Policies\PostPolicy;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramIntegration;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramLoginIntegration;
use App\Modules\SocialAccounts\Integrations\LinkedIn\LinkedInIntegration;
use App\Modules\SocialAccounts\Integrations\Pinterest\PinterestIntegration;
use App\Modules\SocialAccounts\Integrations\Snapchat\SnapchatIntegration;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Integrations\Threads\ThreadsIntegration;
use App\Modules\SocialAccounts\Integrations\TikTok\TikTokIntegration;
use App\Modules\SocialAccounts\Integrations\Twitter\TwitterIntegration;
use App\Modules\SocialAccounts\Integrations\YouTube\YouTubeIntegration;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Policies\ChannelPolicy;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Templates\Policies\PostTemplatePolicy;
use App\Modules\Webhooks\WebhooksServiceProvider;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Policies\WorkspaceMemberPolicy;
use App\Modules\Workspaces\Policies\WorkspacePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(IdentityServiceProvider::class);
        $this->app->register(BillingServiceProvider::class);
        $this->app->register(NotificationsServiceProvider::class);
        $this->app->register(WebhooksServiceProvider::class);
        $this->app->register(AssistantServiceProvider::class);
        $this->app->singleton(SocialPlatformRegistry::class);

        $integrations = [
            'twitter' => TwitterIntegration::class,
            'linkedin' => LinkedInIntegration::class,
            'facebook' => FacebookIntegration::class,
            'instagram' => InstagramIntegration::class,
            'threads' => ThreadsIntegration::class,
            'youtube' => YouTubeIntegration::class,
            'pinterest' => PinterestIntegration::class,
            'tiktok' => TikTokIntegration::class,
            'snapchat' => SnapchatIntegration::class,
        ];

        foreach ($integrations as $platform => $integration) {
            $this->app->singleton("social.oauth.{$platform}", $integration);
            $this->app->singleton("social.refresh.{$platform}", $integration);
            $this->app->singleton("social.publisher.{$platform}", $integration);
            $this->app->singleton("social.destinations.{$platform}", $integration);
            $this->app->singleton("social.options.{$platform}", $integration);
        }

        // Instagram Login connects, lists and refreshes on its own; its channels publish through InstagramIntegration.
        $this->app->singleton('social.oauth.instagram_login', InstagramLoginIntegration::class);
        $this->app->singleton('social.refresh.instagram_login', InstagramLoginIntegration::class);
        $this->app->singleton('social.destinations.instagram_login', InstagramLoginIntegration::class);
    }

    /** The signed-in user, else the API key the request authenticated with, else the client address. */
    private static function principalKey(Request $request): string
    {
        $user = $request->user()?->getAuthIdentifier();
        $apiKey = $request->attributes->get('api_key');

        return match (true) {
            $user !== null => 'user:'.$user,
            $apiKey instanceof WorkspaceApiKey => 'api-key:'.$apiKey->id,
            $request->bearerToken() !== null => 'token:'.hash('sha256', $request->bearerToken()),
            default => 'ip:'.$request->ip(),
        };
    }

    public function boot(): void
    {
        $this->app->make(SocialPlatformRegistry::class);
        // Listing destinations, adding channels and refreshing a login call the network live and share the app's provider quota.
        RateLimiter::for('channel-destinations', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));
        RateLimiter::for('channel-refresh', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier()));
        // Removing a channel or a login locks the workspace and the posts it cancels.
        RateLimiter::for('channel-removals', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->user()?->getAuthIdentifier()));
        // The composer loads a channel's options each time a channel is picked; TikTok creator info is never cached.
        RateLimiter::for('channel-options', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier()));
        // Saving posts can check options with providers live; API keys (no user) are keyed by the key.
        RateLimiter::for('post-writes', fn (Request $request): Limit => Limit::perMinute(60)->by(self::principalKey($request)));
        // Inviting and reissuing email people who never signed up, so one person cannot send them in bulk.
        RateLimiter::for('invitation-emails', fn (Request $request): Limit => Limit::perHour(30)->by((string) $request->user()?->getAuthIdentifier()));
        Gate::policy(WorkspaceApiKey::class, ApiKeyPolicy::class);
        Gate::policy(PostTemplate::class, PostTemplatePolicy::class);
        Gate::policy(Channel::class, ChannelPolicy::class);
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Workspace::class, WorkspacePolicy::class);
        Gate::policy(WorkspaceMember::class, WorkspaceMemberPolicy::class);
        $this->loadRoutesFrom(app_path('Modules/Workspaces/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/PlatformAccess/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/DeveloperPlatform/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/Templates/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/Media/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/SocialAccounts/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/Publishing/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/Analytics/routes/api.php'));
        $this->loadRoutesFrom(app_path('Modules/Operations/routes/api.php'));
    }
}
