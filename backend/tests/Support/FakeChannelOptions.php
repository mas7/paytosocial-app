<?php

namespace Tests\Support;

use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Data\ChannelOptions;
use App\Modules\SocialAccounts\Data\PublishingChannel;

/**
 * Lists fixed options for every platform with per-post options and records
 * each call: Pinterest board-1 with section-1, every TikTok privacy level
 * with no interaction turned off, and the static YouTube and Instagram
 * lists. Pass lists by option name to change them.
 */
final class FakeChannelOptions implements ListsChannelOptions
{
    /** @var list<array{channel: PublishingChannel, name: string, params: array<string, mixed>}> */
    public array $calls = [];

    /** @param array<string, ChannelOptions> $lists */
    public function __construct(private array $lists = []) {}

    /** @param array<string, ChannelOptions> $lists */
    public static function install(array $lists = []): self
    {
        $fake = new self($lists);

        foreach (['pinterest', 'tiktok', 'youtube', 'instagram'] as $platform) {
            app()->instance("social.options.{$platform}", $fake);
        }

        return $fake;
    }

    /** @param list<string> $levels */
    public static function creatorInfo(array $levels = ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'], bool $commentDisabled = false): ChannelOptions
    {
        return new ChannelOptions(
            'creator_info',
            true,
            null,
            array_map(fn (string $level): array => ['value' => $level, 'label' => $level], $levels),
            ['nickname' => 'Creator', 'username' => 'creator', 'avatar_url' => null, 'max_video_post_duration_sec' => 600],
            ['comment_disabled' => $commentDisabled, 'duet_disabled' => false, 'stitch_disabled' => false],
        );
    }

    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions
    {
        $this->calls[] = ['channel' => $channel, 'name' => $name, 'params' => $params];

        return $this->lists[$name] ?? match ($name) {
            'boards' => new ChannelOptions($name, true, null, [['value' => 'board-1', 'label' => 'Recipes']]),
            'sections' => new ChannelOptions($name, true, null, [['value' => 'section-1', 'label' => 'Sourdough']]),
            'creator_info' => self::creatorInfo(),
            'privacy' => new ChannelOptions($name, true, null, [['value' => 'public', 'label' => 'Public'], ['value' => 'unlisted', 'label' => 'Unlisted'], ['value' => 'private', 'label' => 'Private']]),
            'post_types' => new ChannelOptions($name, true, null, [['value' => 'post', 'label' => 'Post'], ['value' => 'reel', 'label' => 'Reel'], ['value' => 'story', 'label' => 'Story']]),
            default => new ChannelOptions($name, false, 'Unknown option', []),
        };
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_column($this->calls, 'name');
    }
}
