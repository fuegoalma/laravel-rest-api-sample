<?php

namespace Tests\Feature\Exceptions;

use App\Exceptions\ApiExceptionRenderer;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\AppTestCase;

/**
 * The renderer's production behaviour is invisible to the rest of the suite,
 * because .env.testing sets APP_DEBUG=true — so the arms that matter most on
 * a live deployment (a generic message, no stack trace) are only reachable by
 * flipping the flag here.
 */
class ApiExceptionRendererTest extends AppTestCase
{
    private function render(\Throwable $e): array
    {
        $response = (new ApiExceptionRenderer())($e, Request::create('/anything', 'GET'));

        return [$response->getStatusCode(), $response->getData(true), $response->headers];
    }

    public function testAnUnexpectedErrorLeaksNothingWhenDebugIsOff(): void
    {
        config(['app.debug' => false]);

        [$status, $body] = $this->render(new RuntimeException('Connection string: user:hunter2@db'));

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $status);
        $this->assertSame('An unexpected error occurred.', $body['data']['message']);
        $this->assertSame([], $body['data']['error'], 'no file, line or trace in production');
    }

    public function testAnUnexpectedErrorIsDetailedWhenDebugIsOn(): void
    {
        config(['app.debug' => true]);

        [$status, $body] = $this->render(new RuntimeException('the real message'));

        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $status);
        $this->assertSame('the real message', $body['data']['message']);
        $this->assertArrayHasKey('file', $body['data']['error']);
        $this->assertArrayHasKey('line', $body['data']['error']);
        $this->assertArrayHasKey('trace', $body['data']['error']);
    }

    public function testAnAuthenticationFailureIs401(): void
    {
        [$status] = $this->render(new AuthenticationException('nope'));

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $status);
    }

    /**
     * An HTTP exception keeps both its status and its headers — dropping the
     * latter would strip Retry-After off a rate-limit response.
     */
    public function testAnHttpExceptionKeepsItsStatusAndHeaders(): void
    {
        [$status, , $headers] = $this->render(new TooManyRequestsHttpException(30, 'Slow down'));

        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $status);
        $this->assertSame('30', $headers->get('Retry-After'));
    }

    public function testAValidationFailureReportsThePerFieldErrors(): void
    {
        $e = ValidationException::withMessages(['email' => ['The email field is required.']]);

        [$status, $body] = $this->render($e);

        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $status);
        $this->assertSame('An error occurred during execution', $body['data']['message']);
        $this->assertSame(['The email field is required.'], $body['data']['error']['email']);
    }
}
