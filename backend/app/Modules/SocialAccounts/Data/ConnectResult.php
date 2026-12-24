<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;

/**
 * The outcome of an OAuth connect: the saved login, any channel added
 * straight away, whether the person still has to pick destinations, and,
 * for a Reconnect, whether the same person signed in (reconnect) and which
 * login they meant to reconnect.
 */
final readonly class ConnectResult
{
    public const NEXT_PICK = 'pick';

    public const NEXT_DONE = 'done';

    public const RECONNECT_SAME = 'same_account';

    public const RECONNECT_DIFFERENT = 'different_account';

    /** @param list<Channel> $channels */
    public function __construct(
        public SocialConnection $connection,
        public SocialPlatform $platform,
        public array $channels,
        public string $next,
        public ?string $reconnect = null,
        public ?string $reconnectedConnectionId = null,
    ) {}

    public function needsPick(): bool
    {
        return $this->next === self::NEXT_PICK;
    }

    public function reachedDifferentAccount(): bool
    {
        return $this->reconnect === self::RECONNECT_DIFFERENT;
    }
}
