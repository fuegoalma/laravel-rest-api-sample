<?php

namespace App\Http\Middleware;

use App\Contracts\Service\JwtServiceInterface;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every resource endpoint requires `Authorization: Bearer <token>`. The token
 * is a stateless HS256 JWT (see JwtService): the user is resolved from its
 * `sub` claim, nothing is stored in / checked against the DB session state.
 * OPTIONS preflight requests are never authenticated (they're handled by
 * Laravel's global CORS middleware before routes with `except` semantics
 * matter, but this guard keeps the middleware itself preflight-safe too).
 */
class JwtAuthenticate
{
    public function __construct(
        private readonly JwtServiceInterface $jwt,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $token = $request->bearerToken();
        $userId = $token === null ? null : $this->jwt->getUserId($token);
        $user = $userId === null ? null : User::find($userId);

        if ($user === null) {
            throw new AuthenticationException('Your request was made with invalid credentials.');
        }

        $request->setUserResolver(static fn () => $user);
        auth()->setUser($user);

        return $next($request);
    }
}
