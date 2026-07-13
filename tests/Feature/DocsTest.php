<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The API documentation must be reachable without a token and served as raw
 * HTML / YAML (outside the JSON response envelope).
 */
class DocsTest extends TestCase
{
    public function testSwaggerUiIsPublicHtml(): void
    {
        $response = $this->withoutToken()->get('/docs');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $response->assertSee('<title>Photos REST API', false);
        $response->assertSee('swagger-ui', false);
        // it points at the raw spec route, not an inline copy
        $response->assertSee('/docs/openapi.yaml', false);
    }

    public function testOpenApiSpecIsPublicYaml(): void
    {
        $response = $this->withoutToken()->get('/docs/openapi.yaml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/yaml; charset=UTF-8');
        // served verbatim, not wrapped in the {success,data,code} envelope
        $response->assertSee('openapi: 3.0.3', false);
        $response->assertSee('title: Photos REST API', false);
    }
}
