<?php

declare(strict_types=1);

namespace App\Auth\Logout;

use App\Auth\RememberTokens;
use Handlr\Database\DatabaseException;
use Handlr\Handlers\Handler;
use Handlr\Handlers\HandlerInput;
use Handlr\Handlers\HandlerResult;

/**
 * Forgets the user's remember-me token, so no cookie signs them back in.
 * Clearing the cookie and ending the session are HTTP, so GetLogout does them.
 */
class LogoutHandler implements Handler
{
    public function __construct(
        private readonly RememberTokens $rememberTokens,
        private readonly HandlerResult $result,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function handle(LogoutInput|HandlerInput $input): HandlerResult
    {
        if ($input->user_id !== null) {
            $this->rememberTokens->forget($input->user_id);
        }

        return $this->result->ok();
    }
}
