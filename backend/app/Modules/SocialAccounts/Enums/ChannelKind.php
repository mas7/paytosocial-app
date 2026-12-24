<?php

namespace App\Modules\SocialAccounts\Enums;

/** What sort of destination a channel is on its platform. */
enum ChannelKind: string
{
    case Page = 'page';
    case Organization = 'organization';
    case Profile = 'profile';
    case BusinessAccount = 'business_account';
    case Channel = 'channel';
    case Group = 'group';
}
