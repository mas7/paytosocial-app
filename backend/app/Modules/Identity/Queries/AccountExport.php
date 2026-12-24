<?php

namespace App\Modules\Identity\Queries;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Assistant\Models\AssistantMessage;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPreference;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Builder;

/**
 * Everything the account holds, for the "Export my data" download.
 *
 * Owners get each owned workspace in full: posts with their per-account
 * outcomes, templates, team, invitations, logins and channels, webhooks
 * and API keys. In workspaces someone else owns, only the posts this user wrote
 * are included. Tokens, signing secrets, key hashes and passwords are never
 * part of the export.
 */
class AccountExport
{
    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $preferences = UserPreference::query()->find($user->id);

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => $user->hasVerifiedEmail(),
                'trial_ends_at' => $user->trial_ends_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'preferences' => $preferences === null ? null : [
                'timezone' => $preferences->timezone,
                'date_format' => $preferences->date_format,
                'email_notifications' => (bool) $preferences->email_notifications,
                'post_reminders' => (bool) $preferences->post_reminders,
                'weekly_reports' => (bool) $preferences->weekly_reports,
            ],
            'workspaces' => WorkspaceMember::query()
                ->where('user_id', $user->id)
                ->with('workspace')
                ->orderBy('id')
                ->get()
                ->map(fn (WorkspaceMember $membership): array => $membership->role === WorkspaceRole::Owner
                    ? $this->ownedWorkspace($membership)
                    : $this->sharedWorkspace($membership, $user))
                ->all(),
            'assistant_conversations' => AssistantConversation::query()
                ->where('user_id', $user->id)
                ->with('messages')
                ->orderBy('created_at')
                ->get()
                ->map(fn (AssistantConversation $conversation): array => [
                    'title' => $conversation->title,
                    'messages' => $conversation->messages->map(fn (AssistantMessage $message): array => [
                        'role' => $message->role,
                        'content' => $message->content,
                        'created_at' => $message->created_at?->toIso8601String(),
                    ])->all(),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function ownedWorkspace(WorkspaceMember $membership): array
    {
        $workspaceId = $membership->workspace_id;

        return [
            ...$this->workspaceSummary($membership),
            'posts' => $this->posts(Post::query()->where('workspace_id', $workspaceId)),
            'templates' => PostTemplate::query()->where('workspace_id', $workspaceId)->orderBy('created_at')->get()
                ->map(fn (PostTemplate $template): array => [
                    'name' => $template->name,
                    'description' => $template->description,
                    'content' => $template->content,
                    'category' => $template->category,
                    'platforms' => $template->platforms,
                    'tags' => $template->tags,
                ])->all(),
            'members' => WorkspaceMember::query()->where('workspace_id', $workspaceId)->with('user')->orderBy('id')->get()
                ->map(fn (WorkspaceMember $member): array => [
                    'name' => $member->user?->name,
                    'email' => $member->user?->email,
                    'role' => $member->role->value,
                ])->all(),
            'invitations' => WorkspaceInvitation::query()->where('workspace_id', $workspaceId)->orderBy('id')->get()
                ->map(fn (WorkspaceInvitation $invitation): array => [
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                    'status' => $invitation->status,
                ])->all(),
            'connections' => SocialConnection::query()->where('workspace_id', $workspaceId)->orderBy('created_at')->get()
                ->map(fn (SocialConnection $connection): array => [
                    'provider' => $connection->provider->value,
                    'name' => $connection->name,
                    'scopes' => $connection->scopes,
                    'status' => $connection->status->value,
                    'connected_at' => $connection->created_at?->toIso8601String(),
                ])->all(),
            'channels' => Channel::withTrashed()->where('workspace_id', $workspaceId)->orderBy('created_at')->get()
                ->map(fn (Channel $channel): array => [
                    'platform' => $channel->platform->value,
                    'kind' => $channel->kind->value,
                    'name' => $channel->name,
                    'handle' => $channel->handle,
                    'status' => $channel->status->value,
                    'added_at' => $channel->created_at?->toIso8601String(),
                    'removed_at' => $channel->deleted_at?->toIso8601String(),
                ])->all(),
            'webhooks' => Webhook::query()->where('workspace_id', $workspaceId)->orderBy('created_at')->get()
                ->map(fn (Webhook $webhook): array => [
                    'url' => $webhook->url,
                    'events' => $webhook->events,
                    'status' => $webhook->status->value,
                ])->all(),
            'api_keys' => WorkspaceApiKey::query()->where('workspace_id', $workspaceId)->orderBy('created_at')->get()
                ->map(fn (WorkspaceApiKey $key): array => [
                    'name' => $key->name,
                    'key_prefix' => $key->key_prefix,
                    'scopes' => $key->scopes,
                    'status' => $key->status,
                    'created_at' => $key->created_at?->toIso8601String(),
                    'last_used_at' => $key->last_used_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function sharedWorkspace(WorkspaceMember $membership, User $user): array
    {
        return [
            ...$this->workspaceSummary($membership),
            'posts' => $this->posts(Post::query()->where('workspace_id', $membership->workspace_id)->where('user_id', $user->id)),
        ];
    }

    /** @return array{id: string, name: string|null, role: string} */
    private function workspaceSummary(WorkspaceMember $membership): array
    {
        return [
            'id' => $membership->workspace_id,
            'name' => $membership->workspace?->name,
            'role' => $membership->role->value,
        ];
    }

    /**
     * @param  Builder<Post>  $query
     * @return list<array<string, mixed>>
     */
    private function posts(Builder $query): array
    {
        return $query->with('targets')->orderBy('created_at')->get()
            ->map(fn (Post $post): array => [
                'content' => $post->content,
                'media_urls' => $post->media_urls ?? [],
                'status' => $post->status->value,
                'scheduled_for' => $post->scheduled_for?->toIso8601String(),
                'published_at' => $post->published_at?->toIso8601String(),
                'created_at' => $post->created_at?->toIso8601String(),
                'targets' => $post->targets->map(fn (PublishingTarget $target): array => [
                    'platform' => $target->platform->value,
                    'status' => $target->status->value,
                    'external_url' => $target->external_url,
                    'published_at' => $target->published_at?->toIso8601String(),
                ])->all(),
            ])->values()->all();
    }
}
