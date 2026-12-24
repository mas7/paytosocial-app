<?php

namespace App\Modules\Publishing\Data;

final class PostPayloadRules
{
    /** @return array<string, mixed> */
    public static function create(): array
    {
        return [
            'content' => ['required', 'string', 'min:1', 'max:10000'],
            'targets' => ['required', 'array', 'min:1', 'max:50'],
            'targets.*' => ['required', 'array:channel_id,platform_settings'],
            'targets.*.channel_id' => ['required', 'uuid', 'distinct'],
            'targets.*.platform_settings' => ['sometimes', 'array'],
            'media_urls' => ['sometimes', 'array', 'max:10'],
            'media_urls.*' => ['string', 'url', 'max:2048'],
            'scheduled_for' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** @return array<string, mixed> */
    public static function update(): array
    {
        return [
            'content' => ['sometimes', 'string', 'min:1', 'max:10000'],
            'targets' => ['sometimes', 'array', 'min:1', 'max:50'],
            'targets.*' => ['required', 'array:channel_id,platform_settings'],
            'targets.*.channel_id' => ['required', 'uuid', 'distinct'],
            'targets.*.platform_settings' => ['sometimes', 'array'],
            'media_urls' => ['sometimes', 'array', 'max:10'],
            'media_urls.*' => ['string', 'url', 'max:2048'],
            'scheduled_for' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** @return array<string, mixed> */
    public static function bulkUpdate(): array
    {
        return [
            'post_ids' => ['required', 'array', 'min:1', 'max:100', 'distinct'],
            'post_ids.*' => ['uuid'],
            'updates' => ['required', 'array', 'min:1'],
            'updates.status' => ['sometimes', 'in:draft,scheduled'],
            'updates.scheduled_for' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** @return array<string, mixed> */
    public static function bulkDelete(): array
    {
        return [
            'post_ids' => ['required', 'array', 'min:1', 'max:100', 'distinct'],
            'post_ids.*' => ['uuid'],
        ];
    }
}
