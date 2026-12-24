<?php

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Queries\WorkspaceOwner;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakeAssistant;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['services.gemini.api_key' => 'test-key']);
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $this->other = WorkspaceMember::factory()->create(['role' => 'owner']);
});

function propose(WorkspaceMember $member, array $arguments): array
{
    $assistant = FakeAssistant::install([FakeAssistant::calls('propose_post', $arguments), FakeAssistant::says('Please confirm.')]);
    test()->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/assistant/messages", ['message' => 'Schedule it'])
        ->assertOk();

    return $assistant->lastFunctionResults()[0]['result'];
}

it('only proposes a post; nothing is created until the user confirms it', function () {
    $result = propose($this->member, ['content' => 'Big news', 'channel_ids' => [$this->twitter->id], 'scheduled_for' => now()->addDay()->toIso8601String()]);

    expect($result['needs_confirmation'])->toBeTrue()->and(Post::query()->count())->toBe(0);

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/proposals/{$result['proposal_id']}/confirm")
        ->assertCreated()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.targets.0.channel_id', $this->twitter->id);

    expect(AssistantPostProposal::query()->sole()->status->value)->toBe('confirmed')
        ->and(Post::query()->sole()->user_id)->toBe($this->member->user_id);
});

it('returns a proposal with the reply so the panel can show a confirm button', function () {
    FakeAssistant::install([FakeAssistant::calls('propose_post', ['content' => 'Big news', 'channel_ids' => [$this->twitter->id]]), FakeAssistant::says('Confirm below.')]);

    $this->actingAs($this->member->user)->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/messages", ['message' => 'Draft it'])
        ->assertOk()
        ->assertJsonPath('data.proposals.0.content', 'Big news')
        ->assertJsonPath('data.proposals.0.status', 'pending')
        ->assertJsonPath('data.proposals.0.targets.0.platform', 'twitter');
});

it('refuses proposals the user or workspace cannot make', function (Closure $arguments, string $error) {
    $result = propose($this->member, $arguments($this));

    expect($result['error'])->toContain($error)->and(AssistantPostProposal::query()->count())->toBe(0);
})->with([
    'account from another workspace' => [fn ($test) => ['content' => 'Hi', 'channel_ids' => [Channel::factory()->create()->id]], 'not connected to this workspace'],
    'too soon' => [fn ($test) => ['content' => 'Hi', 'channel_ids' => [$test->twitter->id], 'scheduled_for' => now()->addMinute()->toIso8601String()], 'at least five minutes'],
    'platform needs settings' => [fn ($test) => ['content' => 'Hi', 'channel_ids' => [Channel::factory()->create(['workspace_id' => $test->member->workspace_id, 'platform' => 'tiktok'])->id]], 'composer'],
    'no content' => [fn ($test) => ['content' => '', 'channel_ids' => [$test->twitter->id]], 'content'],
]);

it('does not let a viewer propose or confirm posts', function () {
    $viewer = WorkspaceMember::factory()->create(['workspace_id' => $this->member->workspace_id, 'role' => 'viewer']);
    $result = propose($viewer, ['content' => 'Hi', 'channel_ids' => [$this->twitter->id]]);
    expect($result['error'])->toContain('permission');

    $proposal = AssistantPostProposal::factory()->create(['workspace_id' => $viewer->workspace_id, 'user_id' => $viewer->user_id, 'channel_ids' => [$this->twitter->id]]);
    $this->actingAs($viewer->user)
        ->postJson("/api/v1/workspaces/{$viewer->workspace_id}/assistant/proposals/{$proposal->id}/confirm")
        ->assertForbidden();
});

it('keeps proposals and conversations private to their author and workspace', function () {
    $teammate = WorkspaceMember::factory()->create(['workspace_id' => $this->member->workspace_id, 'role' => 'admin']);
    $proposal = AssistantPostProposal::factory()->create(['workspace_id' => $this->member->workspace_id, 'user_id' => $this->member->user_id, 'channel_ids' => [$this->twitter->id]]);
    $conversation = AssistantConversation::factory()->create(['workspace_id' => $this->member->workspace_id, 'user_id' => $this->member->user_id]);

    $this->actingAs($teammate->user)->postJson("/api/v1/workspaces/{$teammate->workspace_id}/assistant/proposals/{$proposal->id}/confirm")->assertNotFound();
    $this->actingAs($teammate->user)->getJson("/api/v1/workspaces/{$teammate->workspace_id}/assistant/conversations/{$conversation->id}")->assertNotFound();
    $this->actingAs($this->other->user)->postJson("/api/v1/workspaces/{$this->other->workspace_id}/assistant/proposals/{$proposal->id}/confirm")->assertNotFound();
});

it('takes the workspace only from the URL and checks membership', function () {
    FakeAssistant::install([FakeAssistant::says('ok')]);

    $this->actingAs($this->member->user)
        ->withHeader('X-Workspace-ID', $this->other->workspace_id)
        ->withUnencryptedCookie('activeWorkspaceId', $this->other->workspace_id)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/messages", ['message' => 'Hi'])
        ->assertUnprocessable();
    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->other->workspace_id}/assistant/messages", ['message' => 'Hi'])
        ->assertNotFound();
});

it('does not confirm an expired, discarded, or already confirmed proposal', function (string $status, bool $expired) {
    $proposal = AssistantPostProposal::factory()->create([
        'workspace_id' => $this->member->workspace_id,
        'user_id' => $this->member->user_id,
        'channel_ids' => [$this->twitter->id],
        'status' => $status,
        'expires_at' => $expired ? now()->subMinute() : now()->addDay(),
    ]);

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/proposals/{$proposal->id}/confirm")
        ->assertConflict()->assertJsonPath('error.code', 'PROPOSAL_NOT_PENDING');
})->with([
    'expired' => ['pending', true],
    'discarded' => ['discarded', false],
    'confirmed' => ['confirmed', false],
]);

it('discards a proposal', function () {
    $proposal = AssistantPostProposal::factory()->create(['workspace_id' => $this->member->workspace_id, 'user_id' => $this->member->user_id, 'channel_ids' => [$this->twitter->id]]);

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/proposals/{$proposal->id}/discard")
        ->assertOk()->assertJsonPath('data.status', 'discarded');
});

it('needs an active trial or subscription to send messages', function () {
    app(WorkspaceOwner::class)->execute($this->member->workspace)->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $this->actingAs($this->member->user)
        ->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/messages", ['message' => 'Hi'])
        ->assertStatus(402);
});

it('leaves accounts on a switched-off platform out of the assistant', function () {
    PlatformSetting::query()->create(['platform' => 'twitter', 'enabled' => false]);
    $assistant = FakeAssistant::install([FakeAssistant::calls('propose_post', ['content' => 'Big news', 'channel_ids' => [$this->twitter->id]]), FakeAssistant::says('Sorry.')]);

    $this->actingAs($this->member->user)->postJson("/api/v1/workspaces/{$this->member->workspace_id}/assistant/messages", ['message' => 'Post it'])->assertOk();

    expect($assistant->requests[0]['system'])->not->toContain($this->twitter->id)
        ->and($assistant->lastFunctionResults()[0]['result']['error'])->toContain('not connected')
        ->and(AssistantPostProposal::query()->count())->toBe(0);
});
