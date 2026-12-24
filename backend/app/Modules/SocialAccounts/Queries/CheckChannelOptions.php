<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Enums\ChannelOptionName;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;

/**
 * Checks a post target's settings against the choices its channel offers
 * right now, through the same lists (and cache) as the composer: the
 * Pinterest board and section, the TikTok privacy level and the interactions
 * the creator has turned off, the YouTube privacy and the Instagram post
 * type. Returns error messages keyed by setting; a channel that cannot be
 * checked fails as ListChannelOptions does (ACCOUNT_DISCONNECTED, provider errors).
 */
class CheckChannelOptions
{
    private const INTERACTIONS = ['comment' => 'comments', 'duet' => 'duets', 'stitch' => 'stitches'];

    public function __construct(private ListChannelOptions $options) {}

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>>
     */
    public function execute(Workspace $workspace, string $channelId, array $settings): array
    {
        $platform = Channel::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($channelId)
            ->firstOrFail()
            ->platform;

        return match ($platform) {
            SocialPlatform::Pinterest => $this->pinterestErrors($workspace, $channelId, $settings),
            SocialPlatform::TikTok => $this->tikTokErrors($workspace, $channelId, $settings),
            SocialPlatform::YouTube => $this->listedValueErrors($workspace, $channelId, ChannelOptionName::Privacy, 'privacy', $settings),
            SocialPlatform::Instagram => $this->listedValueErrors($workspace, $channelId, ChannelOptionName::PostTypes, 'post_type', $settings),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>>
     */
    private function pinterestErrors(Workspace $workspace, string $channelId, array $settings): array
    {
        $boardId = $settings['board_id'] ?? null;

        if (! is_string($boardId) || ! $this->options->offers($workspace, $channelId, ChannelOptionName::Boards->value, [], $boardId)) {
            return ['board_id' => ["Choose one of this Pinterest account's boards."]];
        }

        $sectionId = $settings['board_section_id'] ?? null;

        if (is_string($sectionId) && ! $this->options->offers($workspace, $channelId, ChannelOptionName::Sections->value, ['board_id' => $boardId], $sectionId)) {
            return ['board_section_id' => ['Choose a section of the chosen board.']];
        }

        return [];
    }

    /**
     * One fresh creator_info answers both the privacy level and the interactions.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>>
     */
    private function tikTokErrors(Workspace $workspace, string $channelId, array $settings): array
    {
        $creator = $this->options->execute($workspace, $channelId, ChannelOptionName::CreatorInfo->value);

        if (! $creator->available) {
            return ['privacy_level' => [$creator->reason ?? 'TikTok is not accepting posts from this account right now.']];
        }

        $errors = [];

        if (! $creator->offers((string) ($settings['privacy_level'] ?? ''))) {
            $errors['privacy_level'] = ['This TikTok account cannot post with that privacy level. Choose one of its current options.'];
        }

        foreach (self::INTERACTIONS as $interaction => $label) {
            $key = "disable_{$interaction}";

            if (array_key_exists($key, $settings) && ! filter_var($settings[$key], FILTER_VALIDATE_BOOLEAN) && ($creator->interactions["{$interaction}_disabled"] ?? false)) {
                $errors[$key] = ["This creator has turned off {$label} on TikTok, so they stay off."];
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>>
     */
    private function listedValueErrors(Workspace $workspace, string $channelId, ChannelOptionName $option, string $key, array $settings): array
    {
        $value = $settings[$key] ?? null;

        if ($value === null || $this->options->offers($workspace, $channelId, $option->value, [], (string) $value)) {
            return [];
        }

        return [$key => ['Choose one of the listed options.']];
    }
}
