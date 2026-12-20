<?php

declare(strict_types=1);

namespace Tests\Unit\Testing;

use Adbar\Dot;
use Handlr\Authentication\CurrentUser;
use Handlr\Config\Config;
use Handlr\Core\Application;
use Handlr\Core\Container\Container;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Core\ServiceProviderRegistry;
use Handlr\Database\Db;
use Handlr\Database\DbInterface;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;
use Handlr\Testing\ArraySession;
use Handlr\Testing\TestCase;

/** A pipe that signs the request's user into the session, like a login pipe. */
final class KitSignInPipe implements Pipe
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly CurrentUser $currentUser,
        private readonly DbInterface $db,
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        $email = $request->getParsedBody()['email'] ?? null;

        // The app's own transaction: nests inside the test's as a savepoint.
        $this->db->beginTransaction();
        $this->db->execute('INSERT INTO users (email) VALUES (?)', [$email]);
        $this->db->commit();

        $this->session->regenerate();
        $this->session->set('user_id', 'user-' . $email);

        return $response->withJson([
            'signed_in' => $email,
            'was_signed_in_as' => $this->currentUser->getUserId(),
            'remember' => $request->cookie('remember_token'),
        ], Response::HTTP_CREATED);
    }
}

/**
 * The kit, used the way an app uses it. The "app" is a container around an
 * in-memory SQLite database that outlives each test, like a real one does, so
 * the per-test rollback can be seen. (The kit itself keeps nothing static.)
 */
final class TestingKitTest extends TestCase
{
    protected bool $usesDatabase = true;

    private static ?Db $sharedDb = null;

    protected function createApplication(): Application
    {
        if (self::$sharedDb === null) {
            self::$sharedDb = new Db(new Config(new Dot([
                'database' => ['dsn' => 'sqlite::memory:', 'user' => '', 'password' => ''],
            ])));
            self::$sharedDb->execute('CREATE TABLE users (email TEXT)');
        }

        $container = new Container();
        $container->singleton(DbInterface::class, self::$sharedDb);
        $container->singleton(CurrentUser::class, new CurrentUser());
        $config = new Config(new Dot(['app' => ['env' => 'testing']]));

        return new Application($container, $config, new ServiceProviderRegistry($container), sys_get_temp_dir());
    }

    public function test_it_runs_a_pipe_with_the_in_memory_session_and_the_test_request(): void
    {
        $response = $this->actingAs('earlier-user')->runPipe(
            KitSignInPipe::class,
            $this->request('POST', '/login', body: ['email' => 'a@example.test'], cookies: ['remember_token' => 'tok']),
        );

        $this->assertSame(201, $this->statusOf($response));
        $this->assertSame([
            'signed_in' => 'a@example.test',
            'was_signed_in_as' => 'earlier-user',
            'remember' => 'tok',
        ], $this->json($response));
        $this->assertInstanceOf(ArraySession::class, $this->container()->get(SessionInterface::class));
        $this->assertSame('user-a@example.test', $this->session()->get('user_id'));
        $this->assertSame(1, $this->session()->regenerations());
        $this->assertSame(1, (int) $this->db()->execute('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    /** Runs after the test above: its insert, committed only to a savepoint, was rolled back. */
    public function test_each_test_starts_with_the_previous_tests_writes_rolled_back(): void
    {
        $this->assertSame(0, (int) $this->db()->execute('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertTrue($this->db()->inTransaction());
        $this->assertSame([], $this->session()->all());
        $this->assertFalse($this->container()->get(CurrentUser::class)->isAuthenticated());
    }

    public function test_it_reads_route_params_and_query_into_the_request(): void
    {
        $request = $this->request('GET', '/things/abc?x=1', routeParams: ['id' => 'abc'], query: ['x' => '1']);

        $this->assertSame('abc', $request->getRouteParam('id'));
        $this->assertSame('1', $request->query('x'));
        $this->assertSame('/things/abc?x=1', $request->getUri());
        $this->assertSame([], $request->getParsedBody());
    }
}
