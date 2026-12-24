<?php

use App\Modules\Identity\Actions\DeleteAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\AcceptInvitation;
use App\Modules\Workspaces\Actions\TransferWorkspaceOwnership;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

it('accepts while the inviter is concurrently deleted without deadlock or stale provenance', function () {
    $inviter = WorkspaceMember::factory()->create(['role' => 'admin']);
    $invitee = User::factory()->create();
    $invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $inviter->workspace_id, 'invited_by' => $inviter->user_id,
        'email' => $invitee->email, 'token_hash' => hash('sha256', 'race-token'),
    ]);
    DB::disconnect();
    $workers = [];
    $sockets = [];
    $results = [];
    try {
        foreach (['delete' => $inviter->user_id, 'accept' => $invitee->id] as $mode => $userId) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();
            if ($pid === 0) {
                fclose($pair[0]);
                foreach ($sockets as $socket) {
                    fclose($socket);
                }
                try {
                    DB::statement("SET application_name = 'task7_{$mode}'");
                    DB::statement("SET deadlock_timeout = '100ms'");
                    DB::statement("SET lock_timeout = '5s'");
                    DB::listen(function (QueryExecuted $query) use ($mode, $pair): void {
                        $table = $mode === 'delete' ? 'users' : 'workspace_invitations';
                        if (str_contains($query->sql, 'from "'.$table.'"') && str_contains($query->sql, 'for update')) {
                            fwrite($pair[1], "locked\n");
                            fgets($pair[1]);
                        }
                    });
                    $user = User::findOrFail($userId);
                    if ($mode === 'delete') {
                        app(DeleteAccount::class)->execute($user);
                    } else {
                        app(AcceptInvitation::class)->execute($user, 'race-token');
                    }
                    fwrite($pair[1], json_encode(['result' => 'ok'])."\n");
                } catch (Throwable $exception) {
                    fwrite($pair[1], json_encode(['result' => 'error', 'code' => $exception instanceof QueryException ? $exception->errorInfo[0] : $exception->getMessage()])."\n");
                }
                DB::disconnect();
                fclose($pair[1]);
                exit(0);
            }
            expect($pid)->toBeGreaterThan(0);
            fclose($pair[1]);
            stream_set_timeout($pair[0], 10);
            $workers[$mode] = $pid;
            $sockets[$mode] = $pair[0];
            if ($mode === 'delete') {
                expect(trim(fgets($pair[0])))->toBe('locked');
            }
        }

        stream_set_blocking($sockets['accept'], false);
        $deadline = microtime(true) + 5;
        do {
            $acceptHasInvitation = fgets($sockets['accept']) !== false;
            $acceptWaitsForUser = DB::selectOne("SELECT count(*) AS waiting FROM pg_stat_activity WHERE application_name = 'task7_accept' AND wait_event_type = 'Lock'")->waiting > 0;
            if ($acceptHasInvitation || $acceptWaitsForUser) {
                break;
            }
            usleep(1000);
        } while (microtime(true) < $deadline);
        expect($acceptHasInvitation || $acceptWaitsForUser)->toBeTrue();
        fwrite($sockets['delete'], "continue\n");
        fwrite($sockets['accept'], "continue\n");
        stream_set_blocking($sockets['accept'], true);

        foreach ($sockets as $mode => $socket) {
            do {
                $line = fgets($socket);
            } while ($line !== false && trim($line) === 'locked');
            $results[$mode] = json_decode($line ?: '{}', true);
        }
    } finally {
        foreach ($sockets as $socket) {
            fclose($socket);
        }
        foreach ($workers as $pid) {
            pcntl_waitpid($pid, $status);
        }
    }

    expect($results)->toBe(['delete' => ['result' => 'ok'], 'accept' => ['result' => 'ok']]);
    $this->assertDatabaseMissing('users', ['id' => $inviter->user_id]);
    $this->assertDatabaseHas('workspace_invitations', ['id' => $invitation->id, 'status' => 'accepted', 'invited_by' => null]);
    $this->assertDatabaseHas('workspace_members', ['workspace_id' => $inviter->workspace_id, 'user_id' => $invitee->id, 'invited_by' => null]);
});

it('holds both affected memberships against a competing PostgreSQL writer during transfer', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id]);
    config(['database.connections.lock_probe' => config('database.connections.pgsql')]);
    $checked = [];
    DB::listen(function (QueryExecuted $query) use ($owner, $target, &$checked): void {
        if ($query->connectionName !== 'pgsql' || ! str_starts_with($query->sql, 'update "workspace_members"') || $checked !== []) {
            return;
        }
        foreach ([$owner->id, $target->id] as $id) {
            try {
                DB::connection('lock_probe')->select('SELECT id FROM workspace_members WHERE id = ? FOR UPDATE NOWAIT', [$id]);
                $checked[$id] = 'unlocked';
            } catch (QueryException $exception) {
                $checked[$id] = $exception->errorInfo[0];
            }
        }
    });

    try {
        app(TransferWorkspaceOwnership::class)->execute($owner->user, $owner->workspace, $target);
        expect($checked)->toBe([$owner->id => '55P03', $target->id => '55P03']);
        $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => 'owner']);
    } finally {
        DB::purge('lock_probe');
    }
});

it('holds the invitation against a competing PostgreSQL accepter until membership is committed', function () {
    $user = User::factory()->create();
    $invitation = WorkspaceInvitation::factory()->create(['email' => $user->email, 'token_hash' => hash('sha256', 'bearer-token')]);
    config(['database.connections.lock_probe' => config('database.connections.pgsql')]);
    $lockState = null;
    DB::listen(function (QueryExecuted $query) use ($invitation, &$lockState): void {
        if ($query->connectionName !== 'pgsql' || ! str_starts_with($query->sql, 'insert into "workspace_members"')) {
            return;
        }
        try {
            DB::connection('lock_probe')->select('SELECT id FROM workspace_invitations WHERE id = ? FOR UPDATE NOWAIT', [$invitation->id]);
            $lockState = 'unlocked';
        } catch (QueryException $exception) {
            $lockState = $exception->errorInfo[0];
        }
    });

    try {
        app(AcceptInvitation::class)->execute($user, 'bearer-token');
        expect($lockState)->toBe('55P03');
        expect($invitation->fresh()->accepted_at)->not->toBeNull();
    } finally {
        DB::purge('lock_probe');
    }
});
