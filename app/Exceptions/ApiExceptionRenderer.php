<?php

namespace App\Exceptions;

use App\DTOs\BasicResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every uncaught exception on an API route in the same
 * {"success": false, "data": {"message": ..., "error": ...}, "code": ...}
 * envelope successful responses get from {@see \App\Http\Middleware\WrapJsonEnvelope}.
 *
 * Two shapes, mirroring the original Yii2 app's split between its
 * ApiSerializer (validation-style 422s) and JsonErrorHandler (everything
 * else):
 *  - ValidationException: message stays generic, `error` is the field =>
 *    messages map so clients can render per-field feedback.
 *  - Every other exception: message is the exception's own message, `error`
 *    carries file/line/trace only when APP_DEBUG is on (never in production).
 */
class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return $this->respond('An error occurred during execution', $e->errors(), $e->status);
        }

        $status = match (true) {
            $e instanceof AuthenticationException => Response::HTTP_UNAUTHORIZED,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };

        $message = $status === Response::HTTP_INTERNAL_SERVER_ERROR && !config('app.debug')
            ? 'An unexpected error occurred.'
            : $e->getMessage();

        $error = config('app.debug')
            ? ['file' => $e->getFile(), 'line' => $e->getLine(), 'trace' => explode("\n", $e->getTraceAsString())]
            : [];

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return $this->respond($message, $error, $status, $headers);
    }

    private function respond(string $message, array $error, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse(
            BasicResponse::error($message, $error, $status)->toArray(),
            $status,
            $headers
        );
    }
}
