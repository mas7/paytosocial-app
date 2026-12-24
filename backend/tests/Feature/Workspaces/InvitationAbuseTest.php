<?php

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\WorkspaceInvitationNotification;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

/** The invitation email exactly as it is sent. */
function invitationMail(string $workspace, string $inviter): array
{
    $mail = (new WorkspaceInvitationNotification($workspace, $inviter, 'member', 'token-123'))->toMail(new stdClass);

    return ['subject' => $mail->subject, 'html' => (string) $mail->render()];
}

it('never lets a name add a link or formatting to the invitation email', function (string $name) {
    $clean = invitationMail('Acme', 'Dana Rivera');

    foreach ([invitationMail('Acme', $name), invitationMail($name, 'Dana Rivera')] as $mail) {
        expect($mail['html'])->not->toContain('evil.example')
            ->and(substr_count($mail['html'], '<a '))->toBe(substr_count($clean['html'], '<a '))
            ->and(substr_count($mail['html'], '<img'))->toBe(substr_count($clean['html'], '<img'))
            ->and(substr_count($mail['html'], '<strong'))->toBe(substr_count($clean['html'], '<strong'))
            ->and(substr_count($mail['html'], '<h'))->toBe(substr_count($clean['html'], '<h'))
            ->and($mail['subject'])->not->toContain('evil.example');
    }
})->with([
    'markdown link' => ['[Verify your account](https://evil.example/login)'],
    'reference link' => ["[Verify][1]\n\n[1]: https://evil.example"],
    'autolink' => ['<https://evil.example>'],
    'bare link a mail app would turn into one' => ['Verify at https://evil.example now'],
    'bare domain' => ['www.evil.example'],
    'image' => ['![x](https://evil.example/x.png)'],
    'html' => ['<a href="https://evil.example">Verify</a>'],
    'bold' => ['**Urgent** __notice__'],
    'heading' => ["Dana\n\n# Account suspended"],
]);

it('keeps ordinary names readable', function (string $name, string $shown) {
    $mail = invitationMail('Acme', $name);

    expect($mail['subject'])->toBe("{$shown} invited you to Acme on PayToSocial")
        ->and(html_entity_decode($mail['html'], ENT_QUOTES))->toContain("{$shown} invited you to join Acme as member.");
})->with([
    ['Dana Rivera', 'Dana Rivera'],
    ['J.R. O\'Neil-Smith', 'J.R. O\'Neil-Smith'],
    ['محمد سرور', 'محمد سرور'],
    ['Zoë & Søn, Inc.', 'Zoë & Søn, Inc.'],
    ['[]()', 'Someone'],
]);

it('shortens a very long name', function () {
    expect(mb_strlen(invitationMail('Acme', str_repeat('Long ', 60))['subject']))->toBeLessThan(120);
});

it('requires a verified email before inviting or reissuing', function () {
    Notification::fake();
    $workspace = Workspace::factory()->create();
    $admin = WorkspaceMember::factory()->create([
        'workspace_id' => $workspace->id, 'role' => 'owner', 'user_id' => User::factory()->unverified()->create()->id,
    ]);
    $expired = WorkspaceInvitation::factory()->create(['workspace_id' => $workspace->id, 'status' => 'expired', 'expires_at' => now()->subDay()]);
    $url = "/api/v1/workspaces/{$workspace->id}/invitations";

    $this->actingAs($admin->user)->postJson($url, ['email' => 'invitee@example.com', 'role' => 'member'])
        ->assertForbidden()->assertJsonPath('error.code', 'EMAIL_VERIFICATION_REQUIRED');
    $this->postJson("{$url}/{$expired->id}/reissue")
        ->assertForbidden()->assertJsonPath('error.code', 'EMAIL_VERIFICATION_REQUIRED');

    $this->assertDatabaseMissing('workspace_invitations', ['email' => 'invitee@example.com']);
    Notification::assertNothingSent();
});

it('limits how many invitation emails one person can send, across workspaces and reissues', function () {
    Notification::fake();
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $second = WorkspaceMember::factory()->create(['role' => 'owner', 'user_id' => $owner->user_id]);
    $other = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->actingAs($owner->user);

    foreach (range(1, 30) as $i) {
        $workspace = $i % 2 === 0 ? $owner->workspace_id : $second->workspace_id;
        $last = $this->postJson("/api/v1/workspaces/{$workspace}/invitations", ['email' => "person{$i}@example.com", 'role' => 'member'])->assertCreated();
    }

    $this->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations", ['email' => 'one-more@example.com', 'role' => 'member'])->assertTooManyRequests();
    $this->postJson("/api/v1/workspaces/{$owner->workspace_id}/invitations/{$last->json('data.id')}/reissue")->assertTooManyRequests();
    Notification::assertSentOnDemandTimes(WorkspaceInvitationNotification::class, 30);

    $this->actingAs($other->user)
        ->postJson("/api/v1/workspaces/{$other->workspace_id}/invitations", ['email' => 'person@example.com', 'role' => 'member'])->assertCreated();
});
