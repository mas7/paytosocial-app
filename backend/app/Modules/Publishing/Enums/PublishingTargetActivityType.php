<?php

namespace App\Modules\Publishing\Enums;

enum PublishingTargetActivityType: string
{
    case Claimed = 'claimed';
    case Processing = 'processing';
    case Published = 'published';
    case Failed = 'failed';
    case ReconciliationRequired = 'reconciliation_required';
    case Resolved = 'resolved';
}
