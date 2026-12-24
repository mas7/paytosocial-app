<?php

namespace App\Modules\SocialAccounts\Enums;

enum SocialPlatform: string
{
    case Twitter = 'twitter';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case LinkedIn = 'linkedin';
    case YouTube = 'youtube';
    case TikTok = 'tiktok';
    case Pinterest = 'pinterest';
    case Snapchat = 'snapchat';
    case Threads = 'threads';
}
