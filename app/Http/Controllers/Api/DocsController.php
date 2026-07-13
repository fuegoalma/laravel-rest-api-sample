<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the interactive API documentation:
 *  - `GET /docs`              → Swagger UI (HTML)
 *  - `GET /docs/openapi.yaml` → the raw OpenAPI spec
 *
 * The spec in `resources/openapi/openapi.yaml` is the single source of
 * truth; this controller only renders it. Both endpoints are public
 * (documentation must be reachable without a token) and bypass the JSON
 * response envelope — they return plain string/Response content, not a
 * JsonResponse, so {@see \App\Http\Middleware\WrapJsonEnvelope} leaves them
 * untouched.
 */
class DocsController extends Controller
{
    /** Pinned so the docs render deterministically offline caches / audits. */
    private const string SWAGGER_UI_VERSION = '5.17.14';

    public function index(): Response
    {
        return response($this->swaggerUiHtml(), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @throws NotFoundHttpException when the spec file is missing
     */
    public function spec(): Response
    {
        $path = resource_path('openapi/openapi.yaml');
        if (!is_file($path)) {
            throw new NotFoundHttpException('OpenAPI specification not found.');
        }

        return response(file_get_contents($path), 200, ['Content-Type' => 'application/yaml; charset=UTF-8']);
    }

    private function swaggerUiHtml(): string
    {
        $base = 'https://unpkg.com/swagger-ui-dist@'.self::SWAGGER_UI_VERSION;
        $specUrl = route('docs.spec');

        return <<<HTML
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Photos REST API — Docs</title>
            <link rel="stylesheet" href="{$base}/swagger-ui.css">
            <link rel="icon" type="image/png" href="{$base}/favicon-32x32.png" sizes="32x32">
        </head>
        <body>
            <div id="swagger-ui"></div>
            <script src="{$base}/swagger-ui-bundle.js"></script>
            <script src="{$base}/swagger-ui-standalone-preset.js"></script>
            <script>
                window.ui = SwaggerUIBundle({
                    url: "{$specUrl}",
                    dom_id: "#swagger-ui",
                    deepLinking: true,
                    presets: [
                        SwaggerUIBundle.presets.apis,
                        SwaggerUIStandalonePreset,
                    ],
                    layout: "StandaloneLayout",
                    persistAuthorization: true,
                });
            </script>
        </body>
        </html>
        HTML;
    }
}
