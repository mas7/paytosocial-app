<?php

namespace App\Modules\Publishing\Contracts;

use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Data\PublishingChannel;

interface SocialPublisher
{
    public function publish(
        PublishingChannel $channel,
        PublishPayload $payload,
        string $idempotencyKey,
    ): PublishResult;
}
