<?php

namespace Tests\Unit;

use App\Http\Middleware\LoginRateLimiter;
use Closure;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Cache-only middleware, so this extends Laravel's base testing TestCase
 * (for the Cache facade / container) rather than Tests\TestCase, which does
 * unrelated DB fixture setup.
 */
class LoginRateLimiterTest extends TestCase
{
    private const int MAX_ATTEMPTS = 3;
    private const int WINDOW = 60;

    private LoginRateLimiter $limiter;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->limiter = new LoginRateLimiter(self::MAX_ATTEMPTS, self::WINDOW);
    }

    public function testAllowsAttemptsUpToTheLimit(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $response = $this->limiter->handle($this->request(), $this->respondWith(401));
            $this->assertSame(401, $response->getStatusCode());
        }
    }

    public function testBlocksWithRetryAfterHeaderWhenLimitExhausted(): void
    {
        $this->exhaustAttempts();

        try {
            $this->limiter->handle($this->request(), $this->respondWith(401));
            $this->fail('Expected '.TooManyRequestsHttpException::class.' was not thrown.');
        } catch (TooManyRequestsHttpException $e) {
            $this->assertSame(self::WINDOW, $e->getHeaders()['Retry-After'] ?? null);
        }
    }

    public function testSuccessfulResponseResetsCounter(): void
    {
        // one below the limit
        for ($i = 0; $i < self::MAX_ATTEMPTS - 1; $i++) {
            $this->limiter->handle($this->request(), $this->respondWith(401));
        }

        // this attempt succeeds and must reset the counter
        $response = $this->limiter->handle($this->request(), $this->respondWith(200));
        $this->assertSame(200, $response->getStatusCode());

        // a full new set of attempts is available again
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $response = $this->limiter->handle($this->request(), $this->respondWith(401));
            $this->assertSame(401, $response->getStatusCode());
        }
    }

    public function testErrorResponseDoesNotResetCounter(): void
    {
        $this->exhaustAttempts();

        $this->expectException(TooManyRequestsHttpException::class);
        $this->limiter->handle($this->request(), $this->respondWith(422));
    }

    public function testOptionsRequestsAreNeitherCountedNorResetting(): void
    {
        $this->exhaustAttempts();

        // a CORS preflight passes freely and its 200 must not clear the counter
        $response = $this->limiter->handle($this->request('OPTIONS'), $this->respondWith(200));
        $this->assertSame(200, $response->getStatusCode());

        $this->expectException(TooManyRequestsHttpException::class);
        $this->limiter->handle($this->request(), $this->respondWith(401));
    }

    private function exhaustAttempts(): void
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $this->limiter->handle($this->request(), $this->respondWith(401));
        }
    }

    private function request(string $method = 'POST'): Request
    {
        return Request::create('/auth/login', $method);
    }

    private function respondWith(int $status): Closure
    {
        return fn (Request $request): Response => new Response('', $status);
    }
}
