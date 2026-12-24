<?php

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Actions\UseTemplate;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

it('lists templates with category and injection-safe search filters', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    PostTemplate::factory()->create([
        'workspace_id' => $member->workspace_id,
        'name' => "Launch O'Reilly",
        'category' => 'announcement',
    ]);
    PostTemplate::factory()->create(['workspace_id' => $member->workspace_id, 'category' => 'other']);
    PostTemplate::factory()->create();

    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}/templates?category=announcement&search=".urlencode("O'Reilly"))
        ->assertOk()->assertJsonCount(1, 'templates')->assertJsonPath('templates.0.name', "Launch O'Reilly");
});

it('treats percent underscore and backslash as literal template search characters', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    PostTemplate::factory()->create([
        'workspace_id' => $member->workspace_id,
        'name' => '100%_done\\path',
    ]);
    PostTemplate::factory()->create([
        'workspace_id' => $member->workspace_id,
        'name' => '100XXdone\\path',
    ]);

    $this->actingAs($member->user)
        ->getJson("/api/v1/workspaces/{$member->workspace_id}/templates?search=".urlencode('%_done\\'))
        ->assertOk()->assertJsonCount(1, 'templates')->assertJsonPath('templates.0.name', '100%_done\\path');
});

it('allows content-capable roles to create and use templates', function (string $role) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);
    $response = $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/templates", [
        'name' => 'Launch',
        'description' => 'Launch copy',
        'content' => 'We are live',
        'media_placeholders' => 2,
        'category' => 'announcement',
        'platforms' => ['instagram', 'linkedin'],
        'tags' => ['launch'],
    ])->assertCreated()->assertJsonPath('template.usage_count', null);
    expect(array_keys($response->json('template')))->toBe([
        'id', 'workspace_id', 'created_by', 'name', 'description', 'content', 'media_placeholders',
        'category', 'platforms', 'tags', 'created_at', 'updated_at',
    ]);
    $templateId = $response->json('template.id');

    $this->postJson("/api/v1/workspaces/{$member->workspace_id}/templates/{$templateId}/use")
        ->assertOk()->assertExactJson([
            'success' => true,
            'templateData' => [
                'content' => 'We are live',
                'media_placeholders' => 2,
                'platforms' => ['instagram', 'linkedin'],
                'tags' => ['launch'],
                'category' => 'announcement',
            ],
        ]);
    $this->assertDatabaseHas('post_templates', ['id' => $templateId, 'usage_count' => 1]);
})->with(['owner', 'admin', 'member']);

it('returns 403 when a viewer creates updates uses or deletes their old template', function () {
    $viewer = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $template = PostTemplate::factory()->create([
        'workspace_id' => $viewer->workspace_id,
        'created_by' => $viewer->user_id,
    ]);

    $this->actingAs($viewer->user)->postJson("/api/v1/workspaces/{$viewer->workspace_id}/templates", [
        'name' => ['invalid'],
    ])->assertForbidden();
    $this->patchJson("/api/v1/workspaces/{$viewer->workspace_id}/templates/{$template->id}", ['name' => ['invalid']])->assertForbidden();
    $this->postJson("/api/v1/workspaces/{$viewer->workspace_id}/templates/{$template->id}/use")->assertForbidden();
    $this->deleteJson("/api/v1/workspaces/{$viewer->workspace_id}/templates/{$template->id}")->assertForbidden();
    $this->assertDatabaseHas('post_templates', ['id' => $template->id, 'usage_count' => 0]);
});

it('allows only a content-capable creator to update a template', function () {
    $creator = WorkspaceMember::factory()->create(['role' => 'member']);
    $other = WorkspaceMember::factory()->create(['workspace_id' => $creator->workspace_id, 'role' => 'admin']);
    $template = PostTemplate::factory()->create(['workspace_id' => $creator->workspace_id, 'created_by' => $creator->user_id]);

    $this->actingAs($other->user)->patchJson("/api/v1/workspaces/{$creator->workspace_id}/templates/{$template->id}", ['name' => 'Admin edit'])
        ->assertForbidden();
    $this->actingAs($creator->user)->patchJson("/api/v1/workspaces/{$creator->workspace_id}/templates/{$template->id}", ['name' => 'Creator edit'])
        ->assertOk()->assertJsonPath('template.name', 'Creator edit');
});

it('allows the creator or owner and admin to delete templates', function (string $actorRole, bool $creator) {
    $actor = WorkspaceMember::factory()->create(['role' => $actorRole]);
    $createdBy = $creator ? $actor->user_id : User::factory()->create()->id;
    $template = PostTemplate::factory()->create(['workspace_id' => $actor->workspace_id, 'created_by' => $createdBy]);

    $this->actingAs($actor->user)->deleteJson("/api/v1/workspaces/{$actor->workspace_id}/templates/{$template->id}")
        ->assertOk()->assertJsonPath('success', true);
    $this->assertModelMissing($template);
})->with([
    'member creator' => ['member', true],
    'owner' => ['owner', false],
    'admin' => ['admin', false],
]);

it('returns 404 for cross-workspace template identifiers', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'owner']);
    $foreign = PostTemplate::factory()->create();

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/templates/{$foreign->id}")->assertNotFound();
    $this->patchJson("/api/v1/workspaces/{$member->workspace_id}/templates/{$foreign->id}", ['name' => ['invalid']])->assertNotFound();
    $this->deleteJson("/api/v1/workspaces/{$member->workspace_id}/templates/{$foreign->id}")->assertNotFound();
    $this->postJson("/api/v1/workspaces/{$member->workspace_id}/templates/{$foreign->id}/use")->assertNotFound();
});

it('returns 422 for unsupported categories platforms and media counts', function (array $payload, string $field) {
    $member = WorkspaceMember::factory()->create();

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/templates", array_merge([
        'name' => 'Template', 'content' => 'Copy',
    ], $payload))->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['errors' => [$field]]]]);
    $this->assertDatabaseCount('post_templates', 0);
})->with([
    'category' => [['category' => 'sales'], 'category'],
    'platform' => [['platforms' => ['mastodon']], 'platforms.0'],
    'media' => [['media_placeholders' => 11], 'media_placeholders'],
]);

it('enforces template domain constraints in PostgreSQL', function (array $changes) {
    $template = PostTemplate::factory()->create();

    expect(fn () => DB::transaction(fn () => DB::table('post_templates')->where('id', $template->id)->update($changes)))
        ->toThrow(QueryException::class);
})->with([
    'negative usage' => [['usage_count' => -1]],
    'too many media placeholders' => [['media_placeholders' => 11]],
    'invalid category' => [['category' => 'sales']],
]);

it('preserves every use during concurrent PostgreSQL increments', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $template = PostTemplate::factory()->create([
        'workspace_id' => $member->workspace_id,
        'created_by' => $member->user_id,
    ]);
    DB::disconnect();
    $workers = [];
    $sockets = [];

    try {
        foreach (range(1, 2) as $worker) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();
            if ($pid === 0) {
                fclose($pair[0]);
                foreach ($sockets as $socket) {
                    fclose($socket);
                }
                try {
                    app(UseTemplate::class)->execute(
                        User::findOrFail($member->user_id),
                        PostTemplate::findOrFail($template->id),
                    );
                    fwrite($pair[1], "ok\n");
                } catch (Throwable $exception) {
                    fwrite($pair[1], $exception->getMessage()."\n");
                }
                DB::disconnect();
                fclose($pair[1]);
                exit(0);
            }
            expect($pid)->toBeGreaterThan(0);
            fclose($pair[1]);
            $workers[] = $pid;
            $sockets[] = $pair[0];
        }

        foreach ($sockets as $socket) {
            stream_set_timeout($socket, 10);
            expect(trim((string) fgets($socket)))->toBe('ok');
        }
    } finally {
        foreach ($sockets as $socket) {
            fclose($socket);
        }
        foreach ($workers as $pid) {
            pcntl_waitpid($pid, $status);
        }
    }

    expect($template->fresh()->usage_count)->toBe(2);
});
