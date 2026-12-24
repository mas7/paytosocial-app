<?php

use App\Modules\Notifications\Notifications\WebhookEndpointFailedNotification;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Webhooks\Actions\AttemptWebhookDelivery;
use App\Modules\Webhooks\Jobs\DeliverWebhookJob;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use App\Modules\Webhooks\Support\WebhookSignature;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FakePublisher;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->resolver = FakeHostResolver::install();
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->account = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $this->webhook = Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id, 'url' => 'https://hooks.example.com/in']);
});

function createPost(WorkspaceMember $member, Channel $account, array $attributes = []): string
{
    return test()->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts", [
        'content' => 'Launch day',
        'targets' => [['channel_id' => $account->id]],
        ...$attributes,
    ])->assertCreated()->json('data.id');
}

it('sends a signed Standard Webhooks request to every subscribed active endpoint', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 204)]);
    Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id, 'events' => ['post.deleted']]);
    Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id, 'status' => 'disabled']);
    Webhook::factory()->create(['events' => ['post.created']]);

    $postId = createPost($this->owner, $this->account);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($postId): bool {
        $body = json_decode($request->body(), true);
        $id = $request->header('webhook-id')[0];
        $timestamp = (int) $request->header('webhook-timestamp')[0];

        return $request->url() === 'https://hooks.example.com/in'
            && str_starts_with($id, 'msg_')
            && $timestamp === now()->timestamp
            && $request->header('webhook-signature')[0] === WebhookSignature::sign($this->webhook->secret, $id, $timestamp, $request->body())
            && $request->hasHeader('Content-Type', 'application/json')
            && $body['type'] === 'post.created'
            && $body['data']['post_id'] === $postId
            && $body['data']['workspace_id'] === $this->owner->workspace_id;
    });
    expect(WebhookDelivery::query()->sole()->status->value)->toBe('succeeded')
        ->and($this->webhook->fresh()->last_success_at)->not->toBeNull();
});

it('emits every approved event type', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: [
        'twitter' => FakePublisher::publishing(),
        'linkedin' => new FakePublisher(new PermanentPlatformFailure),
    ]));
    $linkedin = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'linkedin']);
    $workspace = "/api/v1/workspaces/{$this->owner->workspace_id}";

    $scheduled = createPost($this->owner, $this->account, ['scheduled_for' => now()->addDay()->toIso8601String()]);
    $draft = createPost($this->owner, $this->account);
    $this->actingAs($this->owner->user)->deleteJson("{$workspace}/posts/{$draft}")->assertOk();
    $bulk = createPost($this->owner, $this->account);
    $this->actingAs($this->owner->user)->postJson("{$workspace}/posts/bulk-delete", ['post_ids' => [$bulk]])->assertOk();
    $published = Post::factory()->forChannel($this->account)->forChannel($linkedin)->create(['workspace_id' => $this->owner->workspace_id]);
    $this->actingAs($this->owner->user)->postJson("{$workspace}/posts/{$published->id}/publish")->assertAccepted();
    ChannelAdded::dispatch($this->account);
    $this->actingAs($this->owner->user)->deleteJson("{$workspace}/channels/{$linkedin->id}")->assertSuccessful();
    ConnectionNeedsReconnect::dispatch($this->account->official->socialConnection);

    expect(WebhookDelivery::query()->pluck('event_type')->map->value->unique()->sort()->values()->all())->toBe([
        'account.connected', 'account.disconnected', 'account.reconnect_required',
        'post.created', 'post.deleted', 'post.failed', 'post.published', 'post.publishing', 'post.scheduled',
    ]);
    expect(WebhookDelivery::query()->get()->filter(fn (WebhookDelivery $delivery): bool => $delivery->event_type->value === 'post.scheduled')->first()->payload)
        ->toContain($scheduled);
});

it('describes account events by channel, and sends one reconnect event per channel of the login', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    $connection = $this->account->official->socialConnection;
    $this->account->update(['name' => 'Acme', 'handle' => 'acme']);
    $second = Channel::factory()->viaConnection($connection)->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);

    ChannelAdded::dispatch($this->account);
    ConnectionNeedsReconnect::dispatch($connection);

    $payloads = WebhookDelivery::query()->orderBy('id')->get()->groupBy(fn (WebhookDelivery $delivery): string => $delivery->event_type->value)
        ->map(fn ($deliveries) => $deliveries->map(fn (WebhookDelivery $delivery): array => json_decode($delivery->payload, true)['data'])->all());

    expect($payloads['account.connected'])->toBe([['workspace_id' => $this->owner->workspace_id, 'channel_id' => $this->account->id, 'platform' => 'twitter', 'name' => 'Acme', 'handle' => 'acme']])
        ->and(collect($payloads['account.reconnect_required'])->pluck('channel_id')->sort()->values()->all())
        ->toBe(collect([$this->account->id, $second->id])->sort()->values()->all());
});

it('says why a target failed in the post.failed payload', function (string $status, string $code) {
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $publisher = FakePublisher::publishing()]));
    if ($status === 'lost_access') {
        $this->account->update(['status' => 'lost_access']);
    } else {
        $this->account->socialConnection()->update(['status' => 'needs_reconnect']);
    }
    $post = Post::factory()->forChannel($this->account)->create(['workspace_id' => $this->owner->workspace_id]);

    $this->actingAs($this->owner->user)->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts/{$post->id}/publish")->assertAccepted();

    $failed = WebhookDelivery::query()->get()->filter(fn (WebhookDelivery $delivery): bool => $delivery->event_type->value === 'post.failed')->sole();
    $published = WebhookDelivery::query()->get()->filter(fn (WebhookDelivery $delivery): bool => $delivery->event_type->value === 'post.publishing');
    expect(json_decode($failed->payload, true)['data'])->toMatchArray(['post_id' => $post->id, 'status' => 'failed', 'error_code' => $code])
        ->and($publisher->calls)->toBe([]);
    $published->each(fn (WebhookDelivery $delivery) => expect(json_decode($delivery->payload, true)['data'])->not->toHaveKey('error_code'));
})->with([
    'login needs reconnecting' => ['needs_reconnect', 'CHANNEL_NEEDS_RECONNECT'],
    'lost access' => ['lost_access', 'CHANNEL_LOST_ACCESS'],
]);

it('keeps the post.publishing and post.published payloads without an error code', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => FakePublisher::publishing()]));
    $post = Post::factory()->forChannel($this->account)->create(['workspace_id' => $this->owner->workspace_id]);

    $this->actingAs($this->owner->user)->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts/{$post->id}/publish")->assertAccepted();

    $payloads = WebhookDelivery::query()->get()
        ->filter(fn (WebhookDelivery $delivery): bool => in_array($delivery->event_type->value, ['post.publishing', 'post.published'], true))
        ->map(fn (WebhookDelivery $delivery): array => json_decode($delivery->payload, true)['data']);
    expect($payloads)->toHaveCount(2);
    $payloads->each(fn (array $data) => expect($data)->not->toHaveKey('error_code'));
});

it('sends nothing for changes that were rolled back', function () {
    Http::fake();

    try {
        DB::transaction(function (): never {
            createPost($this->owner, $this->account);

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(WebhookDelivery::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('retries a failed attempt on the backoff schedule with the same event ID and no stored response body', function () {
    Queue::fake([DeliverWebhookJob::class]);
    Http::fake(['hooks.example.com/*' => Http::response('stack trace with internal secrets', 500)]);
    createPost($this->owner, $this->account);
    $delivery = WebhookDelivery::query()->sole();

    app(AttemptWebhookDelivery::class)->execute($delivery->id);
    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    $delivery->refresh();
    expect($delivery->status->value)->toBe('pending')
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->last_response_status)->toBe(500)
        ->and($delivery->last_error)->not->toContain('internal secrets')
        ->and($delivery->next_attempt_at->between(now()->addSeconds(60), now()->addSeconds(66)))->toBeTrue();
    Http::assertSentCount(1);
    Queue::assertPushed(DeliverWebhookJob::class, fn (DeliverWebhookJob $job): bool => $job->deliveryId === $delivery->id
        && ! str_contains(serialize($job), $this->webhook->secret));

    $this->travelTo($delivery->next_attempt_at);
    app(AttemptWebhookDelivery::class)->execute($delivery->id);
    $ids = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('webhook-id')[0])->unique();
    expect($ids)->toHaveCount(1)->and($delivery->fresh()->attempts)->toBe(2);
});

it('counts a delivery that exhausts its retries as one failure of the endpoint', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 503)]);
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['attempts' => 6, 'next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($delivery->fresh()->status->value)->toBe('failed')
        ->and($this->webhook->fresh()->failure_count)->toBe(1)
        ->and($this->webhook->fresh()->last_failure_at)->not->toBeNull()
        ->and($this->webhook->fresh()->status->value)->toBe('active');
});

it('marks the endpoint failed and tells the owner and admins after ten failures in a row', function () {
    Notification::fake();
    Http::fake(['hooks.example.com/*' => fn () => throw new ConnectionException('Connection refused')]);
    $admin = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'admin']);
    $this->webhook->forceFill(['failure_count' => 9])->save();
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['attempts' => 6, 'next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($this->webhook->fresh()->status->value)->toBe('failed')
        ->and($delivery->fresh()->last_error)->toBe('Could not connect to the endpoint.');
    Notification::assertSentTo([$this->owner->user, $admin->user], WebhookEndpointFailedNotification::class);
});

it('resets the failure count after a successful delivery', function () {
    Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
    $this->webhook->forceFill(['failure_count' => 4])->save();
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($this->webhook->fresh()->failure_count)->toBe(0)
        ->and($delivery->fresh()->delivered_at)->not->toBeNull();
});

it('disables the endpoint when the receiver answers 410 Gone', function () {
    Queue::fake([DeliverWebhookJob::class]);
    Http::fake(['hooks.example.com/*' => Http::response('', 410)]);
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($this->webhook->fresh()->status->value)->toBe('disabled')
        ->and($delivery->fresh()->status->value)->toBe('failed');
    Queue::assertNothingPushed();
});

it('treats a redirect as a failure and never follows it', function () {
    Queue::fake([DeliverWebhookJob::class]);
    Http::fake(['hooks.example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data'])]);
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    Http::assertSentCount(1);
    expect($delivery->fresh()->last_response_status)->toBe(302);
});

it('re-checks DNS before every attempt and refuses a host that now points inside the network', function () {
    Http::fake();
    $this->resolver->addresses['hooks.example.com'] = ['127.0.0.1'];
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    Http::assertNothingSent();
    expect($delivery->fresh()->attempts)->toBe(1)
        ->and($delivery->fresh()->last_error)->toBe('The endpoint address is not allowed.');
});

it('lists recent deliveries and redelivers a failed one with the same event ID', function () {
    Queue::fake([DeliverWebhookJob::class]);
    $failed = WebhookDelivery::factory()->for($this->webhook)->create(['status' => 'failed', 'attempts' => 7, 'last_response_status' => 500]);
    $succeeded = WebhookDelivery::factory()->for($this->webhook)->create(['status' => 'succeeded', 'attempts' => 1]);
    $base = "/api/v1/workspaces/{$this->owner->workspace_id}/webhooks/{$this->webhook->id}/deliveries";

    $this->actingAs($this->owner->user)->getJson($base)
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 2)
        ->assertJsonStructure(['data' => ['deliveries' => [['id', 'event_id', 'event_type', 'status', 'attempts', 'last_response_status', 'last_error', 'created_at', 'delivered_at']]]])
        ->assertJsonMissingPath('data.deliveries.0.payload');

    $this->actingAs($this->owner->user)->postJson("{$base}/{$failed->id}/redeliver")
        ->assertAccepted()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.event_id', $failed->event_id);
    $this->actingAs($this->owner->user)->postJson("{$base}/{$succeeded->id}/redeliver")->assertConflict();

    expect($failed->fresh()->attempts)->toBe(0);
    Queue::assertPushed(DeliverWebhookJob::class, fn (DeliverWebhookJob $job): bool => $job->deliveryId === $failed->id);
});

it('waits at least as long as the receiver asks with Retry-After', function (string $retryAfter, int $expectedSeconds) {
    Queue::fake([DeliverWebhookJob::class]);
    Http::fake(['hooks.example.com/*' => Http::response('', 503, ['Retry-After' => $retryAfter])]);
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($delivery->fresh()->next_attempt_at->diffInSeconds(now(), true))->toBe((float) $expectedSeconds);
})->with([
    'seconds' => ['600', 600],
    'HTTP date' => [fn () => now()->addMinutes(20)->toRfc7231String(), 1200],
    'capped at one day' => ['999999', 86400],
]);

it('keeps its own backoff when Retry-After asks for less or is unreadable', function (string $retryAfter) {
    Queue::fake([DeliverWebhookJob::class]);
    Http::fake(['hooks.example.com/*' => Http::response('', 429, ['Retry-After' => $retryAfter])]);
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now()]);

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    expect($delivery->fresh()->next_attempt_at->between(now()->addSeconds(60), now()->addSeconds(66)))->toBeTrue();
})->with(['shorter' => ['5'], 'garbage' => ['soon'], 'in the past' => [fn () => now()->subHour()->toRfc7231String()]]);

it('sends no webhooks while the workspace owner has no access', function () {
    Http::fake();
    $this->owner->user->forceFill(['trial_ends_at' => now()->subDay()])->save();

    ConnectionNeedsReconnect::dispatch($this->account->official->socialConnection);

    expect(WebhookDelivery::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('stops pending deliveries without counting a failure once access has ended', function () {
    Http::fake();
    $delivery = WebhookDelivery::factory()->for($this->webhook)->create(['next_attempt_at' => now(), 'attempts' => 2]);
    $this->owner->user->forceFill(['trial_ends_at' => now()->subDay()])->save();

    app(AttemptWebhookDelivery::class)->execute($delivery->id);

    Http::assertNothingSent();
    expect($delivery->fresh()->status->value)->toBe('failed')
        ->and($delivery->fresh()->last_error)->toBe('The workspace subscription has ended.')
        ->and($this->webhook->fresh()->failure_count)->toBe(0);
});
