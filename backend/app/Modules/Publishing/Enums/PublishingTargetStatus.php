<?php

namespace App\Modules\Publishing\Enums;

/**
 * Delivery state of one post on one social account.
 *
 * - Pending: not attempted yet (draft or scheduled post).
 * - Publishing: claimed; the provider call is in flight.
 * - Processing: the provider accepted the post asynchronously and must confirm it.
 * - Published / Failed: definite outcomes. Failed targets can be retried.
 * - ReconciliationRequired: the outcome is unknown; never retried automatically.
 */
enum PublishingTargetStatus: string
{
    case Pending = 'pending';
    case Publishing = 'publishing';
    case Processing = 'processing';
    case Published = 'published';
    case Failed = 'failed';
    case ReconciliationRequired = 'reconciliation_required';

    /** The target has started delivery or finished it, so the post content is locked. */
    public function locksContent(): bool
    {
        return $this !== self::Pending && $this !== self::Failed;
    }
}
