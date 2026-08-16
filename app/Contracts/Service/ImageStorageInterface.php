<?php

namespace App\Contracts\Service;

use App\Exceptions\ImageProcessingException;
use Illuminate\Http\UploadedFile;

interface ImageStorageInterface
{
    /**
     * Encodes the uploaded image through the configured encoder, stores it
     * under <subDir> and returns the generated file name.
     *
     * @throws ImageProcessingException when the file is not a decodable image or cannot be written
     */
    public function save(UploadedFile $file, string $subDir): string;

    /**
     * Removes a stored file; a missing file is not an error.
     */
    public function delete(string $subDir, string $fileName): void;
}
