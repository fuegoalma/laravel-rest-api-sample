<?php

namespace Tests\Feature\Services;

use App\Models\Photo;
use App\Services\PhotoUrlBuilder;
use Tests\AppTestCase;

/**
 * The single source of truth for a photo's URL. Two of its branches are
 * unreachable through Photo::getUrl() — an empty file name, and a `source`
 * outside the two constants — so they are driven statically here.
 */
class PhotoUrlBuilderTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['params.base_url' => 'http://example.test']);
    }

    public function testSeededPhotosResolveToTheDefaultImagesDirectory(): void
    {
        $this->assertSame(
            'http://example.test/default-images/a.jpg',
            PhotoUrlBuilder::build('a.jpg', Photo::SOURCE_SEED)
        );
    }

    public function testUploadedPhotosResolveUnderTheirAlbum(): void
    {
        $this->assertSame(
            'http://example.test/uploads/albums/7/b.webp',
            PhotoUrlBuilder::build('b.webp', Photo::SOURCE_PHOTO, 7)
        );
    }

    public function testAnEmptyFileNameHasNoUrl(): void
    {
        $this->assertNull(PhotoUrlBuilder::build('', Photo::SOURCE_PHOTO, 7));
    }

    /**
     * Not reachable via Photo::getUrl(), whose source is always one of the two
     * constants — but the arm must stay: a match without a default would throw
     * UnhandledMatchError, which is a worse failure mode than a fallback path.
     */
    public function testAnUnknownSourceFallsBackToTheDefaultDirectory(): void
    {
        $this->assertSame(
            'http://example.test/uploads/default/c.png',
            PhotoUrlBuilder::build('c.png', 'something-else')
        );
    }

    public function testATrailingSlashOnTheBaseUrlIsNotDoubled(): void
    {
        config(['params.base_url' => 'http://example.test/']);

        $this->assertSame(
            'http://example.test/default-images/d.jpg',
            PhotoUrlBuilder::build('d.jpg', Photo::SOURCE_SEED)
        );
    }
}
