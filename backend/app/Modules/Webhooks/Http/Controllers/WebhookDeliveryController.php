<?php

namespace App\Modules\Webhooks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Webhooks\Actions\RedeliverWebhook;
use App\Modules\Webhooks\Http\Requests\ManageWebhooksRequest;
use App\Modules\Webhooks\Http\Resources\WebhookDeliveryResource;
use App\Modules\Webhooks\Queries\ListWebhookDeliveries;
use Illuminate\Http\JsonResponse;

class WebhookDeliveryController extends Controller
{
    public function index(ManageWebhooksRequest $request, ListWebhookDeliveries $list): JsonResponse
    {
        $page = $list->execute($request->workspace(), (string) $request->route('webhook'), $request->limit());

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'deliveries' => WebhookDeliveryResource::collection($page->items())->resolve($request),
            'pagination' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'limit' => $page->perPage(),
                'total_pages' => $page->lastPage(),
                'has_next_page' => $page->hasMorePages(),
                'has_previous_page' => $page->currentPage() > 1,
            ],
        ]]);
    }

    public function redeliver(ManageWebhooksRequest $request, RedeliverWebhook $redeliver): JsonResponse
    {
        $delivery = $redeliver->execute($request->workspace(), (string) $request->route('webhook'), (string) $request->route('delivery'));

        return ApiResponse::json($request, ['success' => true, 'data' => (new WebhookDeliveryResource($delivery))->resolve($request)], 202);
    }
}
