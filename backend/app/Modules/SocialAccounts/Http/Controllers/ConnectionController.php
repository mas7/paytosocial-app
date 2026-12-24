<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\SocialAccounts\Actions\AddChannels;
use App\Modules\SocialAccounts\Actions\RefreshConnectionToken;
use App\Modules\SocialAccounts\Actions\RemoveConnection;
use App\Modules\SocialAccounts\Actions\SyncConnectionChannels;
use App\Modules\SocialAccounts\Http\Requests\AddChannelsRequest;
use App\Modules\SocialAccounts\Http\Requests\ConnectionRequest;
use App\Modules\SocialAccounts\Http\Requests\ListDestinationsRequest;
use App\Modules\SocialAccounts\Http\Requests\ViewChannelsRequest;
use App\Modules\SocialAccounts\Http\Resources\ChannelResource;
use App\Modules\SocialAccounts\Http\Resources\ConnectionResource;
use App\Modules\SocialAccounts\Queries\ListConnections;
use Illuminate\Http\JsonResponse;

/** A workspace's logins, the pick screen's destination list, adding the picked ones as channels, token refresh, and removing a login. */
class ConnectionController extends Controller
{
    public function index(ViewChannelsRequest $request, ListConnections $list): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => [
            'connections' => ConnectionResource::collection($list->execute($request->workspace()))->resolve($request),
        ]]);
    }

    /** Opening the pick screen also re-syncs the login's channels on that platform from the same listing. */
    public function destinations(ListDestinationsRequest $request, SyncConnectionChannels $sync): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => [
            'destinations' => $sync->forPickScreen($request->connection(), $request->platform()),
        ]]);
    }

    public function addChannels(AddChannelsRequest $request, AddChannels $add): JsonResponse
    {
        $channels = $add->execute($request->workspace(), $request->connection()->id, $request->platform(), $request->externalIds());

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'channels' => ChannelResource::collection(collect($channels)->each->load('official.socialConnection'))->resolve($request),
        ]], 201);
    }

    public function refresh(ConnectionRequest $request, RefreshConnectionToken $refresh): JsonResponse
    {
        $connection = $refresh->execute($request->workspace(), $request->connection()->id);

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'connection' => (new ConnectionResource($connection))->resolve($request),
        ]]);
    }

    public function destroy(ConnectionRequest $request, RemoveConnection $remove): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => $remove->execute($request->workspace(), $request->connection()->id)]);
    }
}
