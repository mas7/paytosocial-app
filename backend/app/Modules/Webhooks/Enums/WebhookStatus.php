<?php

namespace App\Modules\Webhooks\Enums;

/**
 * - Active: receives events.
 * - Disabled: turned off by a person, or by the receiver answering 410 Gone.
 * - Failed: ten deliveries in a row exhausted their retries.
 */
enum WebhookStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
    case Failed = 'failed';
}
