<?php

declare(strict_types=1);

namespace Handlr\Handlers;

use Handlr\Validation\Validator;

/**
 * The input for a handler that needs none.
 *
 * Every handler takes a HandlerInput, so a handler with nothing to read
 * (logout, a cache flush, a scheduled sweep) still gets one shape in:
 *
 * ```php
 * $this->logoutHandler->handle(new NoInput());
 * ```
 *
 * It carries no data. Anything passed to the constructor is ignored.
 */
final class NoInput implements HandlerInput
{
    public function __construct(array $body = [], ?Validator $validator = null) {}
}
