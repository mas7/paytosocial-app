<?php

use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;

test('fixed workspace roles grant the approved permissions', function (string $role, string $permission, bool $allowed) {
    expect(WorkspaceRole::from($role)->can(WorkspacePermission::from($permission)))->toBe($allowed);
})->with('workspace permissions');
