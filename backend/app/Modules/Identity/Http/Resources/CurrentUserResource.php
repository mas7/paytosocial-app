<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class CurrentUserResource extends JsonResource
{
    /**
     * @return array{id: string, email: string, name: string|null, image: string|null, emailVerified: bool, platform_permissions: array<int, mixed>, impersonator: array{id: string, name: string|null, email: string}|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->getKey(),
            'email' => $this->email,
            'name' => $this->name,
            'image' => $this->image,
            'emailVerified' => $this->hasVerifiedEmail(),
            // Staff tools in the dashboard are shown from these; the API still checks every request.
            'platform_permissions' => $this->getAllPermissions()
                ->pluck('name')
                ->intersect(array_column(InternalPermission::cases(), 'value'))
                ->sort()
                ->values()
                ->all(),
            // Set while a platform admin is signed in as this user; the dashboard shows a banner.
            'impersonator' => $this->impersonator($request),
        ];
    }

    /** @return array{id: string, name: string|null, email: string}|null */
    private function impersonator(Request $request): ?array
    {
        $impersonator = $request->hasSession()
            ? app(SessionImpersonator::class)->execute($request->session())
            : null;

        return $impersonator === null ? null : [
            'id' => (string) $impersonator->getKey(),
            'name' => $impersonator->name,
            'email' => $impersonator->email,
        ];
    }
}
