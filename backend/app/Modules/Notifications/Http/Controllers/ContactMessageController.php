<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\Notifications\Actions\SendContactMessage;
use App\Modules\Notifications\Http\Requests\ContactMessageRequest;
use Illuminate\Http\JsonResponse;

class ContactMessageController extends Controller
{
    public function store(ContactMessageRequest $request, SendContactMessage $send): JsonResponse
    {
        $send->execute($request->message());

        return ApiResponse::json($request, ['success' => true], 202);
    }
}
