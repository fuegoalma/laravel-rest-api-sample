<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\DocsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\AppTestCase;

/**
 * The spec file is committed, so DocsTest can only ever see it present. The
 * missing-file branch matters on a --no-dev production image, where a botched
 * build could leave resources/ out: it must 404 rather than serve an empty
 * document that a client would try to parse.
 */
class DocsMissingSpecTest extends AppTestCase
{
    public function testServingTheSpecFailsLoudlyWhenTheFileIsMissing(): void
    {
        // resource_path() is derived from the app's base path, so pointing the
        // app at an empty directory is what makes the file absent.
        $this->app->setBasePath('/nonexistent-base-path');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('OpenAPI specification not found.');

        (new DocsController())->spec();
    }
}
