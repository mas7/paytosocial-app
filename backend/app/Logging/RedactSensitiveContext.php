<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/** Log channel tap: every record's message, context, and extra data pass through the redactor. */
final class RedactSensitiveContext
{
    public function __construct(private SensitiveDataRedactor $redactor) {}

    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
            message: $this->redactor->redactString($record->message),
            context: $this->redactor->redactArray($record->context),
            extra: $this->redactor->redactArray($record->extra),
        ));
    }
}
