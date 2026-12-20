<?php

declare(strict_types=1);

namespace Handlr\Core\Routes;

use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Authentication\CurrentUser;
use Handlr\Core\Container\Container;
use Handlr\Core\Container\ContainerInterface;
use Handlr\Core\Request;
use Handlr\Core\RequestTrace;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;
use Handlr\Pipes\ResolvesFromScope;
use Handlr\Policies\PolicyAction;
use Handlr\RecordLoading\RecordRegistry;
use Handlr\RecordLoading\RecordLoader;
use Handlr\RecordLoading\LoadRecordPipe;
use Handlr\RecordLoading\Loads;
use RuntimeException;

/**
 * HTTP router for registering routes and dispatching requests.
 *
 * Routes are defined with an HTTP method, URL pattern, and array of pipes.
 * The last pipe in the array is typically the handler; earlier pipes are middleware.
 *
 * DEFINING ROUTES (in routes.php):
 *
 * @example Simple routes:
 *     $router->get('/health', [HealthCheckHandler::class]);
 *     $router->post('/users', [CreateUserHandler::class]);
 *
 * @example Route with middleware pipe(s):
 *     $router->post('/users', [
 *         ValidateUserPipe::class,    // Middleware - runs first
 *         CreateUserHandler::class,   // Handler - runs last
 *     ]);
 *
 * @example Route with URL parameters:
 *     $router->get('/users/{id}', [GetUserHandler::class]);
 *     // Access in handler: $request->getRouteParam('id')
 *
 * ROUTE PARAMETERS - Use {name} or {name:type} syntax:
 *
 * @example Parameter types:
 *     '/users/{id}'           // Any non-slash characters
 *     '/users/{id:int}'       // Integers only: 123
 *     '/users/{id:uuid}'      // UUIDs: 550e8400-e29b-41d4-a716-446655440000
 *     '/posts/{slug:slug}'    // Slugs: my-blog-post
 *     '/files/{path:[a-z/]+}' // Custom regex
 *
 * ROUTE GROUPS - Share prefix and pipes across routes:
 *
 * @example Grouped routes:
 *     $router->group('/api/v1', [AuthPipe::class])
 *         ->get('/users', [ListUsersHandler::class])      // GET /api/v1/users
 *         ->get('/users/{id}', [GetUserHandler::class])   // GET /api/v1/users/{id}
 *         ->post('/users', [CreateUserHandler::class])    // POST /api/v1/users
 *     ->end();
 *
 * @see RouteGroup For nested group documentation
 */
class Router
{
    /** @var Pipe[] Global pipes applied to ALL routes (e.g., ErrorPipe, LogPipe) */
    private array $globalPipes = [];

    /** @var array<string, array> Routes indexed by HTTP method */
    private array $routes = [];

    /**
     * Junctions are named extension points in the route tree. The host (typically
     * `app/routes.php`) declares them with `RouteGroup::junction(name)`; service
     * providers fill them via `Router::intoJunction(name)`.
     *
     * @var array<string, RouteGroup>
     */
    private array $junctions = [];

    /**
     * Where each junction was first declared, for the duplicate-declaration
     * error message.
     *
     * @var array<string, string>
     */
    private array $junctionDeclaredBy = [];

    /**
     * Where each route (method+path) was first registered, for the
     * duplicate-route error message. Keyed as "METHOD path".
     *
     * @var array<string, string>
     */
    private array $routeOrigins = [];

    /**
     * The most recently registered route, as {method, index} into $routes, so
     * the fluent loads()/policy() modifiers can attach metadata to it.
     *
     * @var array{method: string, index: int}|null
     */
    private ?array $lastRoute = null;

    /**
     * Stack of "origin labels" pushed during route registration. The top of
     * the stack is attached to any route registered while it's active. Used
     * by ServiceProviderRegistry to attribute routes to the provider that
     * registered them; the app's own routes default to 'app'.
     *
     * @var array<int, string>
     */
    private array $originStack = [];

    /**
     * @param Container $container DI container for resolving pipe classes
     */
    public function __construct(private readonly Container $container) {}

    /**
     * Add a global pipe that runs on every request.
     *
     * Global pipes run before route-specific pipes. Typically used for
     * error handling, logging, CORS, etc. Usually called by Kernel, not app code.
     *
     * @param Pipe $pipe Pipe instance to add globally
     *
     * @example In Kernel:
     *     $router->addGlobalPipe($container->get(ErrorPipe::class));
     *     $router->addGlobalPipe($container->get(LogPipe::class));
     */
    public function addGlobalPipe(Pipe $pipe): void
    {
        $this->globalPipes[] = $pipe;
    }

    /**
     * Dispatch a request to the matching route.
     *
     * Finds the route matching the request method and path, extracts URL
     * parameters, builds the pipeline (global pipes + route pipes), and
     * executes it. Returns 404 if no route matches.
     *
     * Typically called by the front controller, not directly by app code.
     *
     * @param Request $request The incoming HTTP request
     * @param Response $response Initial response object
     * @return Response The final response after pipeline execution
     *
     * @example In index.php:
     *     $response = $router->dispatch(Request::fromGlobals(), new Response());
     *     $response->send();
     */
    public function dispatch(Request $request, Response $response): Response
    {
        $method = $request->getMethod();
        $rawUri = $request->getUri();
        $path = parse_url($rawUri, PHP_URL_PATH) ?: '/';
        $path = $this->normalizePath($path);

        // Per-request identity: reset the shared RequestTrace for this request
        // (fresh id, method, path, start time). Root pipes (LogPipe) read it live;
        // scoped handlers resolve it upward. See RequestTrace.
        $trace = $this->container->get(RequestTrace::class);
        $trace->begin($method, $path);

        // Find matching route
        $matchedRoute = null;
        $params = [];

        if (isset($this->routes[$method])) {
            foreach ($this->routes[$method] as $route) {
                if (preg_match($route['regex'], $path, $matches)) {
                    $matchedRoute = $route;
                    // Extract named parameters
                    foreach ($route['params'] as $paramName) {
                        if (isset($matches[$paramName])) {
                            $params[$paramName] = $matches[$paramName];
                        }
                    }
                    break;
                }
            }
        }

        if ($matchedRoute === null) {
            return $response->withStatus(Response::HTTP_NOT_FOUND)
                ->withJson($this->container->get(Presenter::class)->error('Not found.', ErrorCode::NotFound))
                ->withHeader('X-Request-Id', $trace->getId());
        }

        // Set route params on request for easy access
        $request->setRouteParams($params);

        // Each request gets its own container scope. Pipes/handlers resolve from
        // it, and anything a pipe binds into it (e.g. a loaded Record) is
        // visible to downstream handlers by type hint, then discarded when this
        // method returns. See Container::scope().
        $scope = $this->container->scope();

        $pipeline = new Pipeline();

        // Global pipes are pre-built app singletons — lay them as-is.
        foreach ($this->globalPipes as $pipe) {
            $pipeline->lay($pipe);
        }

        // Route pipes resolve lazily from the request scope, at the moment the
        // chain reaches each one. A pipe that short-circuits (auth/policy denial)
        // means downstream handlers are never constructed.
        //
        // When the route declares a Loads spec, inject the LoadRecordPipe just
        // before the final pipe (the handler) so it runs after auth pipes have
        // populated the request context, loading + authorizing + binding the
        // record for the handler to receive by type hint.
        $load = $matchedRoute['load'] ?? null;
        $lastIndex = count($matchedRoute['pipes']) - 1;

        foreach ($matchedRoute['pipes'] as $i => $pipeClass) {
            if ($load instanceof Loads && $i === $lastIndex) {
                $pipeline->lay($this->makeLoadRecordPipe($load, $scope));
            }

            if (is_string($pipeClass)) {
                $pipeline->defer(static fn(): Pipe => $scope->get($pipeClass));
            } elseif ($pipeClass instanceof ResolvesFromScope) {
                // An instance from routes.php that needs this request's services.
                $pipeline->defer(static fn(): Pipe => $pipeClass->inScope($scope));
            } else {
                $pipeline->lay($pipeClass);
            }
        }

        $result = $pipeline->run($request, $response, $params);

        return $result->withHeader('X-Request-Id', $trace->getId());
    }

    /**
     * Build the generic load-record pipe from the request scope for a route's spec.
     */
    private function makeLoadRecordPipe(Loads $spec, ContainerInterface $scope): LoadRecordPipe
    {
        return new LoadRecordPipe(
            $spec,
            $scope,
            $scope->get(RecordRegistry::class),
            $scope->get(RecordLoader::class),
            $scope->get(CurrentUser::class),
        );
    }

    /**
     * Register a route for a given HTTP method.
     *
     * @param string $method HTTP method (GET, POST, PATCH, DELETE)
     * @param string $path URL pattern with optional parameters
     * @param array<class-string|object> $pipes Pipes to execute for this route
     */
    private function add(string $method, string $path, array $pipes, ?Loads $load = null): void
    {
        $path = $this->normalizePath($path);

        $key = $method . ' ' . $path;
        if (isset($this->routeOrigins[$key])) {
            $existing = $this->routeOrigins[$key];
            $incoming = $this->currentOrigin();
            throw new RuntimeException(sprintf(
                'Route %s was already registered by %s; cannot redeclare from %s.',
                $key,
                $existing,
                $incoming
            ));
        }
        $this->routeOrigins[$key] = $this->currentOrigin();

        $compiled = $this->compilePattern($path);

        if (!isset($this->routes[$method])) {
            $this->routes[$method] = [];
        }

        $this->routes[$method][] = [
            'pattern' => $path,
            'regex' => $compiled['regex'],
            'params' => $compiled['params'],
            'pipes' => $pipes,
            'load' => $load,
        ];

        $this->lastRoute = ['method' => $method, 'index' => count($this->routes[$method]) - 1];
    }

    /**
     * Push an origin label onto the registration stack. While this label is
     * active, any route registered will be attributed to it for conflict
     * reporting. Always pair with popOrigin().
     *
     * Used internally by ServiceProviderRegistry to attribute routes to the
     * provider that registered them.
     */
    public function pushOrigin(string $origin): void
    {
        $this->originStack[] = $origin;
    }

    /**
     * Pop the top origin label off the registration stack.
     */
    public function popOrigin(): void
    {
        array_pop($this->originStack);
    }

    /**
     * The currently active origin label, or 'app' if none is on the stack.
     * Routes registered from `app/routes.php` are attributed to 'app'.
     */
    private function currentOrigin(): string
    {
        return $this->originStack[array_key_last($this->originStack) ?? -1] ?? 'app';
    }

    /**
     * Register a RouteGroup as a junction — a named extension point that
     * service providers can fill via `intoJunction()`.
     *
     * Throws if the same junction name has already been declared. The error
     * message includes the call site of the original declaration.
     *
     * Called from `RouteGroup::junction()`; not typically called directly.
     */
    public function registerJunction(string $name, RouteGroup $group): void
    {
        if (isset($this->junctions[$name])) {
            throw new RuntimeException(sprintf(
                "Junction '%s' was already declared at %s; cannot redeclare it at %s.",
                $name,
                $this->junctionDeclaredBy[$name],
                $this->callerLocation()
            ));
        }
        $this->junctions[$name] = $group;
        $this->junctionDeclaredBy[$name] = $this->callerLocation();
    }

    /**
     * Look up a previously-declared junction and return its RouteGroup so a
     * provider can attach routes to it. Anything attached inherits the
     * junction's full prefix and pipe stack.
     *
     * Throws if the junction has not been declared. The error message lists
     * available junction names so typos are easy to spot.
     *
     * @example In a provider's routes() method:
     *     $router->intoJunction('api.authed')
     *         ->get('/things', [ListThings::class])
     *         ->post('/things', [CreateThing::class]);
     */
    public function intoJunction(string $name): RouteGroup
    {
        if (!isset($this->junctions[$name])) {
            $available = array_keys($this->junctions);
            $list = $available === [] ? '(none)' : implode(', ', $available);
            throw new RuntimeException(sprintf(
                "Junction '%s' has not been declared. Available junctions: %s.",
                $name,
                $list
            ));
        }
        return $this->junctions[$name];
    }

    /**
     * @return array<int, string> Names of all declared junctions, in declaration order.
     */
    public function junctionNames(): array
    {
        return array_keys($this->junctions);
    }

    /**
     * Walk the call stack to find the first frame outside this file and the
     * routes package. Used to attribute junction declarations to a useful
     * source location.
     */
    private function callerLocation(): string
    {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8);
        foreach ($frames as $frame) {
            $file = $frame['file'] ?? null;
            if ($file === null) {
                continue;
            }
            // Skip frames inside the Routes package itself.
            if (str_contains($file, DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR)) {
                continue;
            }
            return $file . ':' . ($frame['line'] ?? '?');
        }
        return 'unknown';
    }

    /**
     * Register a GET route.
     *
     * Use for retrieving resources (read-only, idempotent).
     *
     * @param string $path URL pattern (e.g., '/users', '/users/{id}')
     * @param array<class-string|object> $pipes Middleware and handler pipes
     * @return self Fluent interface
     *
     * @example List resources:
     *     $router->get('/users', [ListUsersHandler::class]);
     *
     * @example Get single resource:
     *     $router->get('/users/{id:uuid}', [GetUserHandler::class]);
     *
     * @example With middleware:
     *     $router->get('/admin/users', [AdminAuthPipe::class, ListUsersHandler::class]);
     */
    public function get(string $path, array $pipes, ?Loads $load = null): self
    {
        $this->add('GET', $path, $pipes, $load);
        return $this;
    }

    /**
     * Register a POST route.
     *
     * Use for creating new resources.
     *
     * @param string $path URL pattern (e.g., '/users')
     * @param array<class-string|object> $pipes Middleware and handler pipes
     * @return self Fluent interface
     *
     * @example Create resource:
     *     $router->post('/users', [ValidateUserPipe::class, CreateUserHandler::class]);
     *
     * @example Action endpoint:
     *     $router->post('/auth/login', [LoginHandler::class]);
     */
    public function post(string $path, array $pipes, ?Loads $load = null): self
    {
        $this->add('POST', $path, $pipes, $load);
        return $this;
    }

    /**
     * Register a PATCH route.
     *
     * Use for partial updates to existing resources.
     *
     * @param string $path URL pattern (e.g., '/users/{id}')
     * @param array<class-string|object> $pipes Middleware and handler pipes
     * @return self Fluent interface
     *
     * @example Update resource:
     *     $router->patch('/users/{id:uuid}', [ValidateUserPipe::class, UpdateUserHandler::class]);
     */
    public function patch(string $path, array $pipes, ?Loads $load = null): self
    {
        $this->add('PATCH', $path, $pipes, $load);
        return $this;
    }

    /**
     * Register a DELETE route.
     *
     * Use for deleting resources.
     *
     * @param string $path URL pattern (e.g., '/users/{id}')
     * @param array<class-string|object> $pipes Middleware and handler pipes
     * @return self Fluent interface
     *
     * @example Delete resource:
     *     $router->delete('/users/{id:uuid}', [DeleteUserHandler::class]);
     */
    public function delete(string $path, array $pipes, ?Loads $load = null): self
    {
        $this->add('DELETE', $path, $pipes, $load);
        return $this;
    }

    /**
     * Declare that the most recently registered route loads a record.
     *
     * Fluent alternative to passing a Loads spec. The record's Table is looked
     * up from the RecordRegistry; the record is bound into the request scope
     * for the handler. Chain policy() after this to also consult a policy.
     *
     * @param class-string $record The record type to load and bind.
     * @param string       $param  Route param holding the id (default 'id').
     * @return self Fluent interface — continue declaring routes as usual.
     *
     * @example
     *     $router->delete('/checklists/{id:uuid}', [DeleteChecklist::class])
     *         ->loads(ChecklistRecord::class)
     *         ->policy(ChecklistAction::Delete);
     */
    public function loads(string $record, string $param = 'id'): self
    {
        $this->applyLoad(static fn(?Loads $current): Loads =>
            new Loads($record, $current?->action, $param));

        return $this;
    }

    /**
     * Declare the policy action to consult for the most recently registered
     * route. Must follow loads() — the record it authorizes comes from there.
     *
     * @return self Fluent interface.
     *
     * @throws RuntimeException If called before loads() on this route.
     */
    public function policy(PolicyAction $action): self
    {
        $this->applyLoad(static function (?Loads $current) use ($action): Loads {
            if ($current === null) {
                throw new RuntimeException(
                    'policy() must follow loads() — there is no record to authorize.'
                );
            }
            return new Loads($current->record, $action, $current->param);
        });

        return $this;
    }

    /**
     * Apply a mutation to the last route's load metadata.
     *
     * @param callable(?Loads): Loads $mutator
     */
    private function applyLoad(callable $mutator): void
    {
        if ($this->lastRoute === null) {
            throw new RuntimeException('loads()/policy() must follow a route declaration.');
        }

        $method = $this->lastRoute['method'];
        $index = $this->lastRoute['index'];
        $current = $this->routes[$method][$index]['load'] ?? null;

        $this->routes[$method][$index]['load'] = $mutator($current);
    }

    /**
     * Create a route group with shared prefix and pipes.
     *
     * Groups allow you to apply a common URL prefix and middleware to
     * multiple routes. Groups can be nested. Always call end() when done.
     *
     * @param string $prefix URL prefix for all routes in the group
     * @param array<class-string|object> $pipes Pipes applied to all routes in group
     * @return RouteGroup The new route group
     *
     * @example API group with auth:
     *     $router->group('/api', [AuthPipe::class])
     *         ->get('/users', [ListUsersHandler::class])
     *         ->post('/users', [CreateUserHandler::class])
     *     ->end();
     *
     * @example Nested groups:
     *     $router->group('/api')
     *         ->group('/v1')
     *             ->get('/users', [V1ListUsersHandler::class])
     *         ->end()
     *         ->group('/v2')
     *             ->get('/users', [V2ListUsersHandler::class])
     *         ->end()
     *     ->end();
     *
     * @see RouteGroup For full nesting documentation
     */
    public function group(string $prefix, array $pipes = []): RouteGroup
    {
        return new RouteGroup($this, $prefix, $pipes);
    }

    /**
     * Normalize a URL path for consistent matching.
     *
     * Ensures path starts with /, removes trailing slashes (except for root),
     * and collapses multiple slashes.
     *
     * @param string $path The path to normalize
     * @return string Normalized path (e.g., '/api/users')
     */
    public function normalizePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '/';
        }

        $parsed = parse_url($path, PHP_URL_PATH);
        if (is_string($parsed) && $parsed !== '') {
            $path = $parsed;
        }

        if ($path === '') {
            return '/';
        }

        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        $path = preg_replace('#/+#', '/', $path) ?? $path;

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * Compile a route pattern into a regex and extract parameter names.
     *
     * Supports patterns like: /api/series/{id:uuid} or /api/series/{id:\d+}
     *
     * PARAMETER TYPE ALIASES:
     * - {id}        -> matches anything except / ([^/]+)
     * - {id:int}    -> matches integers (\d+)
     * - {id:uuid}   -> matches UUIDs ([0-9a-f-]{36})
     * - {slug:slug} -> matches slugs ([a-z0-9-]+)
     * - {id:custom} -> custom regex passed through as-is
     *
     * @param string $pattern Route pattern with {param} placeholders
     * @return array{regex: string, params: string[]} Compiled regex and param names
     */
    private function compilePattern(string $pattern): array
    {
        $params = [];

        // Replace {param} or {param:type} with named capture groups
        $regex = preg_replace_callback(
            '/\{(\w+)(?::([^{}]+(?:\{[^}]*\})*))?\}/',
            function ($matches) use (&$params) {
                $paramName = $matches[1];
                $paramType = $matches[2] ?? null;
                $paramPattern = $this->getTypePattern($paramType);
                $params[] = $paramName;
                return "(?<{$paramName}>{$paramPattern})";
            },
            $pattern
        );

        // Escape forward slashes and make it an exact match
        $regex = '#^' . str_replace('/', '\/', $regex) . '$#';

        return [
            'regex' => $regex,
            'params' => $params,
        ];
    }

    /**
     * Map parameter type aliases to regex patterns.
     *
     * @param string|null $type Type alias (int, uuid, slug) or custom regex
     * @return string Regex pattern for the type
     */
    private function getTypePattern(?string $type): string
    {
        if ($type === null) {
            return '[^/]+'; // Default: match anything except /
        }

        return match($type) {
            'int' => '\d+',
            'uuid' => '[0-9a-f-]{36}',
            'slug' => '[a-z0-9-]+',
            default => $type  // Pass through custom regex as-is
        };
    }
}
