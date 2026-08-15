<?php

namespace Tests;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Tests\Concerns\InteractsWithTransactions;

/**
 * Base for tests that need no Laravel application at all: one class in
 * isolation, with its collaborators doubled.
 *
 * There is deliberately no container here. A test on this base that reaches a
 * facade fails loudly instead of silently borrowing the application some
 * earlier Feature test left behind — and that failure is precisely the signal
 * that the test belongs on {@see AppTestCase} instead. Note that the facade
 * dependency is often invisible from the imports: ValidationException::
 * withMessages() resolves the `validator` binding internally, so a service
 * that only *throws* validation errors still needs a booted app.
 *
 * Model factories are unavailable here for the same reason (`fake()` resolves
 * from the container); a test that needs fixtures wants {@see TestCase}.
 *
 * There is no equivalent of the Yii2 suite's RestoresGlobalState: Laravel
 * builds a fresh container per test and flushes it in tearDown, so a container
 * swap cannot leak into a later test the way Yii::$container's could.
 *
 * Put any helper that two unit tests both need here rather than copying it.
 */
abstract class UnitTestCase extends PHPUnitTestCase
{
    use InteractsWithTransactions;
    use MockeryPHPUnitIntegration;
}
