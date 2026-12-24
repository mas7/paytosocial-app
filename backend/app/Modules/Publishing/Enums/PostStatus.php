<?php

namespace App\Modules\Publishing\Enums;

enum PostStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case PartiallyPublished = 'partially_published';
    case Failed = 'failed';

    public function isImmutable(): bool
    {
        return in_array($this, [self::Publishing, self::Published, self::PartiallyPublished], true);
    }

    public function canBeRetried(): bool
    {
        return $this === self::Failed;
    }
}
