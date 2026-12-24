<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPreference;
use App\Modules\Notifications\Notifications\ConnectionNeedsReconnectNotification;
use App\Modules\Notifications\Notifications\PostPublishFailedNotification;
use App\Modules\Notifications\Notifications\WorkspaceInvitationNotification;
use App\Modules\Publishing\Events\PostPublishFailed;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Jobs\RefreshConnectionTokenJob;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->author = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);
    $this->twitter = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter', 'handle' => 'acme']);
    $this->linkedin = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
    $this->post = Post::factory()->forChannel($this->twitter)->forChannel($this->linkedin)->create([
        'workspace_id' => $this->owner->workspace_id,
        'user_id' => $this->author->user_id,
        'content' => 'Launch day',
    ]);
});

/** @param array<string, FakePublisher> $publishers */
function publishWith(array $publishers, WorkspaceMember $member, Post $post): void
{
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: $publishers));

    test()->actingAs($member->user)
        ->postJson("/api/v1/workspaces/{$member->workspace_id}/posts/{$post->id}/publish")
        ->assertAccepted();
}

it('emails the author once when a post finishes with failed accounts', function () {
    Notification::fake();

    publishWith(['twitter' => new FakePublisher(new PermanentPlatformFailure('Duplicate post.')), 'linkedin' => new FakePublisher(new PermanentPlatformFailure)], $this->author, $this->post);

    Notification::assertSentToTimes($this->author->user, PostPublishFailedNotification::class, 1);
    Notification::assertSentTo($this->author->user, PostPublishFailedNotification::class, function (PostPublishFailedNotification $notification, array $channels, User $user): bool {
        $mail = $notification->toMail($user);
        $data = $notification->toArray($user);

        return $channels === ['database', 'mail']
            && $mail->actionUrl === config('paytosocial.frontend_url')."/dashboard/posts/{$this->post->id}"
            && str_contains(implode("\n", $mail->introLines), 'Duplicate post.')
            && count($data['targets']) === 2
            && $data['post_id'] === $this->post->id;
    });
    Notification::assertNotSentTo($this->owner->user, PostPublishFailedNotification::class);
});

it('says which channel needs reconnecting, with its code, when a post fails for that reason', function () {
    Notification::fake();
    $this->twitter->update(['name' => 'Acme Bakery']);
    $this->twitter->socialConnection()->update(['status' => 'needs_reconnect']);
    $post = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->author->user_id]);

    publishWith(['twitter' => FakePublisher::publishing()], $this->author, $post);

    Notification::assertSentTo($this->author->user, PostPublishFailedNotification::class, function (PostPublishFailedNotification $notification, array $channels, User $user): bool {
        $data = $notification->toArray($user);

        return $data['targets'][0]['error_code'] === 'CHANNEL_NEEDS_RECONNECT'
            && $notification->databaseType($user) === 'post.publish_failed'
            && str_contains(implode("\n", $notification->toMail($user)->introLines), 'Acme Bakery needs reconnecting. Reconnect it on the Accounts page, then retry the post.');
    });
});

it('stores the code of a lost-access failure in the inbox entry', function () {
    $this->twitter->update(['status' => 'lost_access']);
    $post = Post::factory()->forChannel($this->twitter)->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->author->user_id]);

    publishWith(['twitter' => FakePublisher::publishing()], $this->author, $post);

    $stored = $this->author->user->notifications()->sole();
    expect($stored->type)->toBe('post.publish_failed')
        ->and($stored->data['targets'][0]['error_code'])->toBe('CHANNEL_LOST_ACCESS');
});

it('waits until every account has an outcome before emailing', function () {
    Notification::fake();

    publishWith(['twitter' => new FakePublisher(new PermanentPlatformFailure), 'linkedin' => FakePublisher::publishing()], $this->author, $this->post);

    Notification::assertSentToTimes($this->author->user, PostPublishFailedNotification::class, 1);
    Notification::assertSentTo($this->author->user, PostPublishFailedNotification::class, fn (PostPublishFailedNotification $notification, array $channels, User $user): bool => count($notification->toArray($user)['targets']) === 1);
});

it('emails again when a retry fails, but not when a person resolves an unknown outcome', function () {
    Notification::fake();
    $attempts = 0;
    $twitter = new FakePublisher(function () use (&$attempts) {
        return ++$attempts === 1 ? throw new PermanentPlatformFailure : throw new TemporaryPlatformFailure;
    });

    publishWith(['twitter' => $twitter, 'linkedin' => FakePublisher::publishing()], $this->author, $this->post);
    publishWith(['twitter' => $twitter, 'linkedin' => FakePublisher::publishing()], $this->author, $this->post);
    $target = $this->post->targets()->where('channel_id', $this->twitter->id)->firstOrFail();
    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/publishing-targets/{$target->id}/resolve", ['outcome' => 'not_published'])
        ->assertOk();

    Notification::assertSentToTimes($this->author->user, PostPublishFailedNotification::class, 2);
});

it('stores the failure in the inbox but skips the email when the author turned email off', function () {
    Notification::fake();
    UserPreference::factory()->create(['user_id' => $this->author->user_id, 'email_notifications' => false]);

    publishWith(['twitter' => new FakePublisher(new PermanentPlatformFailure), 'linkedin' => new FakePublisher(new PermanentPlatformFailure)], $this->author, $this->post);

    Notification::assertSentTo($this->author->user, PostPublishFailedNotification::class, fn (PostPublishFailedNotification $notification, array $channels): bool => $channels === ['database']);
});

it('sends nothing for a failure that was rolled back', function () {
    Notification::fake();
    $target = $this->post->targets()->firstOrFail();

    try {
        DB::transaction(function () use ($target): never {
            $this->post->forceFill(['status' => 'failed'])->save();
            PostPublishFailed::dispatch($target);

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    Notification::assertNothingSent();
});

it('tells the owner and admins once when a login that reaches several channels must be reconnected', function () {
    Notification::fake();
    $admin = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'admin']);
    $viewer = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'viewer']);
    $connection = $this->twitter->official->socialConnection;
    $connection->update(['name' => 'Acme Team', 'refresh_token' => 'refresh-1', 'access_token_expires_at' => now()->addMinute()]);
    Channel::factory()->viaConnection($connection)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(refreshProviders: ['twitter' => new class implements RefreshesSocialTokens
    {
        public function refresh(TokenSet $tokens): TokenSet
        {
            throw new AuthenticationExpired;
        }
    }]));

    RefreshConnectionTokenJob::dispatchSync($connection->id);

    Notification::assertSentToTimes($this->owner->user, ConnectionNeedsReconnectNotification::class, 1);
    Notification::assertSentTo([$this->owner->user, $admin->user], ConnectionNeedsReconnectNotification::class, function (ConnectionNeedsReconnectNotification $notification, array $channels, User $user) use ($connection): bool {
        return $notification->toMail($user)->actionUrl === config('paytosocial.frontend_url').'/dashboard/accounts'
            && $notification->databaseType($user) === 'social_account.reconnect_required'
            && $notification->toArray($user) === [
                'connection_id' => $connection->id,
                'workspace_id' => $this->owner->workspace_id,
                'platform' => 'twitter',
                'account_username' => 'Acme Team',
            ];
    });
    Notification::assertNotSentTo([$this->author->user, $viewer->user], ConnectionNeedsReconnectNotification::class);
});

it('emails an invitation link without putting the token in the queue in plain text', function () {
    Queue::fake();

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/invitations", ['email' => 'New.Person@Example.com', 'role' => 'member'])
        ->assertCreated();

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof WorkspaceInvitationNotification
        && $job->shouldBeEncrypted
        && $job->notifiables->first()->routeNotificationFor('mail') === 'new.person@example.com');
});

it('links the invitation email to the accept page', function () {
    Notification::fake();

    $token = $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/invitations", ['email' => 'invitee@example.com', 'role' => 'member'])
        ->assertCreated()
        ->json('token');

    Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, fn (WorkspaceInvitationNotification $notification, array $channels, object $notifiable): bool => $channels === ['mail']
        && $notification->toMail($notifiable)->actionUrl === config('paytosocial.frontend_url')."/invite/{$token}");
});

it('emails a fresh link when an invitation is reissued', function () {
    Notification::fake();
    $invitation = WorkspaceInvitation::factory()->create(['workspace_id' => $this->owner->workspace_id, 'email' => 'late@example.com', 'expires_at' => now()->subDay()]);

    $token = $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/invitations/{$invitation->id}/reissue")
        ->assertOk()
        ->json('token');

    Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, fn (WorkspaceInvitationNotification $notification, array $channels, object $notifiable): bool => str_ends_with($notification->toMail($notifiable)->actionUrl, "/invite/{$token}"));
});

it('keeps the invitation when the email cannot be sent', function () {
    Mail::extend('broken', fn () => throw new RuntimeException('SMTP is down'));
    config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/invitations", ['email' => 'invitee@example.com', 'role' => 'member'])
        ->assertCreated()
        ->assertJsonStructure(['token']);

    $this->assertDatabaseHas('workspace_invitations', ['email' => 'invitee@example.com', 'status' => 'pending']);
});
