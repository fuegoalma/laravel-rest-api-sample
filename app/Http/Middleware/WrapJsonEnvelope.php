<?php

namespace App\Http\Middleware;

use App\DTOs\BasicResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every JSON response returned by a controller — success or a manually-set
 * error status (e.g. HealthController's 503) — is wrapped in the
 * {"success", "data", "code"} envelope here, mirroring the original app's
 * ApiSerializer. Uncaught exceptions are rendered by
 * {@see \App\Exceptions\ApiExceptionRenderer} (mirroring the original's
 * JsonErrorHandler split) — but Laravel converts a thrown exception to a
 * Response *inside* the routing pipeline, so that already-enveloped response
 * still flows back out through this middleware's post-$next() phase like any
 * other response. The `isEnveloped()` check makes wrapping idempotent so it
 * isn't double-applied in that case.
 */
class WrapJsonEnvelope
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse && !$this->isEnveloped($response)) {
            $status = $response->getStatusCode();
            $envelope = $status < 400
                ? BasicResponse::success($response->getData(true), $status)
                : BasicResponse::error('An error occurred during execution', (array) $response->getData(true), $status);

            $response->setData($envelope->toArray());
        }

        return $response;
    }

    private function isEnveloped(JsonResponse $response): bool
    {
        $data = $response->getData(true);

        return is_array($data)
            && array_key_exists('success', $data)
            && array_key_exists('data', $data)
            && array_key_exists('code', $data)
            && count($data) === 3;
    }
}
