<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiResponse
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string|array<string>>  $headers
     */
    public static function json(
        Request $request,
        array $payload,
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        $requestId = self::requestId($request);

        return response()->json($payload, $status, $headers)
            ->header((string) config('paytosocial.request_id_header'), $requestId);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string|array<string>>  $headers
     */
    public static function error(
        Request $request,
        string $type,
        string $message,
        string $code,
        int $status,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        $requestId = self::requestId($request);
        $error = [
            'type' => $type,
            'message' => $message,
            'code' => $code,
            'request_id' => $requestId,
        ];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return self::json($request, ['error' => $error], $status, $headers);
    }

    private static function requestId(Request $request): string
    {
        $requestId = $request->attributes->get('request_id');

        if (! is_string($requestId)) {
            $requestId = 'req_'.Str::uuid();
            $request->attributes->set('request_id', $requestId);
        }

        return $requestId;
    }
}
