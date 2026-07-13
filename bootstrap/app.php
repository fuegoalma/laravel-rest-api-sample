<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\JwtAuthenticate;
use App\Http\Middleware\LoginRateLimiter;
use App\Http\Middleware\WrapJsonEnvelope;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'jwt.auth' => JwtAuthenticate::class,
            'login.throttle' => LoginRateLimiter::class,
        ]);

        // every JSON success response gets the {success,data,code} envelope;
        // errors are built by the exception renderer below instead
        $middleware->api(append: [WrapJsonEnvelope::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => ! $request->is('up'),
        );

        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('up')) {
                return app(ApiExceptionRenderer::class)($e, $request);
            }
        });
    })->create();
