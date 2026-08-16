<?php

namespace Tests\Feature\Services;

use App\Contracts\Service\ImageEncoderInterface;
use App\Exceptions\ImageProcessingException;
use App\Services\ImagickWebpEncoder;
use Imagick;
use Tests\AppTestCase;

/**
 * The encoder half of the upload seam: real Imagick, real bytes, no storage.
 *
 * Assertions are on the decoded output's dimensions and format, never on the
 * encoded byte size — that varies with the ImageMagick build, and the sibling
 * Yii2 project had exactly such a test pass locally and fail on the CI runner.
 */
class ImagickWebpEncoderTest extends AppTestCase
{
    /** @var list<string> */
    private array $fixtures = [];

    protected function tearDown(): void
    {
        foreach ($this->fixtures as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function imageFixture(int $width, int $height, string $format = 'png'): string
    {
        $image = new Imagick();
        $image->newImage($width, $height, 'red', $format);
        $path = tempnam(sys_get_temp_dir(), 'enc').'.'.$format;
        $image->writeImage($path);
        $image->clear();

        return $this->fixtures[] = $path;
    }

    private function animatedGifFixture(int $width, int $height): string
    {
        $image = new Imagick();

        foreach (['red', 'blue', 'green'] as $colour) {
            $frame = new Imagick();
            $frame->newImage($width, $height, $colour, 'gif');
            $image->addImage($frame);
        }

        $path = tempnam(sys_get_temp_dir(), 'anim').'.gif';
        $image->writeImages($path, true);
        $image->clear();

        return $this->fixtures[] = $path;
    }

    private function notAnImageFixture(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fake').'.png';
        file_put_contents($path, 'this is plain text wearing a .png extension');

        return $this->fixtures[] = $path;
    }

    /** @return array{0:int,1:int,2:string} width, height, format */
    private function inspect(string $bytes): array
    {
        $image = new Imagick();
        $image->readImageBlob($bytes);
        $result = [$image->getImageWidth(), $image->getImageHeight(), strtolower($image->getImageFormat())];
        $image->clear();

        return $result;
    }

    private function encoder(int $maxWidth = 500, int $maxHeight = 500, int $quality = 80): ImagickWebpEncoder
    {
        return new ImagickWebpEncoder($maxWidth, $maxHeight, $quality);
    }

    public function testEncodesToWebp(): void
    {
        [, , $format] = $this->inspect($this->encoder()->encode($this->imageFixture(100, 100)));

        $this->assertSame('webp', $format);
        $this->assertSame('webp', $this->encoder()->extension());
    }

    public function testScalesAnOversizedImageDownToTheBoundingBox(): void
    {
        [$width, $height] = $this->inspect($this->encoder()->encode($this->imageFixture(1200, 600)));

        $this->assertSame(500, $width);
        $this->assertSame(250, $height, 'aspect ratio must be preserved');
    }

    public function testNeverUpscalesASmallImage(): void
    {
        [$width, $height] = $this->inspect($this->encoder()->encode($this->imageFixture(80, 40)));

        $this->assertSame(80, $width);
        $this->assertSame(40, $height);
    }

    public function testFlattensAMultiFrameSourceToItsFirstFrame(): void
    {
        $bytes = $this->encoder()->encode($this->animatedGifFixture(60, 60));

        $image = new Imagick();
        $image->readImageBlob($bytes);
        $frames = $image->getNumberImages();
        $image->clear();

        $this->assertSame(1, $frames);
    }

    public function testRejectsAFileThatIsNotADecodableImage(): void
    {
        $this->expectException(ImageProcessingException::class);
        $this->expectExceptionMessage('The uploaded file is not a valid image.');

        $this->encoder()->encode($this->notAnImageFixture());
    }

    /**
     * Pins that the bounding box is read from the object rather than baked in,
     * which is what catches the params.php -> AppServiceProvider wiring going
     * dead.
     */
    public function testBoundingBoxIsTakenFromTheConstructorArguments(): void
    {
        [$width, $height] = $this->inspect(
            $this->encoder(maxWidth: 40, maxHeight: 40, quality: 50)->encode($this->imageFixture(200, 100))
        );

        $this->assertSame(40, $width);
        $this->assertSame(20, $height);
    }

    public function testContainerBuildsTheEncoderFromConfiguredParams(): void
    {
        config([
            'params.photo_max_width' => 64,
            'params.photo_max_height' => 64,
            'params.photo_quality' => 70,
        ]);

        $encoder = $this->app->make(ImageEncoderInterface::class);
        [$width, $height] = $this->inspect($encoder->encode($this->imageFixture(256, 128)));

        $this->assertSame(64, $width);
        $this->assertSame(32, $height);
    }
}
