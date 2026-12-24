<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\SocialAccounts\Actions\SetPlatformEnabled;
use App\Modules\SocialAccounts\Http\Requests\ManagePlatformsRequest;
use App\Modules\SocialAccounts\Queries\ListPlatformSwitches;
use Illuminate\Http\JsonResponse;

class PlatformSwitchController extends Controller
{
    public function index(ManagePlatformsRequest $request, ListPlatformSwitches $switches): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => ['platforms' => $switches->execute()]]);
    }

    public function update(ManagePlatformsRequest $request, SetPlatformEnabled $setEnabled): JsonResponse
    {
        $setting = $setEnabled->execute($request->actor(), $request->platform(), $request->enabled(), $request->requestId());

        return ApiResponse::json($request, ['success' => true, 'data' => ['platform' => $setting->platform, 'enabled' => $setting->enabled]]);
    }
}
