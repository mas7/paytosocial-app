<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Hands workspace ownership to another member and makes the former owner an
 * admin. The recipient needs an active subscription or free trial, so a
 * transfer can never move workspaces onto an account that does not pay.
 */
class TransferWorkspaceOwnership
{
    public function __construct(private SubscriptionAccess $subscriptionAccess) {}

    public function execute(User $actor, Workspace $workspace, WorkspaceMember $target): void
    {
        DB::transaction(function () use ($actor, $workspace, $target): void {
            // ponytail: serialize team mutations per workspace; use finer locks if team-write throughput requires it.
            $workspace = Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $members = $workspace->members()->where(function ($query) use ($actor, $target): void {
                $query->where('user_id', $actor->id)->orWhere('id', $target->id);
            })->orderBy('id')->lockForUpdate()->get();
            $current = $members->firstWhere('user_id', $actor->id);
            $recipient = $members->firstWhere('id', $target->id);
            abort_unless($recipient !== null, 404);
            Gate::forUser($actor)->authorize('permission', [$workspace, WorkspacePermission::TransferOwnership]);

            if ($current?->is($recipient)) {
                throw ValidationException::withMessages(['member' => ['Choose another member to receive ownership.']]);
            }

            if (! $this->subscriptionAccess->hasAccess($recipient->user)) {
                throw ValidationException::withMessages(['member' => ['The new owner needs an active subscription or free trial.']]);
            }

            $current?->update(['role' => WorkspaceRole::Admin]);
            $recipient->update(['role' => WorkspaceRole::Owner]);
        });
    }
}
