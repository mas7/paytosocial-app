<?php

namespace App\Modules\Webhooks\Contracts;

interface ResolvesHostnames
{
    /** @return list<string> every IPv4 and IPv6 address the host resolves to */
    public function resolve(string $host): array;
}
