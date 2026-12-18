<?php

declare(strict_types=1);

namespace Handlr\Authentication;

use Exception;

class NotLoggedInException extends Exception
{
    public function __construct(string $message = 'Unauthorized', int $code = 401)
    {
        parent::__construct($message, $code);
    }
}
