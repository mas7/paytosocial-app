<?php

namespace App\Modules\SocialAccounts\Events;

use App\Modules\SocialAccounts\Models\Channel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A channel was added to its workspace, or a removed one was added back. */
final class ChannelAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Channel $channel) {}
}
