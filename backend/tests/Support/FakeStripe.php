<?php

namespace Tests\Support;

use Closure;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stripe HTTP fake for stripe-php: records every request and answers from
 * registered handlers, so tests never reach the network.
 */
final class FakeStripe implements ClientInterface
{
    /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
    public array $requests = [];

    /** @var array<string, Closure(array<string, mixed>): array<string, mixed>> */
    private array $handlers = [];

    public static function install(): self
    {
        config(['cashier.secret' => 'sk_test_fake', 'cashier.key' => 'pk_test_fake']);

        $fake = new self;
        ApiRequestor::setHttpClient($fake);

        return $fake;
    }

    public static function uninstall(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    /** @param Closure(array<string, mixed>): array<string, mixed>|array<string, mixed> $response */
    public function on(string $method, string $path, Closure|array $response): self
    {
        $this->handlers[strtoupper($method).' '.$path] = $response instanceof Closure
            ? $response
            : fn (): array => $response;

        return $this;
    }

    /** @return list<array{method: string, path: string, params: array<string, mixed>}> */
    public function sent(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->requests,
            fn (array $request): bool => $request['method'] === strtoupper($method) && $request['path'] === $path,
        ));
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $method = strtoupper($method);
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        parse_str((string) parse_url($absUrl, PHP_URL_QUERY), $query);
        $params = array_merge($query, is_array($params) ? $params : []);

        $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params];

        $handler = $this->handlers[$method.' '.$path]
            ?? throw new RuntimeException("Unexpected Stripe request: {$method} {$path}");

        return [json_encode($handler($params), JSON_THROW_ON_ERROR), 200, []];
    }
}
