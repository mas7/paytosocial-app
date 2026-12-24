<?php

namespace App\Modules\SocialAccounts\Enums;

/** Whether a login's credentials still work. */
enum ConnectionStatus: string
{
    case Active = 'active';
    case NeedsReconnect = 'needs_reconnect';
}
