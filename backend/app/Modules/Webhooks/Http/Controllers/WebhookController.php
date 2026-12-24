<?php

namespace App\Modules\Webhooks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Webhooks\Actions\CreateWebhook;
use App\Modules\Webhooks\Actions\DeleteWebhook;
use App\Modules\Webhooks\Actions\UpdateWebhook;
use App\Modules\Webhooks\Http\Requests\ManageWebhooksRequest;
use App\Modules\Webhooks\Http\Requests\StoreWebhookRequest;
use App\Modules\Webhooks\Http\Requests\UpdateWebhookRequest;
use App\Modules\Webhooks\Http\Resources\WebhookResource;
use App\Modules\Webhooks\Models\Webhook;
use Illuminate\Http\JsonResponse;

/**
 * Serves both the dashboard routes (workspace in the path) and the API-key
 * routes (workspace from the key); the request resolves the workspace either way.
 */
class WebhookController extends Controller
{
    public function index(ManageWebhooksRequest $request): JsonResponse
    {
        $webhooks = Webhook::query()
            ->where('workspace_id', $request->workspace()->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return ApiResponse::json($request, ['success' => true, 'data' => [
            'webhooks' => WebhookResource::collection($webhooks)->resolve($request),
            'total' => $webhooks->count(),
        ]]);
    }

    /** The only response that includes the signing secret. */
    public function store(StoreWebhookRequest $request, CreateWebhook $create): JsonResponse
    {
        $webhook = $create->execute($request->workspace(), $request->string('url')->toString(), $request->events());

        return ApiResponse::json($request, ['success' => true, 'data' => [
            ...(new WebhookResource($webhook))->resolve($request),
            'secret' => $webhook->secret,
        ]], 201);
    }

    public function update(UpdateWebhookRequest $request, UpdateWebhook $update): JsonResponse
    {
        $webhook = $update->execute($request->workspace(), $this->webhookId($request), $request->changes());

        return ApiResponse::json($request, ['success' => true, 'data' => (new WebhookResource($webhook))->resolve($request)]);
    }

    public function destroy(ManageWebhooksRequest $request, DeleteWebhook $delete): JsonResponse
    {
        $delete->execute($request->workspace(), $this->webhookId($request));

        return ApiResponse::json($request, ['success' => true, 'message' => 'Webhook deleted successfully']);
    }

    private function webhookId(ManageWebhooksRequest|UpdateWebhookRequest $request): string
    {
        return (string) $request->route('webhook');
    }
}
