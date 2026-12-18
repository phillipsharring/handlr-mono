<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Authentication\CurrentUser;
use Handlr\Authentication\Pipes\RequireLoginPipe;
use Handlr\Config\Config;
use Handlr\Config\Environment;
use Handlr\Core\Request;
use Handlr\Core\RequestException;
use Handlr\Core\Response;
use Handlr\Csrf\CsrfService;
use Handlr\Csrf\VerifyCsrfTokenPipe;
use Handlr\Log\Logger;
use Handlr\Permissions\PermissionService;
use Handlr\Permissions\Pipes\RequirePermissionPipe;
use Handlr\Permissions\UserPermissions;
use Handlr\Pipes\ErrorPipe;
use Handlr\Policies\PolicyDenied;
use Handlr\RecordLoading\RecordNotFound;
use Handlr\Session\SessionInterface;

enum ErrorResponsesTestCode: string
{
    case CardDeclined = 'CARD_DECLINED';
}

function errorResponsesRequest(string $method = 'GET', array $headers = []): Request
{
    return new Request([], [], '', ['REQUEST_METHOD' => $method, 'REQUEST_URI' => '/'], $headers);
}

function errorResponsesJson(Response $response): array
{
    return json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
}

function errorPipeFor(array $app): ErrorPipe
{
    $logFile = sys_get_temp_dir() . '/handlr-error-pipe-test.log';

    return new ErrorPipe(
        new Logger($logFile),
        new Presenter(),
        new Environment(new Config(new Dot(['app' => $app]))),
    );
}

function errorPipeRun(ErrorPipe $pipe, Throwable $e): Response
{
    return $pipe->handle(errorResponsesRequest(), new Response(), [], function () use ($e) {
        throw $e;
    });
}

// ── Presenter ──

it('always puts a code on an error response, defaulting to ERROR', function () {
    expect((new Presenter())->error('Nope.'))
        ->toBe(['status' => 'error', 'code' => 'ERROR', 'message' => 'Nope.']);
    expect((new Presenter())->error())->toBe(['status' => 'error', 'code' => 'ERROR']);
});

it('accepts a framework code, an app enum, or a plain string', function () {
    $presenter = new Presenter();

    expect($presenter->error('x', ErrorCode::PolicyDenied)['code'])->toBe('POLICY_DENIED');
    expect($presenter->error('x', ErrorResponsesTestCode::CardDeclined)['code'])->toBe('CARD_DECLINED');
    expect($presenter->error('x', 'ITEM_LIMIT')['code'])->toBe('ITEM_LIMIT');
});

it('gives a validation error the VALIDATION_FAILED code and its field map', function () {
    expect((new Presenter())->validationError('Fix these.', ['email' => 'Required']))->toBe([
        'status' => 'error',
        'code' => 'VALIDATION_FAILED',
        'message' => 'Fix these.',
        'errors' => ['email' => 'Required'],
    ]);
});

// ── RequestException codes ──

it('picks a code from the status when none is given', function (int $status, ErrorCode $code) {
    expect((new RequestException('x', $status))->getErrorCode())->toBe($code);
})->with([
    [400, ErrorCode::BadRequest],
    [401, ErrorCode::Unauthenticated],
    [403, ErrorCode::Forbidden],
    [404, ErrorCode::NotFound],
    [422, ErrorCode::ValidationFailed],
    [503, ErrorCode::ServerError],
    [409, ErrorCode::Error],
]);

it('uses the code it was given over the status default', function () {
    $e = new RequestException('Declined', 402, errorCode: ErrorResponsesTestCode::CardDeclined);
    expect($e->getErrorCode())->toBe(ErrorResponsesTestCode::CardDeclined);
});

it('gives PolicyDenied and RecordNotFound their own codes', function () {
    expect((new PolicyDenied())->getErrorCode())->toBe(ErrorCode::PolicyDenied);
    expect((new RecordNotFound())->getErrorCode())->toBe(ErrorCode::NotFound);
});

// ── ErrorPipe ──

it('renders a RequestException at its status with its code and message', function () {
    $response = errorPipeRun(errorPipeFor(['env' => 'production']), new PolicyDenied('Only the owner may delete.'));

    expect($response->getStatusCode())->toBe(403);
    expect(errorResponsesJson($response))->toBe([
        'status' => 'error',
        'code' => 'POLICY_DENIED',
        'message' => 'Only the owner may delete.',
    ]);
});

it('hides exception details in production, even with debug on', function () {
    $response = errorPipeRun(
        errorPipeFor(['env' => 'production', 'debug' => true]),
        new RuntimeException('SQLSTATE[42S02]: secret table name'),
    );
    $body = errorResponsesJson($response);

    expect($response->getStatusCode())->toBe(500);
    expect($body)->toBe(['status' => 'error', 'code' => 'SERVER_ERROR', 'message' => ErrorPipe::GENERIC_MESSAGE]);
    expect($response->getBody())->not->toContain('secret');
});

it('hides exception details when app.env is missing', function () {
    $response = errorPipeRun(errorPipeFor(['debug' => true]), new RuntimeException('secret'));

    expect(errorResponsesJson($response))->not->toHaveKey('debug');
    expect($response->getBody())->not->toContain('secret');
});

it('hides exception details when debug is off', function () {
    $response = errorPipeRun(errorPipeFor(['env' => 'local', 'debug' => false]), new RuntimeException('secret'));

    expect(errorResponsesJson($response))->not->toHaveKey('debug');
});

it('shows exception details when debug is on outside production', function () {
    $response = errorPipeRun(errorPipeFor(['env' => 'local', 'debug' => true]), new RuntimeException('boom'));
    $body = errorResponsesJson($response);

    expect($body['code'])->toBe('SERVER_ERROR');
    expect($body['message'])->toBe('boom');
    expect($body['debug']['exception'])->toBe(RuntimeException::class);
    expect($body['debug'])->toHaveKeys(['file', 'line', 'trace']);
});

// ── Pipes that answer on their own ──

it('RequireLoginPipe answers 401 UNAUTHENTICATED', function () {
    $response = (new RequireLoginPipe(new CurrentUser()))
        ->handle(errorResponsesRequest(), new Response(), [], fn() => new Response());

    expect($response->getStatusCode())->toBe(401);
    expect(errorResponsesJson($response)['code'])->toBe('UNAUTHENTICATED');
});

it('RequirePermissionPipe answers 403 PERMISSION_DENIED', function () {
    $service = $this->createMock(PermissionService::class);
    $service->method('forCurrentUser')->willReturn(new UserPermissions('u-1', [], ['other']));

    $response = (new RequirePermissionPipe('admin.access', $service))
        ->handle(errorResponsesRequest(), new Response(), [], fn() => new Response());

    expect($response->getStatusCode())->toBe(403);
    expect(errorResponsesJson($response)['code'])->toBe('PERMISSION_DENIED');
});

it('VerifyCsrfTokenPipe answers 403 CSRF_TOKEN_MISMATCH', function () {
    $session = $this->createMock(SessionInterface::class);
    $session->method('get')->willReturn('stored-token');

    $response = (new VerifyCsrfTokenPipe(new CsrfService($session)))
        ->handle(errorResponsesRequest('POST', ['X-CSRF-Token' => 'wrong']), new Response(), [], fn() => new Response());

    expect($response->getStatusCode())->toBe(403);
    expect(errorResponsesJson($response)['code'])->toBe('CSRF_TOKEN_MISMATCH');
});

it('answers an unmatched route with 404 NOT_FOUND', function () {
    $router = new \Handlr\Core\Routes\Router(new \Handlr\Core\Container\Container());
    $response = $router->dispatch(
        new Request([], [], '', ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/nowhere'], []),
        new Response(),
    );

    expect($response->getStatusCode())->toBe(404);
    expect(errorResponsesJson($response))->toBe(['status' => 'error', 'code' => 'NOT_FOUND', 'message' => 'Not found.']);
});
