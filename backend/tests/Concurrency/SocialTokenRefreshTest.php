<?php

use App\Modules\SocialAccounts\Actions\RefreshConnectionToken;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

it('refreshes under a connection row lock and persists the provider result', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $connection = SocialConnection::factory()->create([
        'workspace_id' => $member->workspace_id,
        'provider' => 'x',
        'refresh_token' => 'refresh-secret',
        'access_token_expires_at' => now()->subMinute(),
    ]);
    $provider = new class implements RefreshesSocialTokens
    {
        public int $calls = 0;

        public function refresh(TokenSet $tokens): TokenSet
        {
            $this->calls++;

            return new TokenSet('access-'.$this->calls, 'refresh-'.$this->calls, CarbonImmutable::now()->addHour(), null);
        }
    };
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(
        refreshProviders: ['twitter' => $provider],
    ));

    app(RefreshConnectionToken::class)->execute($member->workspace, $connection->id);
    app(RefreshConnectionToken::class)->execute($member->workspace, $connection->id);

    expect($provider->calls)->toBe(1)
        ->and($connection->fresh()->access_token)->toBe('access-1')
        ->and($connection->fresh()->refresh_token)->toBe('refresh-1');
});
