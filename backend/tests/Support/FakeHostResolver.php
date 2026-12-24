<?php

namespace Tests\Support;

use App\Modules\Webhooks\Contracts\ResolvesHostnames;

/** Resolves hostnames from a fixed table, so tests never touch real DNS. */
final class FakeHostResolver implements ResolvesHostnames
{
    /** @param array<string, list<string>> $addresses */
    public function __construct(public array $addresses = ['hooks.example.com' => ['93.184.216.34']]) {}

    public static function install(array $addresses = ['hooks.example.com' => ['93.184.216.34']]): self
    {
        $resolver = new self($addresses);
        app()->instance(ResolvesHostnames::class, $resolver);

        return $resolver;
    }

    public function resolve(string $host): array
    {
        return $this->addresses[$host] ?? [];
    }
}
