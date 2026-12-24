<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Actions\RecordInternalAudit;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Switches a social platform on or off for every workspace, and audits who did it. */
class SetPlatformEnabled
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private RecordInternalAudit $audit,
    ) {}

    public function execute(User $actor, SocialPlatform $platform, bool $enabled, ?string $requestId): PlatformSetting
    {
        $capabilities = $this->platforms->get($platform);
        if ($enabled && ! ($capabilities->supportsOAuth && $capabilities->supportsPublishing)) {
            throw ValidationException::withMessages(['enabled' => ["{$capabilities->name} isn't available yet."]]);
        }

        return DB::transaction(function () use ($actor, $platform, $enabled, $requestId): PlatformSetting {
            $setting = PlatformSetting::query()->lockForUpdate()->find($platform->value);
            $wasEnabled = $setting === null || $setting->enabled;

            $setting = PlatformSetting::query()->updateOrCreate(
                ['platform' => $platform->value],
                ['enabled' => $enabled, 'updated_by' => $actor->id],
            );

            $this->audit->execute($actor, InternalPermission::PlatformSettingsManage, 'social_platform', $platform->value, $requestId, ['enabled' => $wasEnabled], ['enabled' => $enabled]);

            return $setting;
        });
    }
}
