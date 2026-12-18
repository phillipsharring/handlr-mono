<?php

declare(strict_types=1);

namespace App\Auth;

use App\Users\Data\UsersTable;
use App\Users\Domain\UserRecord;
use Handlr\Api\Presenter;
use Handlr\Authentication\CurrentUser;
use Handlr\Permissions\PermissionService;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;

class GetAuthStatus implements Pipe
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly PermissionService $permissionService,
        private readonly UsersTable $users,
        private readonly Presenter $presenter
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        if (!$this->currentUser->isAuthenticated()) {
            return $response->withStatus(Response::HTTP_OK)
                ->withJson(
                    $this->presenter
                        ->withSingleData(['authenticated' => false])
                        ->success()
                );
        }

        $userPermissions = $this->permissionService->forCurrentUser();
        $permissions = $userPermissions?->getPermissions() ?? [];

        /** @var UserRecord|null $user */
        $user = $this->users->findById($userPermissions->id());

        return $response->withStatus(Response::HTTP_OK)
            ->withJson(
                $this->presenter
                    ->withSingleData([
                        'authenticated' => true,
                        'user' => [
                            'id' => $userPermissions->id(),
                            'username' => $user?->username,
                        ],
                    ])
                    ->withMeta([
                        'permissions' => $permissions,
                    ])
                    ->success()
            );
    }
}
