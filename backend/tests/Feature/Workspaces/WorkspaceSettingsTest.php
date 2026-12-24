<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('creates distinct valid slugs for repeated workspace names and returns object settings', function () {
    $this->actingAs(User::factory()->create());
    $first = $this->postJson('/api/v1/workspaces', ['name' => 'Launch Team'])->assertCreated();
    $second = $this->postJson('/api/v1/workspaces', ['name' => 'Launch Team'])->assertCreated();
    expect($first->json('data.slug'))->toBeString()->toMatch('/^[a-z0-9-]{1,50}$/');
    expect($second->json('data.slug'))->not->toBe($first->json('data.slug'));
    expect(json_decode($first->getContent())->data->settings)->toBeInstanceOf(stdClass::class);
});

it('lets an admin rename the workspace and change its slug while preserving settings', function () {
    $admin = WorkspaceMember::factory()->create(['role' => 'admin']);
    $admin->workspace->update(['settings' => ['color' => '#123456']]);
    $this->actingAs($admin->user)->patchJson("/api/v1/workspaces/{$admin->workspace_id}", [
        'name' => 'Renamed team', 'slug' => 'renamed-team', 'settings' => ['color' => 'untrusted'],
    ])->assertOk()->assertJsonPath('data.slug', 'renamed-team')
        ->assertJsonPath('data.settings.color', '#123456');
    $this->assertDatabaseHas('workspaces', ['id' => $admin->workspace_id, 'name' => 'Renamed team', 'slug' => 'renamed-team']);
});

it('returns 403 and preserves settings when a member renames the workspace', function () {
    $member = WorkspaceMember::factory()->create();
    $oldName = $member->workspace->name;
    $this->actingAs($member->user)->patchJson("/api/v1/workspaces/{$member->workspace_id}", ['name' => 'No', 'slug' => 'no'])
        ->assertForbidden();
    $this->assertDatabaseHas('workspaces', ['id' => $member->workspace_id, 'name' => $oldName]);
});

it('returns 422 for invalid workspace settings input', function (array $input, string $field) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($owner->user)->patchJson("/api/v1/workspaces/{$owner->workspace_id}", $input)
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['errors' => [$field]]]]);
    $this->assertDatabaseHas('workspaces', ['id' => $owner->workspace_id, 'name' => $owner->workspace->name]);
})->with([
    [['name' => '', 'slug' => 'valid'], 'name'],
    [['name' => 'Valid', 'slug' => 'Invalid Slug!'], 'slug'],
    [['name' => 'Valid', 'slug' => str_repeat('a', 51)], 'slug'],
]);

it('returns 422 for a duplicate slug and leaves the original workspace intact', function () {
    Workspace::factory()->create(['slug' => 'taken']);
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($owner->user)->patchJson("/api/v1/workspaces/{$owner->workspace_id}", ['name' => 'No', 'slug' => 'taken'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['errors' => ['slug']]]]);
    $this->assertDatabaseHas('workspaces', ['id' => $owner->workspace_id, 'name' => $owner->workspace->name]);
});

it('deletes only the owned workspace and cascades its memberships and invitations', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $invitation = WorkspaceInvitation::factory()->create(['workspace_id' => $owner->workspace_id]);
    $other = WorkspaceMember::factory()->create(['user_id' => $owner->user_id, 'role' => 'owner']);
    $this->actingAs($owner->user)->deleteJson("/api/v1/workspaces/{$owner->workspace_id}")->assertNoContent();
    $this->assertDatabaseMissing('workspaces', ['id' => $owner->workspace_id]);
    $this->assertModelMissing($owner);
    $this->assertModelMissing($invitation);
    $this->assertModelExists($other);
    $this->assertModelExists($other->workspace);
});

it('returns 403 when an admin deletes a workspace', function () {
    $admin = WorkspaceMember::factory()->create(['role' => 'admin']);
    $this->actingAs($admin->user)->deleteJson("/api/v1/workspaces/{$admin->workspace_id}")->assertForbidden();
    $this->assertModelExists($admin->workspace);
});

it('enforces unique workspace slugs and defaults settings to a JSON object in PostgreSQL', function () {
    $workspace = Workspace::factory()->create(['slug' => 'unique-slug']);
    expect(json_decode(DB::table('workspaces')->where('id', $workspace->id)->value('settings')))->toBeInstanceOf(stdClass::class);
    expect(fn () => DB::transaction(fn () => Workspace::factory()->create(['slug' => 'unique-slug'])))
        ->toThrow(QueryException::class);
    $this->assertDatabaseCount('workspaces', 1);
});
