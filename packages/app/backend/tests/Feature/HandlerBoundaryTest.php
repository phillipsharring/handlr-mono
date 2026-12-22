<?php

declare(strict_types=1);

/**
 * Handlers stay below HTTP.
 *
 * A handler gets a HandlerInput, returns a HandlerResult, and talks only to
 * what sits below it: tables, queries, domain services. The request, the
 * response, the session and cookies are HTTP, and HTTP belongs to pipes. A
 * pipe reads the session into the input and writes the result back out.
 *
 * Listeners are handlers too, and an event can fire from the CLI, where there
 * is no request at all. That alone is reason enough.
 *
 * Checked two ways: constructor dependencies (by type, subtypes included), and
 * the source itself for superglobals and header/cookie/session functions.
 */

use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Handlers\Handler;
use Handlr\Module\Auth\RememberMe\AuthCookies;
use Handlr\Session\SessionInterface;

const BOUNDARY_FORBIDDEN_TYPES = [
    Request::class,
    Response::class,
    SessionInterface::class,
    AuthCookies::class,
];

const BOUNDARY_FORBIDDEN_GLOBALS = ['$_COOKIE', '$_SESSION', '$_SERVER', '$_GET', '$_POST', '$_REQUEST', '$_FILES'];

const BOUNDARY_FORBIDDEN_FUNCTIONS = [
    'setcookie', 'setrawcookie', 'header', 'headers_sent', 'http_response_code',
    'session_start', 'session_destroy', 'session_regenerate_id', 'session_id',
];

/** @return array<class-string, string> every concrete Handler in app/, class => file */
function boundaryHandlers(): array
{
    $appDir = dirname(__DIR__, 2) . '/app';
    $found = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        // Only files that declare a class named after the file, so loading one
        // never runs a plain script like routes.php.
        $short = $file->getBasename('.php');
        if (!preg_match('/^\s*(final\s+|abstract\s+|readonly\s+)*class\s+' . preg_quote($short, '/') . '\b/m', file_get_contents($file->getPathname()))) {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($appDir) + 1, -4);
        $class = 'App\\' . str_replace('/', '\\', $relative);

        if (class_exists($class)) {
            $reflection = new ReflectionClass($class);
            if ($reflection->implementsInterface(Handler::class) && !$reflection->isAbstract()) {
                $found[$class] = $file->getPathname();
            }
        }
    }

    ksort($found);

    return $found;
}

/** @return list<string> what this handler reaches for that it shouldn't */
function boundaryViolations(string $class, string $path): array
{
    $violations = [];

    foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $param) {
        $type = $param->getType();
        $names = $type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType
            ? array_map(fn ($t) => $t->getName(), $type->getTypes())
            : ($type instanceof ReflectionNamedType ? [$type->getName()] : []);

        foreach ($names as $name) {
            foreach (BOUNDARY_FORBIDDEN_TYPES as $forbidden) {
                if (is_a($name, $forbidden, true)) {
                    $violations[] = "constructor takes \${$param->getName()} ({$name})";
                }
            }
        }
    }

    $tokens = token_get_all(file_get_contents($path));
    foreach ($tokens as $i => $token) {
        if (!is_array($token)) {
            continue;
        }
        [$id, $text, $line] = $token;

        if ($id === T_VARIABLE && in_array($text, BOUNDARY_FORBIDDEN_GLOBALS, true)) {
            $violations[] = "uses {$text} on line {$line}";
        }

        if ($id === T_STRING && in_array(strtolower($text), BOUNDARY_FORBIDDEN_FUNCTIONS, true)) {
            // A call, not a method or property of the same name.
            $prev = $tokens[$i - 1] ?? null;
            $isMember = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
            $next = $tokens[$i + 1] ?? null;
            if (!$isMember && $next === '(') {
                $violations[] = "calls {$text}() on line {$line}";
            }
        }
    }

    return $violations;
}

it('finds the handlers it checks', function () {
    // The skeleton's own app/ has no handlers yet (sign-in comes from
    // handlr-module-auth, which checks its own). Once yours does, this makes
    // sure the scan is finding them.
    if (boundaryHandlers() === []) {
        $this->markTestSkipped('No handlers in app/ yet.');
    }
    expect(boundaryHandlers())->not->toBeEmpty();
});

it('keeps every handler and listener below HTTP', function () {
    $report = [];
    foreach (boundaryHandlers() as $class => $path) {
        foreach (boundaryViolations($class, $path) as $violation) {
            $report[] = "{$class}: {$violation}";
        }
    }

    expect($report)->toBe([], "Handlers must not touch HTTP. Move this into the pipe:\n" . implode("\n", $report));
});
