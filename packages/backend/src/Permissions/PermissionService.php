<?php

declare(strict_types=1);

namespace Handlr\Permissions;

use Handlr\Authentication\CurrentUser;
use Handlr\Authentication\NotLoggedInException;

class PermissionService
{
    private ?UserPermissions $cached = null;

    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly PermissionsProviderInterface $permissionsProvider,
    ) {}

    public function forCurrentUser(): ?UserPermissions
    {
        if (!$this->currentUser->isAuthenticated()) {
            return null;
        }

        if ($this->cached !== null) {
            return $this->cached;
        }

        $userId = $this->currentUser->getUserId();
        $roles = $this->permissionsProvider->getRolesForUser($userId);
        $permissions = $this->permissionsProvider->getPermissionsForUser($userId);

        $this->cached = new UserPermissions($userId, $roles, $permissions);

        return $this->cached;
    }

    /**
     * @throws NotLoggedInException
     */
    public function requireForCurrentUser(): UserPermissions
    {
        $permissions = $this->forCurrentUser();

        if ($permissions === null) {
            throw new NotLoggedInException();
        }

        return $permissions;
    }
}
