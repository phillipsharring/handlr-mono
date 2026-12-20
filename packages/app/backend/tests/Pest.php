<?php

declare(strict_types=1);

// Tests that run the app's pipes against the test database. Plain checks of the
// code (HandlerBoundaryTest, RoutesTest) don't need it.
uses(Tests\TestCase::class)->in('Feature/Auth');
