<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Actions\UpdatePreferences;
use App\Modules\Identity\Http\Requests\UpdatePreferencesRequest;
use App\Modules\Identity\Http\Resources\PreferenceResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $preferences = UserPreference::find($user->id) ?? new UserPreference([
            'timezone' => 'UTC',
            'date_format' => 'MM/DD/YYYY',
            'email_notifications' => true,
            'post_reminders' => true,
            'weekly_reports' => false,
        ]);

        return ApiResponse::json($request, (new PreferenceResource($preferences))->resolve($request));
    }

    public function update(UpdatePreferencesRequest $request, UpdatePreferences $update): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $preferences = $update->execute($user, $request->validated());

        return ApiResponse::json($request, (new PreferenceResource($preferences))->resolve($request));
    }
}
