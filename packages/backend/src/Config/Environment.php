<?php

declare(strict_types=1);

namespace Handlr\Config;

/**
 * Which environment the app runs in, and whether debug output is allowed.
 *
 * Reads `app.env` and `app.debug` from config. Both fail closed: a missing
 * `app.env` counts as production, and debug is on only when `app.debug` is
 * true AND the environment is not production. So `APP_DEBUG=true` left in a
 * production `.env` never exposes exception details.
 */
final class Environment
{
    public const string PRODUCTION = 'production';

    public function __construct(private readonly Config $config) {}

    /** The environment name, e.g. `local` or `production`. Missing means production. */
    public function name(): string
    {
        $env = $this->config->get('app.env');

        return is_string($env) && trim($env) !== '' ? strtolower(trim($env)) : self::PRODUCTION;
    }

    public function isProduction(): bool
    {
        return $this->name() === self::PRODUCTION;
    }

    /** True only when `app.debug` is on and this is not production. */
    public function isDebug(): bool
    {
        $debug = filter_var($this->config->get('app.debug', false), FILTER_VALIDATE_BOOLEAN);

        return $debug && !$this->isProduction();
    }
}
