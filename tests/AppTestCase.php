<?php

namespace Tests;

use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Concerns\InteractsWithTransactions;

/**
 * Base for tests that need a booted application but not the Feature-suite
 * fixture apparatus: middleware, form requests, resources, and the services
 * whose production path goes through a facade (Auth, Cache, Hash, Queue,
 * Validator — the last one reached indirectly by every
 * ValidationException::withMessages() call).
 *
 * It deliberately does NOT truncate tables or authenticate a user — that is
 * {@see TestCase}'s job, and not paying for it in a test that never touches
 * the database is the whole reason this class exists. A test that needs
 * fixtures belongs on TestCase; one that needs nothing from the container
 * belongs on {@see UnitTestCase}.
 */
abstract class AppTestCase extends BaseTestCase
{
    use InteractsWithTransactions;

    /**
     * Process-wide Faker generator, shared across tests on purpose.
     *
     * Building one costs ~200ms (it registers every provider), and the model
     * factories reach for it through the container — which Laravel rebuilds
     * for every single test. Left alone that is ~200ms x every test in the
     * suite, which measured as a doubling of the Feature suite's wall clock
     * once the fixture helpers moved onto factories.
     *
     * Sharing it is safe because a Faker generator carries no per-test state
     * worth isolating; the one thing that does accumulate — unique() — is
     * reset below, since its memory is per-generator and would otherwise
     * leak across tests.
     */
    private static ?Generator $faker = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$faker ??= FakerFactory::create();
        self::$faker->unique(true);

        $this->app->instance(Generator::class, self::$faker);
    }
}
