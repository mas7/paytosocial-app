<?php

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$type, $message, $code, $status, $details] = $this->describe($exception);
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        return ApiResponse::error($request, $type, $message, $code, $status, $details, $headers);
    }

    /**
     * The public error for an exception; unexpected ones never reveal their message.
     *
     * @return array{string, string, string, int, array<string, mixed>}
     */
    public function describe(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof ValidationException => [
                'validation_error',
                $exception->getMessage(),
                'VALIDATION_FAILED',
                422,
                ['errors' => $exception->errors()],
            ],
            $exception instanceof AuthenticationException => [
                'authentication_error', 'Unauthenticated.', 'UNAUTHENTICATED', 401, [],
            ],
            $exception instanceof DomainException => [
                $exception->errorType,
                $exception->getMessage(),
                $exception->errorCode,
                $exception->status,
                [],
            ],
            $exception instanceof AuthorizationException,
            $exception instanceof AccessDeniedHttpException => [
                'authorization_error', 'This action is forbidden.', 'FORBIDDEN', 403, [],
            ],
            $exception instanceof ModelNotFoundException,
            $exception instanceof NotFoundHttpException => [
                'not_found_error', 'Resource not found.', 'NOT_FOUND', 404, [],
            ],
            $exception instanceof ConflictHttpException => [
                'conflict_error', 'The request conflicts with the current resource state.', 'CONFLICT', 409, [],
            ],
            $exception instanceof TooManyRequestsHttpException => [
                'rate_limit_error', 'Too many requests.', 'RATE_LIMIT_EXCEEDED', 429, [],
            ],
            $exception instanceof HttpExceptionInterface => $this->httpError($exception),
            default => [
                'server_error',
                'An unexpected error occurred. Please try again later.',
                'INTERNAL_ERROR',
                500,
                [],
            ],
        };
    }

    /**
     * @return array{string, string, string, int, array<string, mixed>}
     */
    private function httpError(HttpExceptionInterface $exception): array
    {
        $status = $exception->getStatusCode();

        $type = match ($status) {
            401 => 'authentication_error',
            402 => 'billing_error',
            403 => 'authorization_error',
            404 => 'not_found_error',
            409 => 'conflict_error',
            429 => 'rate_limit_error',
            default => $status >= 500 ? 'server_error' : 'validation_error',
        };

        $code = match ($status) {
            401 => 'UNAUTHENTICATED',
            402 => 'SUBSCRIPTION_REQUIRED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'CONFLICT',
            422 => 'VALIDATION_FAILED',
            429 => 'RATE_LIMIT_EXCEEDED',
            default => $status >= 500 ? 'INTERNAL_ERROR' : 'HTTP_ERROR',
        };

        $message = $status >= 500
            ? 'An unexpected error occurred. Please try again later.'
            : ($exception->getMessage() ?: 'The request could not be completed.');

        return [$type, $message, $code, $status, []];
    }
}
