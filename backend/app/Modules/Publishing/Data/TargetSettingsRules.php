<?php

namespace App\Modules\Publishing\Data;

use App\Modules\SocialAccounts\Enums\SocialPlatform;

/**
 * The provider-specific settings each platform accepts on a publishing
 * target, by shape. Values with choices (a Pinterest board, a TikTok privacy
 * level) are then checked against the channel's own options through
 * SocialAccounts' CheckChannelOptions.
 */
final class TargetSettingsRules
{
    public const TIKTOK_PRIVACY_LEVELS = ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'];

    /** @return array<string, list<string>> */
    public static function for(SocialPlatform $platform): array
    {
        return match ($platform) {
            SocialPlatform::TikTok => [
                'privacy_level' => ['required', 'string', 'in:'.implode(',', self::TIKTOK_PRIVACY_LEVELS)],
                'disable_comment' => ['sometimes', 'boolean'],
                'disable_duet' => ['sometimes', 'boolean'],
                'disable_stitch' => ['sometimes', 'boolean'],
                'brand_content_toggle' => ['sometimes', 'boolean'],
                'brand_organic_toggle' => ['sometimes', 'boolean'],
            ],
            SocialPlatform::YouTube => [
                'privacy' => ['sometimes', 'string', 'in:public,private,unlisted'],
            ],
            SocialPlatform::Pinterest => [
                'board_id' => ['required', 'string', 'max:64'],
                'board_section_id' => ['sometimes', 'string', 'max:64'],
            ],
            SocialPlatform::Instagram => [
                'post_type' => ['sometimes', 'in:post,reel,story'],
            ],
            default => [],
        };
    }
}
