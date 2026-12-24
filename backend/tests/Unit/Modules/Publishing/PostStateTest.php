<?php

use App\Exceptions\DomainException;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Models\Post;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('moves a draft to scheduled only when the lead time is met', function () {
    $post = Post::make([
        'id' => fake()->uuid(),
        'user_id' => fake()->uuid(),
        'workspace_id' => fake()->uuid(),
        'content' => 'Launch day',
        'status' => PostStatus::Draft,
    ]);

    $post->schedule(CarbonImmutable::now()->addMinutes(6));

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->scheduled_for)->not->toBeNull();
});

it('keeps publishing and published posts immutable while failed posts remain retryable', function () {
    $publishing = Post::make(['status' => PostStatus::Publishing, 'content' => 'copy']);
    $published = Post::make(['status' => PostStatus::Published, 'content' => 'copy']);
    $partial = Post::make(['status' => PostStatus::PartiallyPublished, 'content' => 'copy']);
    $failed = Post::make(['status' => PostStatus::Failed, 'content' => 'copy']);

    expect(fn () => $publishing->updateContent('new'))->toThrow(DomainException::class)
        ->and(fn () => $published->updateContent('new'))->toThrow(DomainException::class)
        ->and(fn () => $partial->updateContent('new'))->toThrow(DomainException::class)
        ->and($failed->canBeRetried())->toBeTrue();
});

it('does not allow scheduling an already scheduled post', function () {
    $post = Post::make(['status' => PostStatus::Scheduled, 'content' => 'copy']);

    expect(fn () => $post->schedule(CarbonImmutable::now()->addMinutes(6)))->toThrow(DomainException::class);
});
