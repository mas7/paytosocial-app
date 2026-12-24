<?php

namespace App\Modules\SocialAccounts\Enums;

/**
 * A per-post option a channel lists choices for. Each name belongs to one
 * platform. Static lists are answered without a token or a provider call;
 * lists read from the provider are cached only where the provider allows it
 * (TikTok wants creator info fetched fresh before every post).
 */
enum ChannelOptionName: string
{
    case Boards = 'boards';
    case Sections = 'sections';
    case Privacy = 'privacy';
    case CreatorInfo = 'creator_info';
    case PostTypes = 'post_types';

    public function platform(): SocialPlatform
    {
        return match ($this) {
            self::Boards, self::Sections => SocialPlatform::Pinterest,
            self::Privacy => SocialPlatform::YouTube,
            self::CreatorInfo => SocialPlatform::TikTok,
            self::PostTypes => SocialPlatform::Instagram,
        };
    }

    public function isStatic(): bool
    {
        return $this === self::Privacy || $this === self::PostTypes;
    }

    public function isCached(): bool
    {
        return $this === self::Boards || $this === self::Sections;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
