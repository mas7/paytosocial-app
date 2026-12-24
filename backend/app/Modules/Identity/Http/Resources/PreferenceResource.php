<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\UserPreference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserPreference */
class PreferenceResource extends JsonResource
{
    /** @return array<string, bool|string> */
    public function toArray(Request $request): array
    {
        return [
            'timezone' => $this->timezone,
            'date_format' => $this->date_format,
            'email_notifications' => (bool) $this->email_notifications,
            'post_reminders' => (bool) $this->post_reminders,
            'weekly_reports' => (bool) $this->weekly_reports,
        ];
    }
}
