<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Actions\CreateWorkspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

it('creates a workspace and its sole owner from authenticated input', function () {
    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/api/v1/workspaces', [
        'name' => 'Launch team', 'owner_id' => 'untrusted', 'role' => 'viewer',
    ])->assertCreated()->assertJsonPath('data.name', 'Launch team');
    $this->assertDatabaseHas('workspace_members', ['workspace_id' => $response->json('data.id'), 'user_id' => $user->id, 'role' => 'owner']);
    $this->assertDatabaseCount('workspace_members', 1);
});

it('rolls back workspace creation if owner membership cannot be inserted', function () {
    $user = User::factory()->make();
    expect(fn () => app(CreateWorkspace::class)->execute($user, 'Will roll back'))->toThrow(QueryException::class);
    $this->assertDatabaseCount('workspaces', 0);
});

it('creates the default workspace during registration', function () {
    Notification::fake();
    $this->postJson('/register', ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertCreated();
    $user = User::where('email', 'ada@example.com')->firstOrFail();
    $this->assertDatabaseHas('workspace_members', ['user_id' => $user->id, 'role' => 'owner']);
    $this->assertDatabaseCount('workspaces', 1);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rolls back registration user and workspace if default ownership provisioning fails', function () {
    Notification::fake();
    DB::statement("CREATE FUNCTION task7_reject_member() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'membership unavailable'; END $$");
    DB::statement('CREATE TRIGGER task7_reject_member BEFORE INSERT ON workspace_members FOR EACH ROW EXECUTE FUNCTION task7_reject_member()');
    $this->postJson('/register', ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertServerError();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('workspaces', 0);
    $this->assertDatabaseCount('workspace_members', 0);
    Notification::assertNothingSent();
});

it('enforces owner uniqueness and valid membership roles in PostgreSQL', function (string $role, bool $sameUser) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $user = $sameUser ? $owner->user : User::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('workspace_members')->insert([
        'id' => (string) Str::uuid(), 'workspace_id' => $owner->workspace_id,
        'user_id' => $user->id, 'role' => $role,
    ])))->toThrow(QueryException::class);
    $this->assertDatabaseCount('workspace_members', 1);
})->with([['owner', false], ['member', true], ['super_admin', false]]);

it('transfers ownership and makes the former owner admin atomically', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id]);
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/members/{$target->id}/transfer-ownership")
        ->assertNoContent();
    $this->assertDatabaseHas('workspace_members', ['id' => $owner->id, 'role' => 'admin']);
    $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => 'owner']);
    expect(WorkspaceMember::where('workspace_id', $owner->workspace_id)->where('role', 'owner')->count())->toBe(1);
});

it('restores the former owner if promotion fails after demotion', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id]);
    DB::statement("CREATE FUNCTION task7_reject_promotion() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF NEW.role = 'owner' THEN RAISE EXCEPTION 'promotion unavailable'; END IF; RETURN NEW; END $$");
    DB::statement('CREATE TRIGGER task7_reject_promotion BEFORE UPDATE ON workspace_members FOR EACH ROW EXECUTE FUNCTION task7_reject_promotion()');
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/members/{$target->id}/transfer-ownership")
        ->assertServerError();
    $this->assertDatabaseHas('workspace_members', ['id' => $owner->id, 'role' => 'owner']);
    $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => 'member']);
});

it('returns 403 when a non-owner transfers ownership', function (string $role) {
    $actor = WorkspaceMember::factory()->create(['role' => $role]);
    $target = WorkspaceMember::factory()->create(['workspace_id' => $actor->workspace_id]);
    $this->actingAs($actor->user)->postJson("/api/v1/workspaces/{$actor->workspace_id}/members/{$target->id}/transfer-ownership")
        ->assertForbidden();
    $this->assertDatabaseHas('workspace_members', ['id' => $target->id, 'role' => 'member']);
})->with(['admin', 'member', 'viewer']);
