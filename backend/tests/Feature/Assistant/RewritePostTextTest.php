<?php

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakeAssistant;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['services.gemini.api_key' => 'test-key']);
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
});

function rewrite(WorkspaceMember $member, array $payload)
{
    return test()->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/assistant/rewrite", $payload);
}

it('returns the rewritten text without storing a conversation or offering tools', function () {
    $assistant = FakeAssistant::install([FakeAssistant::says("  Shorter launch post.\n")]);

    rewrite($this->member, ['instruction' => 'Shorten', 'text' => 'Our very long launch post.', 'platforms' => ['twitter', 'linkedin'], 'max_length' => 280])
        ->assertOk()
        ->assertExactJson(['success' => true, 'data' => ['text' => 'Shorter launch post.']]);

    $request = $assistant->requests[0];
    expect($request['tools'])->toBe([])
        ->and($request['system'])->toContain('Reply with only the final post text')
        ->and($request['steps'][0]['text'])->toContain('Shorten')
        ->and($request['steps'][0]['text'])->toContain('Twitter / X, LinkedIn')
        ->and($request['steps'][0]['text'])->toContain('280 characters')
        ->and($request['steps'][0]['text'])->toContain('Our very long launch post.')
        ->and(AssistantConversation::query()->count())->toBe(0);
});

it('drafts from scratch when there is no text yet', function () {
    $assistant = FakeAssistant::install([FakeAssistant::says('A fresh post.')]);

    rewrite($this->member, ['instruction' => 'Write about our new cafe', 'text' => '', 'platforms' => ['instagram']])
        ->assertOk()
        ->assertJsonPath('data.text', 'A fresh post.');

    expect($assistant->requests[0]['steps'][0]['text'])->toContain('(empty');
});

it('counts against the daily assistant limit', function () {
    config(['paytosocial.assistant.daily_user_limit' => 1]);
    FakeAssistant::install([FakeAssistant::says('One.'), FakeAssistant::says('Two.')]);

    rewrite($this->member, ['instruction' => 'Rewrite', 'text' => 'Hi'])->assertOk();
    rewrite($this->member, ['instruction' => 'Rewrite', 'text' => 'Hi'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'ASSISTANT_DAILY_LIMIT');
});

it('fails clearly when the model returns no text or is not configured', function () {
    FakeAssistant::install([FakeAssistant::says('   ')]);
    rewrite($this->member, ['instruction' => 'Rewrite', 'text' => 'Hi'])
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'ASSISTANT_EMPTY_REPLY');

    config(['services.gemini.api_key' => null]);
    rewrite($this->member, ['instruction' => 'Rewrite', 'text' => 'Hi'])
        ->assertStatus(503);
});

it('validates the request and only lets people who can post use it', function () {
    FakeAssistant::install([]);

    rewrite($this->member, ['text' => 'Hi', 'platforms' => ['myspace'], 'max_length' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['instruction', 'platforms.0', 'max_length'], 'error.details.errors');

    $outsider = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($outsider->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/rewrite", ['instruction' => 'Rewrite', 'text' => 'Hi'])
        ->assertNotFound();

    $viewer = WorkspaceMember::factory()->create(['workspace_id' => $this->member->workspace_id, 'role' => 'viewer']);
    rewrite($viewer, ['instruction' => 'Rewrite', 'text' => 'Hi'])->assertForbidden();
});
