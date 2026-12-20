<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Core\Request;
use Handlr\Core\RequestFactory;

function requestFrom(string $remote, ?string $forwardedFor, int $hops): Request
{
    $headers = $forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor];

    return new Request([], [], '', ['REMOTE_ADDR' => $remote], $headers, [], $hops);
}

it('is REMOTE_ADDR when no proxies are trusted, whatever X-Forwarded-For says', function () {
    expect(requestFrom('203.0.113.9', '6.6.6.6', 0)->clientIp())->toBe('203.0.113.9');
});

it('takes the entry the outermost trusted proxy appended', function (string $xff, int $hops, string $ip) {
    expect(requestFrom('10.0.0.5', $xff, $hops)->clientIp())->toBe($ip);
})->with([
    'CloudFront: the last entry' => ['198.51.100.7', 1, '198.51.100.7'],
    'CloudFront, client forged one in front' => ['6.6.6.6, 198.51.100.7', 1, '198.51.100.7'],
    'CloudFront then a load balancer' => ['6.6.6.6, 198.51.100.7, 130.176.1.1', 2, '198.51.100.7'],
    'spaces and IPv6' => [' 2001:db8::1 ,130.176.1.1 ', 2, '2001:db8::1'],
]);

it('falls back to REMOTE_ADDR when the request skipped a proxy', function () {
    expect(requestFrom('192.0.2.44', null, 1)->clientIp())->toBe('192.0.2.44');
    expect(requestFrom('192.0.2.44', '198.51.100.7', 2)->clientIp())->toBe('192.0.2.44');
});

it('is null when the address it lands on is not an IP', function () {
    expect(requestFrom('10.0.0.5', 'unknown', 1)->clientIp())->toBeNull();
    expect((new Request([], [], '', [], []))->clientIp())->toBeNull();
    expect(requestFrom('not-an-ip', null, 0)->clientIp())->toBeNull();
});

it('refuses a negative hop count', function () {
    expect(fn() => requestFrom('10.0.0.5', null, -1))->toThrow(InvalidArgumentException::class);
});

it('reads app.trusted_proxy_hops, accepting digits from the env and failing loudly on anything else', function () {
    $factory = fn(mixed $hops) => new RequestFactory(new Config(new Dot(['app' => ['trusted_proxy_hops' => $hops]])));

    expect((new RequestFactory(new Config(new Dot([]))))->trustedProxyHops())->toBe(0);
    expect($factory(2)->trustedProxyHops())->toBe(2);
    expect($factory('1')->trustedProxyHops())->toBe(1);
    expect(fn() => $factory('one')->trustedProxyHops())->toThrow(InvalidArgumentException::class, 'trusted_proxy_hops');
    expect(fn() => $factory(-1)->trustedProxyHops())->toThrow(InvalidArgumentException::class);
    expect(fn() => $factory(true)->trustedProxyHops())->toThrow(InvalidArgumentException::class);
});
