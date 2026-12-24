<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Billing\Actions\CreateBillingPortal;
use App\Modules\Billing\Actions\CreateSubscriptionCheckout;
use App\Modules\Billing\Http\Requests\CreateCheckoutRequest;
use App\Modules\Billing\Http\Requests\SubscriptionRequest;
use App\Modules\Billing\Http\Resources\SubscriptionResource;
use Illuminate\Http\JsonResponse;

class SubscriptionController extends Controller
{
    public function show(SubscriptionRequest $request): SubscriptionResource
    {
        return new SubscriptionResource($request->billableUser());
    }

    public function checkout(CreateCheckoutRequest $request, CreateSubscriptionCheckout $checkout): JsonResponse
    {
        $url = $checkout->execute(
            $request->billableUser(),
            $this->billingPageUrl('?checkout=success'),
            $this->billingPageUrl('?checkout=cancelled'),
        );

        return ApiResponse::json($request, ['data' => ['url' => $url]], 201);
    }

    public function portal(SubscriptionRequest $request, CreateBillingPortal $portal): JsonResponse
    {
        $url = $portal->execute($request->billableUser(), $this->billingPageUrl());

        return ApiResponse::json($request, ['data' => ['url' => $url]]);
    }

    private function billingPageUrl(string $query = ''): string
    {
        return rtrim((string) config('paytosocial.frontend_url'), '/').'/dashboard/billing'.$query;
    }
}
