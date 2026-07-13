<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Brute-force protection for public endpoints: a cache-backed rate limiter
 * counting attempts per client IP, with an independent counter per action
 * (the cache key includes the route name). Every request increments the
 * counter and refreshes the window, so the limit only clears after a full
 * quiet window; a response below 400 (e.g. a successful login) resets the
 * counter early. CORS preflight OPTIONS requests are never throttled.
 */
class LoginRateLimiter
{
    public function __construct(
        private readonly int $maxAttempts = 5,
        private readonly int $window = 60,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $key = $this->cacheKey($request);
        $attempts = (int) Cache::get($key, 0);

        if ($attempts >= $this->maxAttempts) {
            throw new TooManyRequestsHttpException($this->window, 'Too many attempts. Please try again later.');
        }

        Cache::put($key, $attempts + 1, $this->window);

        /** @var Response $response */
        $response = $next($request);

        // failed attempts never reach this point with a success status: bad
        // credentials throw a 401 and validation failures throw a 422
        if ($response->getStatusCode() < 400) {
            Cache::forget($key);
        }

        return $response;
    }

    private function cacheKey(Request $request): string
    {
        return implode(':', [
            self::class,
            $request->route()?->getName() ?? $request->path(),
            $request->ip() ?? 'unknown',
        ]);
    }
}
