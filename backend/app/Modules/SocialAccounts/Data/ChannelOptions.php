<?php

namespace App\Modules\SocialAccounts\Data;

/**
 * The choices a channel offers for one per-post option, such as a Pinterest
 * account's boards. TikTok creator info also carries the creator and the
 * interactions they have turned off. It never carries a token.
 */
final readonly class ChannelOptions
{
    /**
     * @param  list<array{value: string, label: string}>  $options
     * @param  array{nickname: string|null, username: string|null, avatar_url: string|null, max_video_post_duration_sec: int|null}|null  $creator
     * @param  array{comment_disabled: bool, duet_disabled: bool, stitch_disabled: bool}|null  $interactions
     */
    public function __construct(
        public string $name,
        public bool $available,
        public ?string $reason,
        public array $options,
        public ?array $creator = null,
        public ?array $interactions = null,
    ) {}

    /**
     * A list of choices, available when there is at least one.
     *
     * @param  list<array{value: string, label: string}>  $options
     */
    public static function listing(string $name, array $options, string $reasonWhenEmpty): self
    {
        return new self($name, $options !== [], $options === [] ? $reasonWhenEmpty : null, $options);
    }

    public function offers(string $value): bool
    {
        return in_array($value, array_column($this->options, 'value'), true);
    }

    /** @return array{name: string, available: bool, reason: string|null, options: list<array{value: string, label: string}>, creator?: array<string, mixed>, interactions?: array<string, bool>} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'available' => $this->available,
            'reason' => $this->reason,
            'options' => $this->options,
            ...($this->creator === null ? [] : ['creator' => $this->creator]),
            ...($this->interactions === null ? [] : ['interactions' => $this->interactions]),
        ];
    }

    /** @param array{name: string, available: bool, reason: string|null, options: list<array{value: string, label: string}>, creator?: array{nickname: string|null, username: string|null, avatar_url: string|null, max_video_post_duration_sec: int|null}, interactions?: array{comment_disabled: bool, duet_disabled: bool, stitch_disabled: bool}} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['available'], $data['reason'], $data['options'], $data['creator'] ?? null, $data['interactions'] ?? null);
    }
}
