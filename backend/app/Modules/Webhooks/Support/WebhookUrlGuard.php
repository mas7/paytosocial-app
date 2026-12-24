<?php

namespace App\Modules\Webhooks\Support;

use App\Modules\Webhooks\Contracts\ResolvesHostnames;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Keeps webhook requests out of internal networks (SSRF).
 *
 * A URL passes only when it is http(s) (HTTPS in production), has no
 * credentials, names a public IP or an ordinary hostname, and every address
 * the host resolves to is public. Numeric host forms such as 2130706433 or
 * 0x7f000001 are refused outright. Deliveries call check() again before
 * every attempt and pin curl to the checked address, so DNS rebinding cannot
 * redirect the request. Private addresses are only allowed outside
 * production when paytosocial.webhooks.allow_private_networks is on.
 */
class WebhookUrlGuard
{
    private const BLOCKED_RANGES = [
        ...IpUtils::PRIVATE_SUBNETS,
        '192.0.0.0/24',
        '224.0.0.0/4',
        '255.255.255.255/32',
        'ff00::/8',
        '64:ff9b::/96',
    ];

    public function __construct(private ResolvesHostnames $resolver) {}

    /** @throws InvalidArgumentException with a message safe to show the customer */
    public function check(string $url): WebhookDestination
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException('Enter a full http or https URL.');
        }

        if ($scheme !== 'https' && app()->isProduction()) {
            throw new InvalidArgumentException('Webhook URLs must use HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Remove the username and password from the URL.');
        }

        $addresses = $this->addressesFor($host);

        foreach ($addresses as $address) {
            if (! $this->isAllowed($address)) {
                throw new InvalidArgumentException('The endpoint address is not allowed.');
            }
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $pinned = str_contains($addresses[0], ':') ? "[{$addresses[0]}]" : $addresses[0];

        return new WebhookDestination(["{$host}:{$port}:{$pinned}"]);
    }

    /** @return non-empty-list<string> */
    private function addressesFor(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        if (! $this->isOrdinaryHostname($host)) {
            throw new InvalidArgumentException('The endpoint address is not allowed.');
        }

        $addresses = $this->resolver->resolve($host);

        return $addresses !== [] ? $addresses : throw new InvalidArgumentException('The endpoint hostname does not resolve.');
    }

    /** Dotted hostnames with an alphabetic top-level label; this rejects numeric IP spellings and "localhost". */
    private function isOrdinaryHostname(string $host): bool
    {
        $labels = explode('.', $host);

        return count($labels) > 1
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && preg_match('/^[a-z][a-z0-9-]*[a-z0-9]$/', end($labels)) === 1;
    }

    private function isAllowed(string $address): bool
    {
        if ($this->allowsPrivateNetworks()) {
            return true;
        }

        return filter_var($address, FILTER_VALIDATE_IP) !== false
            && ! IpUtils::checkIp($address, self::BLOCKED_RANGES);
    }

    private function allowsPrivateNetworks(): bool
    {
        return config('paytosocial.webhooks.allow_private_networks') === true && ! app()->isProduction();
    }
}
