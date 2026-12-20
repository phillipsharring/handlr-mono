<?php

declare(strict_types=1);

namespace Handlr\Core;

use Handlr\Config\Config;
use InvalidArgumentException;

/**
 * Builds the Request for this PHP request from the superglobals.
 *
 * The one place `$_GET`, `$_POST`, `$_SERVER`, `$_COOKIE` and the body are read.
 * It also applies `app.trusted_proxy_hops` (default 0), the number of proxies
 * in front of the app, which {@see Request::clientIp()} needs:
 *
 *     // app/config.php
 *     'app' => ['trusted_proxy_hops' => (int) ($_ENV['TRUSTED_PROXY_HOPS'] ?? 0)],
 *
 *     // public/index.php
 *     $request = $container->get(RequestFactory::class)->fromGlobals();
 */
final readonly class RequestFactory
{
    public function __construct(private Config $config) {}

    public function fromGlobals(): Request
    {
        return new Request(
            $_GET,
            $_POST,
            (string) file_get_contents('php://input'),
            $_SERVER,
            function_exists('getallheaders') ? getallheaders() : [],
            $_COOKIE,
            $this->trustedProxyHops(),
        );
    }

    /** `app.trusted_proxy_hops` as a whole number of proxies; anything else fails loudly. */
    public function trustedProxyHops(): int
    {
        $hops = $this->config->get('app.trusted_proxy_hops', 0);

        if (is_string($hops) && ctype_digit($hops)) {
            $hops = (int) $hops;
        }

        if (!is_int($hops) || $hops < 0) {
            throw new InvalidArgumentException(
                'app.trusted_proxy_hops must be a whole number of proxies (0 or more), got '
                . var_export($hops, true) . '.'
            );
        }

        return $hops;
    }
}
