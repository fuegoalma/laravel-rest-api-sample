<?php

namespace App\Services;

use App\Contracts\Service\ImageEncoderInterface;
use App\Exceptions\ImageProcessingException;
use Imagick;
use ImagickException;

/**
 * Encodes images to WebP with Imagick, scaled to fit a bounding box.
 *
 * The bounding box and quality have no defaults on purpose: they are a
 * published API contract (see the photo upload description in
 * resources/openapi/openapi.yaml) and live in config/params.php, so a missing
 * binding must fail loudly rather than quietly re-introduce magic numbers here.
 */
final readonly class ImagickWebpEncoder implements ImageEncoderInterface
{
    public function __construct(
        private int $maxWidth,
        private int $maxHeight,
        private int $quality,
    ) {
    }

    public function encode(string $sourcePath): string
    {
        try {
            $image = new Imagick();
            $image->readImage($sourcePath);

            // reduce multi-frame sources (animated gif/webp) to a single frame
            if ($image->getNumberImages() > 1) {
                $image->setIteratorIndex(0);
                $image = $image->getImage();
            }

            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($this->quality);

            // fit within the bounding box, preserving aspect ratio; never upscale
            if ($image->getImageWidth() > $this->maxWidth
                || $image->getImageHeight() > $this->maxHeight
            ) {
                $image->thumbnailImage($this->maxWidth, $this->maxHeight, true);
            }

            return $image->getImageBlob();
        } catch (ImagickException $e) {
            throw new ImageProcessingException('The uploaded file is not a valid image.', 0, $e);
        } finally {
            if (isset($image)) {
                $image->clear();
            }
        }
    }

    public function extension(): string
    {
        return 'webp';
    }
}
