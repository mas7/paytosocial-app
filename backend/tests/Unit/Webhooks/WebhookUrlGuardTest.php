<?php

use App\Modules\Webhooks\Support\WebhookUrlGuard;
use Tests\Support\FakeHostResolver;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['paytosocial.webhooks.allow_private_networks' => false]);
    FakeHostResolver::install([
        'hooks.example.com' => ['93.184.216.34'],
        'v6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'],
        'internal.example.com' => ['10.0.0.5'],
        'mixed.example.com' => ['93.184.216.34', '127.0.0.1'],
        'metadata.example.com' => ['169.254.169.254'],
        'mapped.example.com' => ['::ffff:127.0.0.1'],
    ]);
});

it('accepts public HTTPS destinations and pins the connection to the checked address', function (string $url, string $pin) {
    $destination = app(WebhookUrlGuard::class)->check($url);

    expect($destination->curlResolve)->toBe([$pin]);
})->with([
    'hostname' => ['https://hooks.example.com/paytosocial', 'hooks.example.com:443:93.184.216.34'],
    'custom port' => ['https://hooks.example.com:8443/in', 'hooks.example.com:8443:93.184.216.34'],
    'IPv6 only host' => ['https://v6.example.com/in', 'v6.example.com:443:[2606:2800:220:1:248:1893:25c8:1946]'],
    'public IP literal' => ['https://93.184.216.34/in', '93.184.216.34:443:93.184.216.34'],
]);

it('refuses destinations inside private networks or in unusual forms', function (string $url) {
    expect(fn () => app(WebhookUrlGuard::class)->check($url))->toThrow(InvalidArgumentException::class);
})->with([
    'loopback literal' => ['https://127.0.0.1/hook'],
    'localhost' => ['https://localhost/hook'],
    'private literal' => ['https://192.168.1.10/hook'],
    'carrier NAT' => ['https://100.64.0.1/hook'],
    'metadata literal' => ['http://169.254.169.254/latest/meta-data'],
    'IPv6 loopback' => ['https://[::1]/hook'],
    'IPv6 unique local' => ['https://[fd00::1]/hook'],
    'IPv6 link local' => ['https://[fe80::1]/hook'],
    'IPv4-mapped IPv6' => ['https://[::ffff:7f00:1]/hook'],
    'decimal IP' => ['https://2130706433/hook'],
    'octal IP' => ['https://0177.0.0.1/hook'],
    'short IP' => ['https://127.1/hook'],
    'hex IP' => ['https://0x7f000001/hook'],
    'resolves to private' => ['https://internal.example.com/hook'],
    'resolves to metadata' => ['https://metadata.example.com/hook'],
    'resolves to mapped loopback' => ['https://mapped.example.com/hook'],
    'any private answer' => ['https://mixed.example.com/hook'],
    'does not resolve' => ['https://nowhere.example.com/hook'],
    'credentials in URL' => ['https://user:pass@hooks.example.com/hook'],
    'not http' => ['ftp://hooks.example.com/hook'],
    'no host' => ['https:///hook'],
]);

it('requires HTTPS in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app(WebhookUrlGuard::class)->check('http://hooks.example.com/hook'))->toThrow(InvalidArgumentException::class);
});

it('allows local receivers only when switched on outside production', function () {
    config(['paytosocial.webhooks.allow_private_networks' => true]);

    expect(app(WebhookUrlGuard::class)->check('http://127.0.0.1:9000/hook')->curlResolve)->toBe(['127.0.0.1:9000:127.0.0.1']);

    app()->detectEnvironment(fn (): string => 'production');
    expect(fn () => app(WebhookUrlGuard::class)->check('https://127.0.0.1:9000/hook'))->toThrow(InvalidArgumentException::class);
});
