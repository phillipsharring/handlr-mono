<?php

declare(strict_types=1);

namespace Handlr\Pipes;

use Handlr\Core\Container\ContainerInterface;

/**
 * A pipe built in routes.php that needs services from the request.
 *
 * Route pipes are usually class names, which the Router resolves from each
 * request's container scope. A pipe that takes arguments is written as an
 * instance instead (`new RequirePermissionPipe('admin.access')`), before any
 * request exists, so it can't be handed per-request services in its
 * constructor. Implementing this lets the Router hand them over: when the
 * request reaches the pipe, the Router calls inScope() with the request scope
 * and runs the pipe it returns.
 *
 * Return a copy with the services filled in; don't change `$this`, which is
 * shared by every request that matches the route.
 */
interface ResolvesFromScope
{
    public function inScope(ContainerInterface $scope): Pipe;
}
