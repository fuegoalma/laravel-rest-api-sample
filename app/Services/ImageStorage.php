<?php

namespace App\Services;

use App\Contracts\Service\ImageEncoderInterface;
use App\Contracts\Service\ImageStorageInterface;
use App\Exceptions\ImageProcessingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;

/**
 * Names and persists uploaded images; what the bytes look like is the injected
 * {@see ImageEncoderInterface}'s business, and where they live is the injected
 * {@see FilesystemOperator}'s. Neither concern leaks in here, so switching to
 * S3 or to a different codec is a wiring change with no edit to this class.
 *
 * Files are keyed `<subDir>/<fileName>`.
 */
readonly class ImageStorage implements ImageStorageInterface
{
    public function __construct(
        private FilesystemOperator $filesystem,
        private ImageEncoderInterface $encoder,
    ) {
    }

    public function save(UploadedFile $file, string $subDir): string
    {
        $blob = $this->encoder->encode($file->getPathname());

        $fileName = Str::random(40).'.'.$this->encoder->extension();

        try {
            $this->filesystem->write($this->key($subDir, $fileName), $blob);
        } catch (FilesystemException $e) {
            throw new ImageProcessingException('The image could not be saved.', 0, $e);
        }

        return $fileName;
    }

    public function delete(string $subDir, string $fileName): void
    {
        $key = $this->key($subDir, $fileName);
        if ($this->filesystem->fileExists($key)) {
            $this->filesystem->delete($key);
        }
    }

    /**
     * Flattens both halves with basename() so neither a caller-supplied
     * subdirectory nor a stored file name can traverse out of the upload root.
     */
    private function key(string $subDir, string $fileName): string
    {
        return basename($subDir).'/'.basename($fileName);
    }
}
