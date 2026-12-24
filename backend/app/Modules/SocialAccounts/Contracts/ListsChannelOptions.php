<?php

namespace App\Modules\SocialAccounts\Contracts;

use App\Modules\SocialAccounts\Data\ChannelOptions;
use App\Modules\SocialAccounts\Data\PublishingChannel;

interface ListsChannelOptions
{
    /**
     * Lists the choices this channel offers for one per-post option
     * (ChannelOptionName), read live from the provider unless the list is
     * static. Static lists never read the channel's token.
     *
     * @param  array<string, string>  $params  such as the board_id whose sections are listed
     */
    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions;
}
