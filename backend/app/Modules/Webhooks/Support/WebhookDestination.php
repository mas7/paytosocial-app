<?php

namespace App\Modules\Webhooks\Support;

/** A checked endpoint: curl connects only to the addresses that passed the check. */
final readonly class WebhookDestination
{
    /** @param list<string> $curlResolve CURLOPT_RESOLVE entries ("host:port:address") */
    public function __construct(public array $curlResolve) {}
}
