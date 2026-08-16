<?php

namespace Tests\Feature\Http;

use App\Contracts\Service\JwtServiceInterface;
use App\Http\Middleware\JwtAuthenticate;
use App\Http\Middleware\WrapJsonEnvelope;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * Middleware branches that no endpoint test can reach, driven by calling
 * handle() directly.
 */
class MiddlewareTest extends TestCase
{
    private function jwtMiddleware(): JwtAuthenticate
    {
        return new JwtAuthenticate(app(JwtServiceInterface::class));
    }

    /**
     * Unreachable through an HTTP test: Laravel's global HandleCors middleware
     * answers a preflight before route middleware runs, and config/cors.php
     * matches every path. The guard still has to be here, so that the
     * middleware stays preflight-safe on its own terms.
     */
    public function testPreflightRequestsSkipAuthenticationEntirely(): void
    {
        $request = Request::create('/users', 'OPTIONS');

        $response = $this->jwtMiddleware()->handle($request, static fn () => new Response('passed through'));

        $this->assertSame('passed through', $response->getContent());
        $this->assertNull($request->user());
    }

    public function testARequestWithoutABearerTokenIsRejected(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->jwtMiddleware()->handle(Request::create('/users', 'GET'), static fn () => new Response());
    }

    public function testAWellFormedTokenForADeletedUserIsRejected(): void
    {
        $token = app(JwtServiceInterface::class)->issue(999999);
        $request = Request::create('/users', 'GET');
        $request->headers->set('Authorization', 'Bearer '.$token);

        $this->expectException(AuthenticationException::class);

        $this->jwtMiddleware()->handle($request, static fn () => new Response());
    }

    public function testAValidTokenResolvesTheUserOntoTheRequest(): void
    {
        $token = app(JwtServiceInterface::class)->issue($this->authUserId);
        $request = Request::create('/users', 'GET');
        $request->headers->set('Authorization', 'Bearer '.$token);

        $this->jwtMiddleware()->handle($request, static fn () => new Response());

        $this->assertSame($this->authUserId, $request->user()->id);
    }

    /**
     * An error status set on a JsonResponse rather than thrown — the path
     * HealthController's 503 takes. Endpoint tests only ever reach the success
     * branch or the exception renderer, never this one.
     */
    public function testAnErrorStatusJsonResponseIsWrappedInTheErrorEnvelope(): void
    {
        $response = (new WrapJsonEnvelope())->handle(
            Request::create('/anything', 'GET'),
            static fn () => new JsonResponse(['detail' => 'nope'], 503)
        );

        $this->assertSame([
            'success' => false,
            'data' => ['message' => 'An error occurred during execution', 'error' => ['detail' => 'nope']],
            'code' => 503,
        ], $response->getData(true));
    }

    public function testASuccessJsonResponseIsWrappedInTheSuccessEnvelope(): void
    {
        $response = (new WrapJsonEnvelope())->handle(
            Request::create('/anything', 'GET'),
            static fn () => new JsonResponse(['id' => 1], 201)
        );

        $this->assertSame(
            ['success' => true, 'data' => ['id' => 1], 'code' => 201],
            $response->getData(true)
        );
    }

    public function testAnAlreadyEnvelopedResponseIsLeftAlone(): void
    {
        $enveloped = ['success' => true, 'data' => ['id' => 1], 'code' => 200];

        $response = (new WrapJsonEnvelope())->handle(
            Request::create('/anything', 'GET'),
            static fn () => new JsonResponse($enveloped, 200)
        );

        $this->assertSame($enveloped, $response->getData(true));
    }

    /**
     * The count() clause of the envelope check: a body that happens to carry
     * all three keys plus a fourth is not an envelope, and must still be
     * wrapped rather than passed through as one.
     */
    public function testABodyWithTheEnvelopeKeysPlusAnExtraOneIsStillWrapped(): void
    {
        $body = ['success' => true, 'data' => [], 'code' => 200, 'extra' => 'x'];

        $response = (new WrapJsonEnvelope())->handle(
            Request::create('/anything', 'GET'),
            static fn () => new JsonResponse($body, 200)
        );

        $this->assertSame(['success' => true, 'data' => $body, 'code' => 200], $response->getData(true));
    }

    public function testANonJsonResponsePassesThroughUntouched(): void
    {
        $response = (new WrapJsonEnvelope())->handle(
            Request::create('/docs', 'GET'),
            static fn () => new Response('<html></html>')
        );

        $this->assertSame('<html></html>', $response->getContent());
    }
}
