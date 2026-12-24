<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Data\PlatformCapabilities;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\PlatformSetting;

/** Every platform with its staff switch, and whether PayToSocial has built it (`available`). */
class ListPlatformSwitches
{
    public function __construct(private SocialPlatformRegistry $platforms) {}

    /** @return list<array{platform: string, name: string, enabled: bool, available: bool, updated_at: string|null}> */
    public function execute(): array
    {
        $settings = PlatformSetting::query()->get()->keyBy('platform');

        return array_map(function (PlatformCapabilities $capabilities) use ($settings): array {
            $setting = $settings->get($capabilities->platform->value);

            return [
                'platform' => $capabilities->platform->value,
                'name' => $capabilities->name,
                'enabled' => $setting === null || $setting->enabled,
                'available' => $capabilities->supportsOAuth && $capabilities->supportsPublishing,
                'updated_at' => $setting?->updated_at?->toIso8601String(),
            ];
        }, $this->platforms->all());
    }
}
