<?php

namespace App\Modules\SocialAccounts\Enums;

/** Whether a channel can still be published to. A connection's status is not copied here. */
enum ChannelStatus: string
{
    case Active = 'active';
    case NeedsReconnect = 'needs_reconnect';
    case LostAccess = 'lost_access';
}
