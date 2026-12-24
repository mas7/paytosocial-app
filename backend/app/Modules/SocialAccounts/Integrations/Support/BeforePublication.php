<?php

namespace App\Modules\SocialAccounts\Integrations\Support;

use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use Closure;

/**
 * Runs publishing steps that cannot make the post live on their own. Only
 * the final step can leave an outcome unknown; a temporary error or an
 * unreadable reply before it means nothing was published.
 */
final class BeforePublication
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $steps
     * @return TResult
     */
    public static function run(Closure $steps): mixed
    {
        try {
            return $steps();
        } catch (TemporaryPlatformFailure|InvalidPlatformPayload $exception) {
            throw new PublicationNotStarted($exception);
        }
    }
}
