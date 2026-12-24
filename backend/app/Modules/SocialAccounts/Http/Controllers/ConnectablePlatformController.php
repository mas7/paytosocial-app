<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\SocialAccounts\Http\Requests\ViewChannelsRequest;
use App\Modules\SocialAccounts\Queries\ListConnectablePlatforms;
use Illuminate\Http\JsonResponse;

class ConnectablePlatformController extends Controller
{
    public function index(ViewChannelsRequest $request, ListConnectablePlatforms $platforms): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => ['platforms' => $platforms->execute()]]);
    }
}
