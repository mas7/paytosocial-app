<?php

namespace Tests\Contract\SocialPlatforms;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramIntegration;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramLoginIntegration;
use App\Modules\SocialAccounts\Integrations\LinkedIn\LinkedInIntegration;
use App\Modules\SocialAccounts\Integrations\Pinterest\PinterestIntegration;
use App\Modules\SocialAccounts\Integrations\Snapchat\SnapchatIntegration;
use App\Modules\SocialAccounts\Integrations\Threads\ThreadsIntegration;
use App\Modules\SocialAccounts\Integrations\TikTok\TikTokIntegration;
use App\Modules\SocialAccounts\Integrations\Twitter\TwitterIntegration;
use App\Modules\SocialAccounts\Integrations\YouTube\YouTubeIntegration;
use Illuminate\Support\Facades\Http;

final class ProviderDataset
{
    /**
     * @return array<string, array{
     *     platform: SocialPlatform,
     *     integration: class-string,
     *     config: array<string, mixed>,
     *     authorization_host: string,
     *     authorization_path: string,
     *     authorization_scope: string,
     *     oauth_fakes: array<string, mixed>,
     *     login: array{provider: string, id: string, name: string}|array{},
     *     channel: array{external_id: string, kind: string, handle: string|null}|array{},
     *     destination_scopes: list<string>,
     *     destination_fakes: array<string, mixed>,
     *     destinations: list<array{external_id: string, kind: string, name: string, handle: string|null, can_publish: bool}>,
     *     refreshable: bool,
     *     refresh_fakes: array<string, mixed>,
     *     refresh: array<string, mixed>|null,
     *     publish_fakes: array<string, mixed>,
     *     publish: array<string, mixed>|null,
     *     publish_settings: array<string, mixed>,
     *     publish_media?: list<string>,
     * }>
     */
    public static function all(): array
    {
        return [
            'twitter' => [
                'platform' => SocialPlatform::Twitter,
                'integration' => TwitterIntegration::class,
                'config' => [
                    'client_id' => 'twitter-client',
                    'client_secret' => 'twitter-secret',
                    'redirect_uri' => 'https://app.test/oauth/twitter/callback',
                ],
                'authorization_host' => 'twitter.com',
                'authorization_path' => '/i/oauth2/authorize',
                'authorization_scope' => 'tweet.read',
                'oauth_fakes' => [
                    'api.twitter.com/2/oauth2/token' => ['access_token' => 'twitter-access', 'refresh_token' => 'twitter-refresh', 'expires_in' => 7200],
                    'api.twitter.com/2/users/me*' => ['data' => ['id' => 'twitter-user', 'username' => 'writer', 'name' => 'Writer', 'profile_image_url' => 'https://cdn.test/twitter.jpg']],
                ],
                'login' => ['provider' => 'x', 'id' => 'twitter-user', 'name' => 'Writer'],
                'channel' => ['external_id' => 'twitter-user', 'kind' => 'profile', 'handle' => 'writer'],
                'destination_scopes' => ['tweet.read', 'users.read', 'tweet.write'],
                'destination_fakes' => [
                    'api.twitter.com/2/users/me*' => ['data' => ['id' => 'twitter-user', 'username' => 'writer', 'name' => 'Writer', 'profile_image_url' => 'https://cdn.test/twitter.jpg']],
                ],
                'destinations' => [
                    ['external_id' => 'twitter-user', 'kind' => 'profile', 'name' => 'Writer', 'handle' => 'writer', 'can_publish' => true],
                ],
                'refreshable' => true,
                'refresh_fakes' => ['api.twitter.com/2/oauth2/token' => ['access_token' => 'twitter-refreshed', 'refresh_token' => 'twitter-refresh-2', 'expires_in' => 7200]],
                'refresh' => ['access' => 'twitter-refreshed', 'refresh' => 'twitter-refresh-2'],
                'publish_fakes' => ['api.twitter.com/2/tweets' => ['data' => ['id' => 'tweet-1']], 'api.x.com/2/media/upload' => ['data' => ['id' => 'media-1']]],
                'publish' => ['id' => 'tweet-1'],
                'publish_settings' => [],
            ],
            'linkedin' => [
                'platform' => SocialPlatform::LinkedIn,
                'integration' => LinkedInIntegration::class,
                'config' => [
                    'client_id' => 'linkedin-client',
                    'client_secret' => 'linkedin-secret',
                    'redirect_uri' => 'https://app.test/oauth/linkedin/callback',
                    'api_version' => '202606',
                ],
                'authorization_host' => 'www.linkedin.com',
                'authorization_path' => '/oauth/v2/authorization',
                'authorization_scope' => 'openid',
                'oauth_fakes' => [
                    'www.linkedin.com/oauth/v2/accessToken' => ['access_token' => 'linkedin-access', 'refresh_token' => 'linkedin-refresh', 'expires_in' => 5184000, 'scope' => 'email,openid,profile,r_organization_admin,w_member_social'],
                    'api.linkedin.com/v2/userinfo' => ['sub' => 'linkedin-user', 'name' => 'LinkedIn User', 'picture' => 'https://cdn.test/linkedin.jpg'],
                ],
                'login' => ['provider' => 'linkedin', 'id' => 'linkedin-user', 'name' => 'LinkedIn User'],
                'channel' => ['external_id' => 'linkedin-user', 'kind' => 'profile', 'handle' => null],
                'destination_scopes' => ['openid', 'profile', 'w_member_social', 'r_organization_admin'],
                'destination_fakes' => [
                    'api.linkedin.com/v2/userinfo' => ['sub' => 'linkedin-user', 'name' => 'LinkedIn User', 'picture' => 'https://cdn.test/linkedin.jpg'],
                    'api.linkedin.com/rest/organizationAcls*' => ['elements' => [
                        ['organization' => 'urn:li:organization:1001', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED'],
                    ]],
                    'api.linkedin.com/rest/organizations/1001' => ['id' => 1001, 'localizedName' => 'Acme Inc', 'vanityName' => 'acme'],
                ],
                'destinations' => [
                    ['external_id' => 'linkedin-user', 'kind' => 'profile', 'name' => 'LinkedIn User', 'handle' => null, 'can_publish' => true],
                    ['external_id' => '1001', 'kind' => 'organization', 'name' => 'Acme Inc', 'handle' => 'acme', 'can_publish' => false],
                ],
                'refreshable' => true,
                'refresh_fakes' => ['www.linkedin.com/oauth/v2/accessToken' => ['access_token' => 'linkedin-refreshed', 'refresh_token' => 'linkedin-refresh-2', 'expires_in' => 5184000]],
                'refresh' => ['access' => 'linkedin-refreshed', 'refresh' => 'linkedin-refresh-2'],
                'publish_fakes' => ['api.linkedin.com/rest/posts' => Http::response([], 201, ['x-restli-id' => 'urn:li:share:linkedin-post'])],
                'publish' => ['id' => 'linkedin-post'],
                'publish_settings' => [],
            ],
            'facebook' => [
                'platform' => SocialPlatform::Facebook,
                'integration' => FacebookIntegration::class,
                'config' => [
                    'app_id' => 'facebook-app',
                    'app_secret' => 'facebook-secret',
                    'redirect_uri' => 'https://app.test/oauth/facebook/callback',
                ],
                'authorization_host' => 'www.facebook.com',
                'authorization_path' => '/v21.0/dialog/oauth',
                'authorization_scope' => 'pages_show_list',
                'oauth_fakes' => [
                    'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'facebook-access', 'expires_in' => 5184000],
                    'graph.facebook.com/v21.0/me*' => ['id' => 'facebook-user', 'name' => 'Facebook User', 'picture' => ['data' => ['url' => 'https://cdn.test/facebook.jpg']]],
                    'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => ['pages_show_list', 'pages_manage_posts', 'public_profile']]],
                ],
                'login' => ['provider' => 'facebook_login', 'id' => 'facebook-user', 'name' => 'Facebook User'],
                'channel' => ['external_id' => 'page-1', 'kind' => 'page', 'handle' => 'pageone'],
                'destination_scopes' => ['pages_show_list', 'pages_manage_posts', 'business_management'],
                'destination_fakes' => [
                    'graph.facebook.com/v21.0/me/accounts*' => Http::sequence()
                        ->push(['data' => [
                            ['id' => 'page-1', 'name' => 'Page One', 'username' => 'pageone', 'access_token' => 'page-1-token', 'tasks' => ['ANALYZE', 'CREATE_CONTENT', 'MANAGE']],
                        ], 'paging' => ['next' => 'https://graph.facebook.com/v21.0/me/accounts?after=cursor-1']])
                        ->push(['data' => [
                            ['id' => 'page-2', 'name' => 'Page Two', 'access_token' => 'page-2-token', 'tasks' => ['ANALYZE']],
                        ]]),
                    'graph.facebook.com/v21.0/me/businesses*' => ['data' => [['id' => 'biz-1']]],
                    'graph.facebook.com/v21.0/biz-1/owned_pages*' => ['data' => [
                        ['id' => 'page-1', 'name' => 'Page One (duplicate)', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']],
                        ['id' => 'page-3', 'name' => 'Page Three', 'access_token' => 'page-3-token', 'tasks' => ['CREATE_CONTENT']],
                    ]],
                    'graph.facebook.com/v21.0/biz-1/client_pages*' => ['data' => []],
                ],
                'destinations' => [
                    ['external_id' => 'page-1', 'kind' => 'page', 'name' => 'Page One', 'handle' => 'pageone', 'can_publish' => true],
                    ['external_id' => 'page-2', 'kind' => 'page', 'name' => 'Page Two', 'handle' => null, 'can_publish' => false],
                    ['external_id' => 'page-3', 'kind' => 'page', 'name' => 'Page Three', 'handle' => null, 'can_publish' => true],
                ],
                'refreshable' => false,
                'refresh_fakes' => [],
                'refresh' => null,
                'publish_fakes' => ['graph.facebook.com/v21.0/page-1/feed' => ['id' => 'page-1_post-1']],
                'publish' => ['id' => 'page-1_post-1'],
                'publish_settings' => [],
            ],
            'instagram' => [
                'platform' => SocialPlatform::Instagram,
                'integration' => InstagramIntegration::class,
                'config' => [
                    'app_id' => 'instagram-app',
                    'app_secret' => 'instagram-secret',
                    'redirect_uri' => 'https://app.test/oauth/instagram/callback',
                ],
                'authorization_host' => 'www.facebook.com',
                'authorization_path' => '/v21.0/dialog/oauth',
                'authorization_scope' => 'instagram_basic',
                'oauth_fakes' => [
                    'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'instagram-access', 'expires_in' => 5184000],
                    'graph.facebook.com/v21.0/me*' => ['id' => 'facebook-user', 'name' => 'Facebook User', 'picture' => ['data' => ['url' => 'https://cdn.test/facebook.jpg']]],
                    'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => ['instagram_basic', 'instagram_content_publish', 'pages_show_list']]],
                ],
                'login' => ['provider' => 'facebook_login', 'id' => 'facebook-user', 'name' => 'Facebook User'],
                'channel' => ['external_id' => 'ig-1', 'kind' => 'business_account', 'handle' => 'studio'],
                'destination_scopes' => ['instagram_basic', 'instagram_content_publish', 'pages_show_list'],
                'destination_fakes' => [
                    'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
                        ['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => 'ig-1', 'username' => 'studio', 'name' => 'Studio', 'profile_picture_url' => 'https://cdn.test/ig.jpg']],
                        ['id' => 'page-2', 'name' => 'Page Two', 'access_token' => 'page-2-token', 'tasks' => ['CREATE_CONTENT']],
                    ]],
                    'graph.facebook.com/v21.0/me/businesses*' => Http::response(['error' => ['code' => 200, 'message' => 'Requires business_management']], 403),
                ],
                'destinations' => [
                    ['external_id' => 'ig-1', 'kind' => 'business_account', 'name' => 'Studio', 'handle' => 'studio', 'can_publish' => true],
                ],
                'refreshable' => false,
                'refresh_fakes' => [],
                'refresh' => null,
                'publish_fakes' => ['graph.facebook.com/v21.0/ig-1/media_publish*' => ['id' => 'ig-post'], 'graph.facebook.com/v21.0/ig-1/media*' => ['id' => 'ig-container'], 'graph.facebook.com/v21.0/ig-container?fields=status_code' => ['status_code' => 'FINISHED'], 'graph.facebook.com/v21.0/ig-post*' => ['permalink' => 'https://instagram.com/p/ig-post']],
                'publish' => ['id' => 'ig-post'],
                'publish_settings' => [],
            ],
            'threads' => [
                'platform' => SocialPlatform::Threads,
                'integration' => ThreadsIntegration::class,
                'config' => [
                    'app_id' => 'threads-app',
                    'app_secret' => 'threads-secret',
                    'redirect_uri' => 'https://app.test/oauth/threads/callback',
                ],
                'authorization_host' => 'threads.net',
                'authorization_path' => '/oauth/authorize',
                'authorization_scope' => 'threads_basic',
                'oauth_fakes' => [
                    'graph.threads.net/oauth/access_token*' => ['access_token' => 'threads-short', 'user_id' => 'threads-user'],
                    'graph.threads.net/access_token*' => ['access_token' => 'threads-access', 'expires_in' => 5184000],
                    'graph.threads.net/v1.0/me*' => ['id' => 'threads-user', 'username' => 'threads_writer', 'name' => 'Threads Writer', 'threads_profile_picture_url' => 'https://cdn.test/threads.jpg'],
                ],
                'login' => ['provider' => 'threads', 'id' => 'threads-user', 'name' => 'Threads Writer'],
                'channel' => ['external_id' => 'threads-user', 'kind' => 'profile', 'handle' => 'threads_writer'],
                'destination_scopes' => ['threads_basic', 'threads_content_publish'],
                'destination_fakes' => [
                    'graph.threads.net/v1.0/me*' => ['id' => 'threads-user', 'username' => 'threads_writer', 'name' => 'Threads Writer', 'threads_profile_picture_url' => 'https://cdn.test/threads.jpg'],
                ],
                'destinations' => [
                    ['external_id' => 'threads-user', 'kind' => 'profile', 'name' => 'Threads Writer', 'handle' => 'threads_writer', 'can_publish' => true],
                ],
                'refreshable' => false,
                'refresh_fakes' => [],
                'refresh' => null,
                'publish_fakes' => ['graph.threads.net/v1.0/threads-user/threads_publish*' => ['id' => 'threads-post'], 'graph.threads.net/v1.0/threads-user/threads*' => ['id' => 'threads-container'], 'graph.threads.net/v1.0/threads-post*' => ['permalink' => 'https://www.threads.com/@threads_writer/post/ThRdCoDe']],
                'publish' => ['id' => 'threads-post'],
                'publish_settings' => [],
            ],
            'youtube' => [
                'platform' => SocialPlatform::YouTube,
                'integration' => YouTubeIntegration::class,
                'config' => [
                    'client_id' => 'youtube-client',
                    'client_secret' => 'youtube-secret',
                    'redirect_uri' => 'https://app.test/oauth/youtube/callback',
                ],
                'authorization_host' => 'accounts.google.com',
                'authorization_path' => '/o/oauth2/v2/auth',
                'authorization_scope' => 'youtube.upload',
                'oauth_fakes' => [
                    'oauth2.googleapis.com/token' => ['access_token' => 'youtube-access', 'refresh_token' => 'youtube-refresh', 'expires_in' => 3600],
                    'www.googleapis.com/oauth2/v2/userinfo' => ['id' => 'google-user', 'name' => 'YouTube User'],
                ],
                'login' => ['provider' => 'google', 'id' => 'google-user', 'name' => 'YouTube User'],
                'channel' => ['external_id' => 'channel-1', 'kind' => 'channel', 'handle' => '@channelone'],
                'destination_scopes' => ['openid', 'https://www.googleapis.com/auth/youtube.upload'],
                'destination_fakes' => [
                    'youtube.googleapis.com/youtube/v3/channels*' => ['items' => [['id' => 'channel-1', 'snippet' => ['title' => 'Channel One', 'customUrl' => '@channelone', 'thumbnails' => ['default' => ['url' => 'https://cdn.test/youtube.jpg']]]]]],
                ],
                'destinations' => [
                    ['external_id' => 'channel-1', 'kind' => 'channel', 'name' => 'Channel One', 'handle' => '@channelone', 'can_publish' => true],
                ],
                'refreshable' => true,
                'refresh_fakes' => ['oauth2.googleapis.com/token' => ['access_token' => 'youtube-refreshed', 'refresh_token' => 'youtube-refresh-2', 'expires_in' => 3600]],
                'refresh' => ['access' => 'youtube-refreshed', 'refresh' => 'youtube-refresh-2'],
                'publish_fakes' => ['www.googleapis.com/upload/youtube/v3/videos*' => Http::response([], 200, ['Location' => 'https://upload.youtube.test/video-1']), 'upload.youtube.test/video-1' => ['id' => 'video-1']],
                'publish' => ['id' => 'video-1'],
                'publish_settings' => ['privacy' => 'unlisted'],
                'publish_media' => ['https://cdn.test/clip.mp4'],
            ],
            'pinterest' => [
                'platform' => SocialPlatform::Pinterest,
                'integration' => PinterestIntegration::class,
                'config' => [
                    'app_id' => 'pinterest-app',
                    'app_secret' => 'pinterest-secret',
                    'redirect_uri' => 'https://app.test/oauth/pinterest/callback',
                    'use_sandbox' => false,
                ],
                'authorization_host' => 'www.pinterest.com',
                'authorization_path' => '/oauth/',
                'authorization_scope' => 'boards:read',
                'oauth_fakes' => [
                    'api.pinterest.com/v5/oauth/token' => ['access_token' => 'pinterest-access', 'refresh_token' => 'pinterest-refresh', 'expires_in' => 2592000],
                    'api.pinterest.com/v5/user_account' => ['username' => 'pin_writer', 'profile_image' => 'https://cdn.test/pinterest.jpg'],
                ],
                'login' => ['provider' => 'pinterest', 'id' => 'pin_writer', 'name' => 'pin_writer'],
                'channel' => ['external_id' => 'pin_writer', 'kind' => 'profile', 'handle' => 'pin_writer'],
                'destination_scopes' => ['boards:read', 'pins:write'],
                'destination_fakes' => [
                    'api.pinterest.com/v5/user_account' => ['username' => 'pin_writer', 'profile_image' => 'https://cdn.test/pinterest.jpg'],
                ],
                'destinations' => [
                    ['external_id' => 'pin_writer', 'kind' => 'profile', 'name' => 'pin_writer', 'handle' => 'pin_writer', 'can_publish' => true],
                ],
                'refreshable' => true,
                'refresh_fakes' => ['api.pinterest.com/v5/oauth/token' => ['access_token' => 'pinterest-refreshed', 'refresh_token' => 'pinterest-refresh-2', 'expires_in' => 2592000]],
                'refresh' => ['access' => 'pinterest-refreshed', 'refresh' => 'pinterest-refresh-2'],
                'publish_fakes' => ['api.pinterest.com/v5/pins' => ['id' => 'pin-1', 'link' => 'https://pinterest.com/pin/pin-1']],
                'publish' => ['id' => 'pin-1'],
                'publish_settings' => ['board_id' => 'board-1'],
            ],
            'tiktok' => [
                'platform' => SocialPlatform::TikTok,
                'integration' => TikTokIntegration::class,
                'config' => [
                    'client_key' => 'tiktok-key',
                    'client_secret' => 'tiktok-secret',
                    'redirect_uri' => 'https://app.test/oauth/tiktok/callback',
                ],
                'authorization_host' => 'www.tiktok.com',
                'authorization_path' => '/v2/auth/authorize/',
                'authorization_scope' => 'user.info.basic',
                'oauth_fakes' => [
                    'open.tiktokapis.com/v2/oauth/token/' => ['access_token' => 'tiktok-access', 'refresh_token' => 'tiktok-refresh', 'expires_in' => 86400, 'refresh_expires_in' => 31536000, 'open_id' => 'tiktok-user'],
                    'open.tiktokapis.com/v2/user/info/*' => ['data' => ['user' => ['open_id' => 'tiktok-user', 'display_name' => 'TikTok User', 'avatar_url' => 'https://cdn.test/tiktok.jpg']]],
                ],
                'login' => ['provider' => 'tiktok', 'id' => 'tiktok-user', 'name' => 'TikTok User'],
                'channel' => ['external_id' => 'tiktok-user', 'kind' => 'profile', 'handle' => 'tiktok_user'],
                'destination_scopes' => ['user.info.basic', 'video.publish'],
                'destination_fakes' => [
                    'open.tiktokapis.com/v2/user/info/*' => ['data' => ['user' => ['open_id' => 'tiktok-user', 'display_name' => 'TikTok User', 'avatar_url' => 'https://cdn.test/tiktok.jpg']]],
                ],
                'destinations' => [
                    ['external_id' => 'tiktok-user', 'kind' => 'profile', 'name' => 'TikTok User', 'handle' => 'TikTok User', 'can_publish' => true],
                ],
                'refreshable' => true,
                'refresh_fakes' => ['open.tiktokapis.com/v2/oauth/token/' => ['access_token' => 'tiktok-refreshed', 'refresh_token' => 'tiktok-refresh-2', 'expires_in' => 86400, 'refresh_expires_in' => 31536000]],
                'refresh' => ['access' => 'tiktok-refreshed', 'refresh' => 'tiktok-refresh-2'],
                'publish_fakes' => [
                    'open.tiktokapis.com/v2/post/publish/creator_info/query/' => ['data' => ['privacy_level_options' => ['SELF_ONLY']], 'error' => ['code' => 'ok']],
                    'open.tiktokapis.com/v2/post/publish/video/init/' => ['data' => ['publish_id' => 'tiktok-post', 'upload_url' => 'https://upload.tiktok.test/video-1']],
                    'upload.tiktok.test/video-1' => Http::response('', 201),
                ],
                'publish' => ['processing' => 'tiktok-post'],
                'publish_media' => ['https://cdn.test/clip.mp4'],
                'publish_settings' => ['privacy_level' => 'SELF_ONLY', 'disable_comment' => true, 'disable_duet' => true, 'disable_stitch' => false],
            ],
            'snapchat' => [
                'platform' => SocialPlatform::Snapchat,
                'integration' => SnapchatIntegration::class,
                'config' => [
                    'client_id' => 'snapchat-client',
                    'client_secret' => 'snapchat-secret',
                    'redirect_uri' => 'https://app.test/oauth/snapchat/callback',
                ],
                'authorization_host' => 'accounts.snapchat.com',
                'authorization_path' => '/login/oauth2/authorize',
                'authorization_scope' => 'snapchat_business_accounts.api',
                'oauth_fakes' => [],
                'login' => [],
                'channel' => [],
                'destination_scopes' => [],
                'destination_fakes' => [],
                'destinations' => [],
                'refreshable' => false,
                'refresh_fakes' => [],
                'refresh' => null,
                'publish_fakes' => [],
                'publish' => null,
                'publish_settings' => ['type' => 'stories'],
            ],
        ];
    }

    /**
     * Instagram Login, the second route to Instagram: one professional
     * account, no Facebook Page. It is not in all() because publishing goes
     * through InstagramIntegration.
     *
     * @return array{config: array<string, string>, token_shapes: array<string, array<string, mixed>>, oauth_fakes: array<string, mixed>, me: array<string, mixed>, refresh_fakes: array<string, mixed>}
     */
    public static function instagramLogin(): array
    {
        $me = ['id' => 'app-scoped-1', 'user_id' => '17841400000000001', 'username' => 'studio', 'name' => 'Studio', 'profile_picture_url' => 'https://cdn.test/ig.jpg', 'account_type' => 'BUSINESS'];

        return [
            'integration' => InstagramLoginIntegration::class,
            'config' => [
                'app_id' => 'ig-login-app',
                'app_secret' => 'ig-login-secret',
                'redirect_uri' => 'https://app.test/oauth/instagram/callback',
            ],
            'token_shapes' => [
                'flat' => ['access_token' => 'ig-short', 'user_id' => 17841400000000001, 'permissions' => 'instagram_business_basic,instagram_business_content_publish'],
                'data list' => ['data' => [['access_token' => 'ig-short', 'user_id' => '17841400000000001', 'permissions' => ['instagram_business_basic', 'instagram_business_content_publish']]]],
            ],
            'oauth_fakes' => [
                'graph.instagram.com/access_token*' => ['access_token' => 'ig-long', 'token_type' => 'bearer', 'expires_in' => 5183944],
                'graph.instagram.com/v21.0/me*' => $me,
            ],
            'me' => $me,
            'refresh_fakes' => [
                'graph.instagram.com/refresh_access_token*' => ['access_token' => 'ig-refreshed', 'token_type' => 'bearer', 'expires_in' => 5184000],
            ],
        ];
    }
}
