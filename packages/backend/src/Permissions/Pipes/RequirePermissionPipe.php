<?php

declare(strict_types=1);

namespace Handlr\Permissions\Pipes;

use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Permissions\PermissionService;
use Handlr\Core\Container\ContainerInterface;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;
use Handlr\Pipes\ResolvesFromScope;
use LogicException;

/**
 * Requires ANY one of the listed permissions. Denies if none match.
 *
 *     ->group('/admin', [new RequirePermissionPipe(['design.access', 'story.access'])])
 *     ->group('/design', [new RequirePermissionPipe('design.access')])
 *
 * Must run AFTER LoadCurrentUserPipe (needs CurrentUser populated).
 */
class RequirePermissionPipe implements Pipe, ResolvesFromScope
{
    /** @var string[] */
    private readonly array $permissions;

    private ?PermissionService $permissionService = null;

    public function __construct(
        string|array $permissions,
        ?PermissionService $permissionService = null,
        private readonly Presenter $presenter = new Presenter(),
    )
    {
        $this->setAuthorizationService($permissionService);

        $this->permissions = is_array($permissions) ? $permissions : [$permissions];
    }

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        /** @var PermissionService $permissionService */
        $permissionService = $this->getAuthorizationService();
        $userPermissions = $permissionService->forCurrentUser();

        if ($userPermissions === null) {
            return $response->withStatus(Response::HTTP_UNAUTHORIZED)
                ->withJson($this->presenter->error('Please log in.', ErrorCode::Unauthenticated));
        }

        if (!array_any($this->permissions, static fn(string $permission) => $userPermissions->hasPermission($permission))) {
            return $response->withStatus(Response::HTTP_FORBIDDEN)
                ->withJson($this->presenter->error("You don't have permission to do that.", ErrorCode::PermissionDenied));
        }

        return $next($request, $response, $args);
    }

    public function setAuthorizationService(?PermissionService $permissionService): void
    {
        $this->permissionService = $permissionService;
    }

    public function getAuthorizationService(): PermissionService
    {
        return $this->permissionService ?? throw new LogicException(
            static::class . ' has no PermissionService. On a route the Router supplies one from the '
            . 'request scope (inScope()); elsewhere, pass one to the constructor.'
        );
    }

    /**
     * The Router calls this when a request reaches the pipe: a copy with the
     * request's PermissionService (which needs that request's CurrentUser).
     * One passed to the constructor is kept.
     */
    public function inScope(ContainerInterface $scope): Pipe
    {
        if ($this->permissionService !== null) {
            return $this;
        }

        $pipe = clone $this;
        $pipe->permissionService = $scope->get(PermissionService::class);

        return $pipe;
    }
}
