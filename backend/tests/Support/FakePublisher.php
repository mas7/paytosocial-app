<?php

namespace Tests\Support;

use App\Modules\Publishing\Contracts\ConfirmsPublication;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use Closure;
use Throwable;

/** Records publish calls and answers with a fixed result, a thrown failure, or a callback. */
final class FakePublisher implements ConfirmsPublication, SocialPublisher
{
    /** @var list<array{channel: PublishingChannel, payload: PublishPayload, key: string}> */
    public array $calls = [];

    /** @var list<string> */
    public array $confirmations = [];

    public function __construct(
        private PublishResult|Throwable|Closure $outcome,
        private PublishResult|Throwable|null $confirmation = null,
    ) {}

    public static function publishing(string $id = 'remote-1'): self
    {
        return new self(new PublishResult($id, "https://social.test/{$id}"));
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $this->calls[] = ['channel' => $channel, 'payload' => $payload, 'key' => $idempotencyKey];

        $outcome = $this->outcome instanceof Closure ? ($this->outcome)($channel, $payload) : $this->outcome;

        if ($outcome instanceof Throwable) {
            throw $outcome;
        }

        return $outcome;
    }

    public function confirm(PublishingChannel $channel, string $providerReference): PublishResult
    {
        $this->confirmations[] = $providerReference;

        if ($this->confirmation instanceof Throwable) {
            throw $this->confirmation;
        }

        return $this->confirmation ?? PublishResult::processing($providerReference);
    }
}
