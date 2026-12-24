<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Notifications\Actions\MarkAllNotificationsRead;
use App\Modules\Notifications\Actions\MarkNotificationRead;
use App\Modules\Notifications\Http\Requests\ListNotificationsRequest;
use App\Modules\Notifications\Http\Resources\NotificationResource;
use App\Modules\Notifications\Queries\ListNotifications;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request, ListNotifications $list): JsonResponse
    {
        $user = $request->actor();
        $page = $list->execute($user, $request->unreadOnly(), $request->limit());

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'notifications' => NotificationResource::collection($page->items())->resolve($request),
            'pagination' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'limit' => $page->perPage(),
                'total_pages' => $page->lastPage(),
                'has_next_page' => $page->hasMorePages(),
                'has_previous_page' => $page->currentPage() > 1,
            ],
            'unread_count' => $user->unreadNotifications()->count(),
        ]]);
    }

    public function read(ListNotificationsRequest $request, string $notification, MarkNotificationRead $markRead): JsonResponse
    {
        $read = $markRead->execute($request->actor(), $notification);

        return ApiResponse::json($request, ['success' => true, 'data' => (new NotificationResource($read))->resolve($request)]);
    }

    public function readAll(ListNotificationsRequest $request, MarkAllNotificationsRead $markAllRead): JsonResponse
    {
        return ApiResponse::json($request, ['success' => true, 'data' => ['updated_count' => $markAllRead->execute($request->actor())]]);
    }
}
