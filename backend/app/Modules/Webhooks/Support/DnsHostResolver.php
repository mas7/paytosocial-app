<?php

namespace App\Modules\Webhooks\Support;

use App\Modules\Webhooks\Contracts\ResolvesHostnames;

final class DnsHostResolver implements ResolvesHostnames
{
    public function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        )));
    }
}
