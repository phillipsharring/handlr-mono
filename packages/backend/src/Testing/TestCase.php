<?php

declare(strict_types=1);

namespace Handlr\Testing;

use Handlr\Authentication\CurrentUser;
use Handlr\Core\Application;
use Handlr\Core\Container\Container;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Database\Db;
use Handlr\Database\DbInterface;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Base class for an app's (or a module's) tests: a booted app per test, an
 * in-memory session, optionally a database transaction rolled back after each
 * test, and helpers for running pipes.
 *
 * The app's tests/TestCase.php extends it and says how to boot the app:
 *
 *     abstract class TestCase extends \Handlr\Testing\TestCase
 *     {
 *         protected bool $usesDatabase = true;
 *
 *         protected function createApplication(): Application
 *         {
 *             return handlrApp();
 *         }
 *     }
 *
 *     // tests/Pest.php
 *     uses(Tests\TestCase::class)->in('Feature');
 *
 *     it('signs the user in', function () {
 *         $response = $this->runPipe(PostLoginAttempt::class, $this->request('POST', body: [...]));
 *
 *         expect($this->statusOf($response))->toBe(200);
 *         expect($this->session()->get('user_id'))->not->toBeNull();
 *     });
 *
 * Every test gets a fresh app from createApplication(), so nothing carries over
 * between tests and nothing is kept in static state. Creating the test
 * database and running migrations happen once, before the suite, in the app's
 * tests/bootstrap.php.
 *
 * With `$usesDatabase`, each test runs inside a transaction that's rolled back
 * afterwards. The app's own transactions nest inside it as savepoints (see
 * {@see Db::beginTransaction()}). DDL and TRUNCATE commit implicitly in MySQL
 * and escape the rollback, so a test shouldn't use them.
 */
abstract class TestCase extends PHPUnitTestCase
{
    /** Wrap each test in a transaction that's rolled back afterwards. */
    protected bool $usesDatabase = false;

    private ?Application $application = null;

    private ?ArraySession $arraySession = null;

    /** Boot the app the way its entrypoint does; usually `return handlrApp();`. */
    abstract protected function createApplication(): Application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->application = $this->createApplication();
        $container = $this->application->container;

        // Outside a request the container can't build a real session, and a test
        // shouldn't touch $_SESSION anyway.
        $this->arraySession = new ArraySession();
        $container->singleton(SessionInterface::class, $this->arraySession);

        if ($this->usesDatabase) {
            // One connection for the test and the app's code, or the app would
            // write outside the test's transaction.
            $db = $container->get(DbInterface::class);
            $container->singleton(DbInterface::class, $db);
            if ($db instanceof Db) {
                $container->singleton(Db::class, $db);
            }

            $db->beginTransaction();
        }
    }

    protected function tearDown(): void
    {
        if ($this->usesDatabase && $this->application !== null) {
            $db = $this->application->container->get(DbInterface::class);

            // Unwind anything a failed test left open, savepoints included.
            for ($i = 0; $i < 100 && $db->inTransaction(); $i++) {
                $db->rollBack();
            }
        }

        $this->application = null;
        $this->arraySession = null;

        parent::tearDown();
    }

    public function app(): Application
    {
        return $this->application ?? throw new \LogicException('The app is booted in setUp(); call parent::setUp().');
    }

    public function container(): Container
    {
        return $this->app()->container;
    }

    public function db(): DbInterface
    {
        return $this->container()->get(DbInterface::class);
    }

    /** The test's in-memory session: what pipes read and write as SessionInterface. */
    public function session(): ArraySession
    {
        return $this->arraySession ?? throw new \LogicException('The session is made in setUp(); call parent::setUp().');
    }

    /** Make the request's CurrentUser this user, as LoadCurrentUserPipe would. */
    public function actingAs(string $userId): static
    {
        $this->container()->get(CurrentUser::class)->setUserId($userId);
        $this->session()->set('user_id', $userId);

        return $this;
    }

    /**
     * A request, as the browser would send it. A body array is sent as JSON.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $routeParams What the router would extract, e.g. ['id' => $id]
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, mixed> $query
     * @param array<string, mixed> $server Extra $_SERVER entries, e.g. ['REMOTE_ADDR' => '203.0.113.9']
     */
    public function request(
        string $method = 'GET',
        string $uri = '/',
        array $body = [],
        array $routeParams = [],
        array $headers = [],
        array $cookies = [],
        array $query = [],
        array $server = [],
    ): Request {
        $request = new Request(
            $query,
            [],
            $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR),
            ['REQUEST_METHOD' => strtoupper($method), 'REQUEST_URI' => $uri] + $server,
            $headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            $cookies,
        );
        $request->setRouteParams($routeParams);

        return $request;
    }

    /**
     * Run one pipe the way the router would, built by the app's container.
     *
     * `$next` stands in for the rest of the chain; by default it returns the
     * response it's given, so a pipe that calls $next comes back unchanged.
     *
     * @param class-string<Pipe>|Pipe $pipe
     * @param array<string, mixed>|null $args Route args; defaults to the request's route params
     */
    public function runPipe(string|Pipe $pipe, Request $request, ?array $args = null, ?callable $next = null): Response
    {
        $pipe = is_string($pipe) ? $this->container()->get($pipe) : $pipe;

        return $pipe->handle(
            $request,
            new Response(),
            $args ?? $request->getRouteParams(),
            $next ?? static fn(Request $req, Response $res, array $args): Response => $res,
        );
    }

    /**
     * The response body decoded from JSON.
     *
     * @return array<string, mixed>
     */
    public function json(Response $response): array
    {
        $body = $response->getBody();

        return $body === '' ? [] : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    /** The response status. Not `status()`, which PHPUnit's TestCase already has. */
    public function statusOf(Response $response): int
    {
        return $response->getStatusCode();
    }
}
