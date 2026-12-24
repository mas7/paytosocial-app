<?php

namespace App\Modules\Publishing\Contracts;

use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Data\PublishingChannel;

/**
 * Implemented by providers that accept a post asynchronously (for example
 * TikTok): asks whether the accepted post is live yet. Returns a processing
 * result while it is not, and throws a platform failure if it failed.
 */
interface ConfirmsPublication
{
    public function confirm(PublishingChannel $channel, string $providerReference): PublishResult;
}
