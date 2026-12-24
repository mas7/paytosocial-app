<?php

namespace Database\Factories;

use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A channel reached through a login: every channel gets a channel_official
 * row and its own connection in the same workspace. Use connected() to
 * change the connection or the channel_official row, or viaConnection() to
 * share a connection between channels.
 *
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    protected $model = Channel::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'platform' => SocialPlatform::Instagram,
            'kind' => fn (array $attributes): ChannelKind => self::defaultKind(SocialPlatform::from(self::platformValue($attributes['platform']))),
            'name' => fake()->name(),
            'handle' => fake()->userName(),
            'avatar_url' => null,
            'status' => ChannelStatus::Active,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Channel $channel): void {
            $connection = SocialConnection::factory()->create([
                'workspace_id' => $channel->workspace_id,
                'provider' => ConnectionProvider::forPlatform($channel->platform) ?? ConnectionProvider::FacebookLogin,
            ]);

            ChannelOfficial::query()->create([
                'channel_id' => $channel->id,
                'connection_id' => $connection->id,
                'workspace_id' => $channel->workspace_id,
                'platform' => $channel->platform,
                'external_id' => fake()->unique()->numerify('##########'),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $connection  attributes for the channel's connection
     * @param  array<string, mixed>  $official  attributes for its channel_official row, such as its own access_token
     */
    public function connected(array $connection = [], array $official = []): static
    {
        return $this->afterCreating(function (Channel $channel) use ($connection, $official): void {
            $row = ChannelOfficial::query()->findOrFail($channel->id);

            if ($official !== []) {
                $row->update($official);
            }

            if ($connection !== []) {
                SocialConnection::query()->findOrFail($row->connection_id)->update($connection);
            }
        });
    }

    /** @param  array<string, mixed>  $official */
    public function viaConnection(SocialConnection $connection, array $official = []): static
    {
        return $this->afterCreating(function (Channel $channel) use ($connection, $official): void {
            $row = ChannelOfficial::query()->findOrFail($channel->id);
            $placeholder = $row->connection_id;

            $row->update(['connection_id' => $connection->id, ...$official]);
            SocialConnection::query()->whereKey($placeholder)->delete();
        });
    }

    private static function platformValue(mixed $platform): string
    {
        return $platform instanceof SocialPlatform ? $platform->value : (string) $platform;
    }

    private static function defaultKind(SocialPlatform $platform): ChannelKind
    {
        return match ($platform) {
            SocialPlatform::Facebook => ChannelKind::Page,
            SocialPlatform::Instagram => ChannelKind::BusinessAccount,
            SocialPlatform::YouTube => ChannelKind::Channel,
            default => ChannelKind::Profile,
        };
    }
}
