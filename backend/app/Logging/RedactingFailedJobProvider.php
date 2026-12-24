<?php

namespace App\Logging;

use DateTimeInterface;
use Illuminate\Queue\Failed\CountableFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Queue\Failed\PrunableFailedJobProvider;

/** Wraps the failed-job store so exception text is redacted before it is saved. */
final class RedactingFailedJobProvider implements CountableFailedJobProvider, FailedJobProviderInterface, PrunableFailedJobProvider
{
    public function __construct(
        private FailedJobProviderInterface $provider,
        private SensitiveDataRedactor $redactor,
    ) {}

    public function log($connection, $queue, $payload, $exception)
    {
        return $this->provider->log($connection, $queue, $payload, new RedactedException($this->redactor->redactThrowable($exception)));
    }

    public function ids($queue = null)
    {
        return $this->provider->ids($queue);
    }

    public function all()
    {
        return $this->provider->all();
    }

    public function find($id)
    {
        return $this->provider->find($id);
    }

    public function forget($id)
    {
        return $this->provider->forget($id);
    }

    public function flush($hours = null)
    {
        $this->provider->flush($hours);
    }

    public function count($connection = null, $queue = null)
    {
        return $this->provider instanceof CountableFailedJobProvider ? $this->provider->count($connection, $queue) : count($this->provider->all());
    }

    public function prune(DateTimeInterface $before)
    {
        return $this->provider instanceof PrunableFailedJobProvider ? $this->provider->prune($before) : 0;
    }
}
