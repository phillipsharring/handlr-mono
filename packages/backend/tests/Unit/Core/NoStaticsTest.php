<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Authentication\CurrentUser;
use Handlr\Config\Config;
use Handlr\Config\ConfigLoader;
use Handlr\Config\Loader;
use Handlr\Core\Container\Container;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Core\Routes\Router;
use Handlr\Database\Db;
use Handlr\Permissions\PermissionService;
use Handlr\Permissions\PermissionsProviderInterface;
use Handlr\Permissions\Pipes\RequireAllPermissionsPipe;
use Handlr\Permissions\Pipes\RequirePermissionPipe;
use Handlr\Pipes\Pipe;
use Handlr\Validation\Rules\ExistsRule;
use Handlr\Validation\Rules\RuleValidatorFactory;
use Handlr\Validation\Rules\UniqueRule;

// What used to come from Kernel::getContainer() (static) now comes from the
// container the app built: injected, or handed over by the Router per request.

final class NoStaticsPermissions implements PermissionsProviderInterface
{
    public function getRolesForUser(string $userId): array
    {
        return [];
    }

    public function getPermissionsForUser(string $userId): array
    {
        return $userId === 'admin-1' ? ['admin.access', 'admin.users'] : [];
    }
}

final class NoStaticsOkPipe implements Pipe
{
    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        return $response->withJson(['ok' => true]);
    }
}

function noStaticsRouter(?string $userId, Pipe $permissionPipe): Router
{
    $container = new Container();
    $container->bind(PermissionsProviderInterface::class, NoStaticsPermissions::class);
    $container->singleton(CurrentUser::class, new CurrentUser());
    if ($userId !== null) {
        $container->get(CurrentUser::class)->setUserId($userId);
    }

    $router = new Router($container);
    $router->get('/admin', [$permissionPipe, NoStaticsOkPipe::class]);

    return $router;
}

function noStaticsStatus(Router $router): int
{
    $request = new Request([], [], '', ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/admin'], []);

    return $router->dispatch($request, new Response())->getStatusCode();
}

it('gives a permission pipe from routes.php the request scope, so it needs no static container', function () {
    expect(noStaticsStatus(noStaticsRouter('admin-1', new RequirePermissionPipe('admin.access'))))->toBe(200);
    expect(noStaticsStatus(noStaticsRouter('user-2', new RequirePermissionPipe('admin.access'))))->toBe(403);
    expect(noStaticsStatus(noStaticsRouter(null, new RequirePermissionPipe('admin.access'))))->toBe(401);
    expect(noStaticsStatus(noStaticsRouter('admin-1', new RequireAllPermissionsPipe(['admin.access', 'admin.users']))))->toBe(200);
    expect(noStaticsStatus(noStaticsRouter('admin-1', new RequireAllPermissionsPipe(['admin.access', 'admin.roles']))))->toBe(403);
});

it('leaves the routes.php instance alone and keeps a service passed to the constructor', function () {
    $pipe = new RequirePermissionPipe('admin.access');
    $container = new Container();
    $container->bind(PermissionsProviderInterface::class, NoStaticsPermissions::class);

    $scoped = $pipe->inScope($container->scope());
    expect($scoped)->not->toBe($pipe);
    expect($scoped->getAuthorizationService())->toBeInstanceOf(PermissionService::class);
    expect(fn() => $pipe->getAuthorizationService())->toThrow(LogicException::class, 'no PermissionService');

    $given = new RequirePermissionPipe('admin.access', $scoped->getAuthorizationService());
    expect($given->inScope($container->scope()))->toBe($given);
});

it('builds the database rules with the app container, so they get its Db', function () {
    $container = new Container();
    $container->singleton(Db::class, new Db(new Config(new Dot([
        'database' => ['dsn' => 'sqlite::memory:', 'user' => '', 'password' => ''],
    ]))));
    $db = $container->get(Db::class);
    $db->execute('CREATE TABLE users (email TEXT)');
    $db->execute("INSERT INTO users (email) VALUES ('taken@example.test')");

    $factory = $container->get(RuleValidatorFactory::class);
    $unique = $factory->create('unique', 'email');
    $exists = $factory->create('exists', 'email');

    expect($unique)->toBeInstanceOf(UniqueRule::class);
    expect($exists)->toBeInstanceOf(ExistsRule::class);
    expect($unique->validate('new@example.test', ['users', 'email']))->toBeTrue();
    expect($unique->validate('taken@example.test', ['users', 'email']))->toBeFalse();
    expect($exists->validate('taken@example.test', ['users', 'email']))->toBeTrue();
    expect($exists->validate('nobody@example.test', ['users', 'email']))->toBeFalse();
});

it('loads config as an instance and binds it, with the old static Loader delegating', function () {
    $dir = sys_get_temp_dir() . '/handlr-config-' . bin2hex(random_bytes(4));
    mkdir("{$dir}/app", 0777, true);
    file_put_contents("{$dir}/.env", "NO_STATICS_TEST=1\n");
    file_put_contents("{$dir}/app/config.php", "<?php return ['app' => ['name' => 'Test']];");

    try {
        $container = new Container();
        $config = (new ConfigLoader())->load("{$dir}/app/config.php", $container);

        expect($config->get('app.name'))->toBe('Test');
        expect($container->get(Config::class))->toBe($config);
        expect(Loader::load("{$dir}/app/config.php")->get('app.name'))->toBe('Test');
    } finally {
        unlink("{$dir}/app/config.php");
        unlink("{$dir}/.env");
        rmdir("{$dir}/app");
        rmdir($dir);
    }
});

it('loads config with no .env, when the environment supplies the settings', function () {
    $dir = sys_get_temp_dir() . '/handlr-config-' . bin2hex(random_bytes(4));
    mkdir("{$dir}/app", 0777, true);
    file_put_contents("{$dir}/app/config.php", "<?php return ['app' => ['env' => 'testing']];");

    try {
        expect((new ConfigLoader())->load("{$dir}/app/config.php")->get('app.env'))->toBe('testing');
    } finally {
        unlink("{$dir}/app/config.php");
        rmdir("{$dir}/app");
        rmdir($dir);
    }
});
