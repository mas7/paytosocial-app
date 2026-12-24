<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\SocialAccounts\Actions\RemoveChannel;
use App\Modules\SocialAccounts\Http\Requests\ChannelOptionsRequest;
use App\Modules\SocialAccounts\Http\Requests\ListChannelsRequest;
use App\Modules\SocialAccounts\Http\Requests\RemoveChannelRequest;
use App\Modules\SocialAccounts\Http\Resources\ChannelResource;
use App\Modules\SocialAccounts\Queries\ListChannelOptions;
use App\Modules\SocialAccounts\Queries\ListChannels;
use Illuminate\Http\JsonResponse;

/** Serves the dashboard list (workspace in the path), the API-key list (workspace from the key), and a channel's per-post options for the composer. */
class ChannelController extends Controller
{
    public function index(ListChannelsRequest $request, ListChannels $list): JsonResponse
    {
        $channels = $list->execute($request->workspace());

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'channels' => ChannelResource::collection($channels)->resolve($request),
            'total' => $channels->count(),
            'unhealthy_scheduled_posts' => $list->unhealthyScheduledPosts($request->workspace()),
        ]]);
    }

    public function options(ChannelOptionsRequest $request, ListChannelOptions $list): JsonResponse
    {
        $options = $list->execute($request->workspace(), $request->channelId(), $request->optionName(), $request->params());

        return ApiResponse::json($request, ['success' => true, 'data' => $options->toArray()]);
    }

    public function destroy(RemoveChannelRequest $request, RemoveChannel $remove): JsonResponse
    {
        $cancelledPosts = $remove->execute($request->workspace(), $request->channelId());

        return ApiResponse::json($request, ['success' => true, 'message' => 'Channel removed', 'data' => ['cancelled_posts' => $cancelledPosts]]);
    }
}
