<?php

namespace App\Modules\SocialAccounts\Events;

use App\Modules\SocialAccounts\Models\Channel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A channel was removed from its workspace. */
final class ChannelRemoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Channel $channel) {}
}
