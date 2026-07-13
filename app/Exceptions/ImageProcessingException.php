<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an uploaded file cannot be decoded as an image, or the
 * resulting file cannot be written to storage.
 */
class ImageProcessingException extends RuntimeException
{
}
