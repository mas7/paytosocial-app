<?php

namespace App\Modules\SocialAccounts\Events;

use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A login stopped working; every channel it reaches needs it reconnected. */
final class ConnectionNeedsReconnect implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly SocialConnection $connection) {}
}
