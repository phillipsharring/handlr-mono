<?php

declare(strict_types=1);

namespace App\Auth\Login;

use App\Auth\AuthCookies;
use Handlr\Permissions\PermissionService;
use Handlr\Handlers\ValidatedInputFactory;
use Handlr\Api\Presenter;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Database\DatabaseException;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;

class PostLoginAttempt implements Pipe
{
    public function __construct(
        private readonly LoginHandler $handler,
        private readonly ValidatedInputFactory $factory,
        private readonly Presenter $presenter,
        private readonly PermissionService $authService,
        private readonly SessionInterface $session,
        private readonly AuthCookies $authCookies,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        /** @var LoginInput $input */
        /** @see LoginInput::validate() */
        [$input, $errors] = $this->factory->makeValidatedInput(
            $request,
            LoginInput::class,
            'validate'
        );

        if ($errors) {
            return $response->withStatus(Response::HTTP_UNPROCESSABLE_ENTITY)
                ->withJson($this->presenter->validationError('Please check your input.', $errors));
        }

        $result = $this->handler->handle($input);
        if (!$result?->success) {
            return $response->withStatus(Response::HTTP_UNPROCESSABLE_ENTITY)
                ->withJson($this->presenter->error($result->errors[0] ?? null));
        }

        $this->session->regenerate();
        $this->session->set('user_id', $result->data->id);

        if (isset($result->meta['remember_token'])) {
            $response = $this->authCookies->withRememberToken($response, $result->meta['remember_token']);
        }

        $redirectUrl = $this->determineRedirectUrl();

        return $response->withStatus(Response::HTTP_OK)
            ->withJson(
                $this->presenter
                    ->withMeta(['redirect' => $redirectUrl])
                    ->success()
            );
    }

    private function determineRedirectUrl(): string
    {
        return '/';
    }
}
