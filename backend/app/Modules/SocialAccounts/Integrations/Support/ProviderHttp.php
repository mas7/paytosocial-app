<?php

namespace App\Modules\SocialAccounts\Integrations\Support;

use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class ProviderHttp
{
    /** The fields providers use to explain an error; anything else in the body is left out of the log. */
    private const ERROR_FIELDS = ['error', 'error_description', 'error_code', 'error_subcode', 'error_user_msg', 'code', 'type', 'title', 'detail', 'message', 'reason', 'required_enrollment'];

    /** @param array<string, mixed> $data @param array<string, string> $headers */
    public static function postForm(string $url, array $data, array $headers = [], int $timeout = 15): array
    {
        return self::json(self::postFormResponse($url, $data, $headers, $timeout));
    }

    /** @param array<string, mixed> $data @param array<string, string> $headers */
    public static function postFormResponse(string $url, array $data, array $headers = [], int $timeout = 15): Response
    {
        try {
            return Http::timeout($timeout)
                ->withHeaders($headers)
                ->asForm()
                ->post($url, $data);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }
    }

    /** @param array<string, string> $headers */
    public static function get(string $url, array $headers = []): array
    {
        return self::json(self::getResponse($url, $headers));
    }

    /** @param array<string, string> $headers */
    public static function getResponse(string $url, array $headers = []): Response
    {
        try {
            return Http::timeout(15)
                ->withHeaders($headers)
                ->get($url);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }
    }

    /** @param array<string, mixed> $data @param array<string, string> $headers */
    public static function postJson(string $url, array $data, array $headers = []): array
    {
        return self::json(self::postJsonResponse($url, $data, $headers));
    }

    /**
     * An empty $data is sent as the JSON object {}: PHP's [] encodes as an array, which
     * providers such as TikTok refuse ("The request parameter type is incorrect").
     *
     * @param  array<string, mixed>  $data  @param array<string, string> $headers
     */
    public static function postJsonResponse(string $url, array $data, array $headers = []): Response
    {
        try {
            $request = Http::timeout(15)->withHeaders($headers);

            return $data === []
                ? $request->withBody('{}', 'application/json')->post($url)
                : $request->post($url, $data);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }
    }

    /** @param array<string, string> $headers */
    public static function put(string $url, string $body, array $headers = []): array
    {
        try {
            $response = Http::timeout(15)
                ->withHeaders($headers)
                ->withBody($body, $headers['Content-Type'] ?? 'application/octet-stream')
                ->put($url);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }

        return self::json($response);
    }

    /**
     * Sends one chunk of a media upload. Uploads get a longer timeout than API
     * calls, and redirects are not followed because resumable uploads answer
     * 308 for "send the next chunk".
     *
     * @param  array<string, string>  $headers
     */
    public static function upload(string $method, string $url, string $body, array $headers = []): Response
    {
        try {
            return Http::timeout(120)
                ->withoutRedirecting()
                ->withHeaders($headers)
                ->withBody($body, $headers['Content-Type'] ?? 'application/octet-stream')
                ->send($method, $url);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }
    }

    /** @return array<string, mixed> */
    public static function json(Response $response): array
    {
        self::ensureSuccessful($response);

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new InvalidPlatformPayload;
        }

        return $payload;
    }

    public static function ensureSuccessful(Response $response): void
    {
        if ($response->failed()) {
            self::logFailure($response);
            self::throwForStatus($response->status());
        }
    }

    public static function header(Response $response, string $name): ?string
    {
        $value = $response->header($name);

        return $value !== '' ? $value : null;
    }

    /**
     * Records what the provider said about a failed call, so a failed connect or publish can be
     * diagnosed from the logs. Request bodies, headers and query strings (which carry codes,
     * secrets and tokens) are never logged.
     */
    private static function logFailure(Response $response): void
    {
        $uri = $response->effectiveUri();

        Log::warning('Social platform request failed.', [
            'provider' => $uri?->getHost(),
            'path' => $uri?->getPath(),
            'status' => $response->status(),
            'provider_error' => self::providerError($response),
        ]);
    }

    /** @return array<string, scalar> */
    private static function providerError(Response $response): array
    {
        $payload = $response->json();
        if (! is_array($payload)) {
            return ['body' => Str::limit(trim(strip_tags($response->body())), 200)];
        }

        $source = match (true) {
            is_array($payload['error'] ?? null) => $payload['error'],
            is_array($payload['errors'][0] ?? null) => $payload['errors'][0],
            default => $payload,
        };

        $fields = [];
        foreach (array_intersect_key($source, array_flip(self::ERROR_FIELDS)) as $key => $value) {
            if (is_scalar($value)) {
                // The log redactor masks a `code` key as an OAuth authorization code; a provider's error code is not one.
                $fields[$key === 'code' ? 'provider_code' : $key] = is_string($value) ? Str::limit($value, 300) : $value;
            }
        }

        return $fields;
    }

    private static function throwForStatus(int $status): never
    {
        if ($status === 401) {
            throw new AuthenticationExpired;
        }

        if ($status === 429) {
            throw new RateLimited;
        }

        if ($status === 408 || $status === 425 || $status >= 500) {
            throw new TemporaryPlatformFailure;
        }

        throw new PermanentPlatformFailure;
    }
}
