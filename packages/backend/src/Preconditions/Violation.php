<?php

declare(strict_types=1);

namespace Handlr\Preconditions;

/**
 * The result of a failed Precondition: why it failed, and an optional machine code.
 *
 * A precondition that holds returns `null`, not a Violation: the common "fine"
 * case is silence. A Violation is the complaint, carrying enough to tell the user.
 */
final class Violation
{
    public function __construct(
        public readonly string $message,
        public readonly ?string $code = null,
    ) {}
}
