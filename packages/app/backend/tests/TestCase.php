<?php

declare(strict_types=1);

namespace Tests;

use Handlr\Core\Application;

/**
 * The app's base test case: a fresh app per test, an in-memory session, and a
 * database transaction rolled back after each test. See Handlr\Testing\TestCase
 * for the helpers (request(), runPipe(), json(), statusOf(), actingAs()).
 */
abstract class TestCase extends \Handlr\Testing\TestCase
{
    protected bool $usesDatabase = true;

    protected function createApplication(): Application
    {
        return handlrApp();
    }
}
