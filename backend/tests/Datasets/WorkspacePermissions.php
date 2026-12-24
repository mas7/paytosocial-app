<?php

dataset('workspace permissions', (function (): array {
    $matrix = [
        'create_post' => [true, true, true, false],
        'edit_post' => [true, true, true, false],
        'delete_post' => [true, true, true, false],
        'connect_account' => [true, true, true, false],
        'invite_member' => [true, true, false, false],
        'remove_member' => [true, true, false, false],
        'change_role' => [true, true, false, false],
        'manage_billing' => [true, false, false, false],
        'delete_workspace' => [true, false, false, false],
        'edit_settings' => [true, true, false, false],
        'transfer_ownership' => [true, false, false, false],
    ];
    $cases = [];
    foreach ($matrix as $permission => $grants) {
        foreach (['owner', 'admin', 'member', 'viewer'] as $index => $role) {
            $cases["$role / $permission"] = [$role, $permission, $grants[$index]];
        }
    }

    return $cases;
})());
