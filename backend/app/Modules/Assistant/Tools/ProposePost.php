<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Assistant\Contracts\AssistantTool;
use App\Modules\Assistant\Data\AssistantContext;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Publishing\Data\TargetSettingsRules;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drafts a post for the user to confirm; it never creates one. This tool is
 * the authorization boundary for the model, so it checks the user's
 * create-post permission and that every channel belongs to the request's
 * workspace, can publish, and needs no platform settings the assistant
 * cannot collect (those posts belong in the composer).
 */
final class ProposePost implements AssistantTool
{
    public function __construct(private SocialPlatformRegistry $platforms) {}

    public function name(): string
    {
        return 'propose_post';
    }

    public function description(): string
    {
        return 'Draft a post for the user to review. It is NOT created until the user confirms it in the panel. Omit scheduled_for to save it as a draft.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'content' => ['type' => 'string', 'description' => 'The full post text.'],
                'channel_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'IDs of channels from the system instruction.'],
                'scheduled_for' => ['type' => 'string', 'description' => 'ISO 8601 date-time with offset, at least five minutes from now.'],
            ],
            'required' => ['content', 'channel_ids'],
        ];
    }

    public function run(AssistantContext $context, array $arguments): array
    {
        if (! Gate::forUser($context->actor)->allows('permission', [$context->workspace, WorkspacePermission::CreatePost])) {
            return ['error' => "You don't have permission to create posts in this workspace."];
        }

        $content = trim((string) ($arguments['content'] ?? ''));

        if ($content === '' || mb_strlen($content) > 10000) {
            return ['error' => 'Write the post content first (up to 10,000 characters).'];
        }

        $channelIds = array_values(array_unique(array_filter((array) ($arguments['channel_ids'] ?? []), fn (mixed $id): bool => is_string($id) && Str::isUuid($id))));
        $channels = Channel::query()
            ->where('workspace_id', $context->workspace->id)
            ->onEnabledPlatforms()
            ->whereIn('id', $channelIds)
            ->with('official.socialConnection')
            ->get();

        if ($channelIds === [] || $channels->count() !== count((array) ($arguments['channel_ids'] ?? []))) {
            return ['error' => 'One or more channels are not connected to this workspace.'];
        }

        foreach ($channels as $channel) {
            $problem = $this->channelProblem($channel);

            if ($problem !== null) {
                return ['error' => $problem];
            }
        }

        $scheduledFor = $this->scheduledFor($arguments['scheduled_for'] ?? null);

        if (is_string($scheduledFor)) {
            return ['error' => $scheduledFor];
        }

        $proposal = AssistantPostProposal::query()->create([
            'conversation_id' => $context->conversation->id,
            'workspace_id' => $context->workspace->id,
            'user_id' => $context->actor->id,
            'content' => $content,
            'channel_ids' => $channelIds,
            'scheduled_for' => $scheduledFor,
            'expires_at' => now()->addHours(AssistantPostProposal::LIFETIME_HOURS),
        ]);
        $context->proposalIds[] = $proposal->id;

        return [
            'proposal_id' => $proposal->id,
            'needs_confirmation' => true,
            'note' => 'Not created yet. Ask the user to review the draft and press Confirm in the panel.',
        ];
    }

    private function channelProblem(Channel $channel): ?string
    {
        $name = ucfirst($channel->platform->value)." {$channel->name}";

        return match (true) {
            $channel->status !== ChannelStatus::Active || $channel->socialConnection()?->isActive() !== true => "{$name} must be reconnected before posting.",
            ! $this->platforms->get($channel->platform)->supportsPublishing => "{$name} does not support publishing yet.",
            Validator::make([], TargetSettingsRules::for($channel->platform))->fails() => "{$name} posts need extra settings, so create them in the composer.",
            default => null,
        };
    }

    /** The parsed time, null for a draft, or an error message. */
    private function scheduledFor(mixed $value): CarbonImmutable|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $time = CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            return 'Give the time as an ISO 8601 date-time.';
        }

        return $time->lt(now()->addMinutes(5)) ? 'Schedule posts at least five minutes in the future.' : $time;
    }
}
