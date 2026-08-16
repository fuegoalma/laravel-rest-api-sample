<?php

namespace Tests\Unit\Services;

use App\Contracts\Service\ImageEncoderInterface;
use App\Exceptions\ImageProcessingException;
use App\Services\ImageStorage;
use Illuminate\Http\UploadedFile;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToWriteFile;
use Tests\UnitTestCase;

/**
 * Storage is naming and persistence only — no Imagick, no real image bytes,
 * not a single file touched. That is the whole point of the encoder seam: if
 * a test in this class ever needs a decodable image, the seam has been broken.
 */
class ImageStorageTest extends UnitTestCase
{
    private FilesystemOperator $filesystem;

    private string $sourcePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = $this->createMock(FilesystemOperator::class);

        // UploadedFile refuses to wrap a path that does not exist, so the
        // fixture has to be a real file — but nothing ever reads it: the
        // encoder is faked, and its bytes are what gets stored.
        $this->sourcePath = tempnam(sys_get_temp_dir(), 'upl');
    }

    protected function tearDown(): void
    {
        @unlink($this->sourcePath);

        parent::tearDown();
    }

    private function storage(string $bytes = 'encoded-bytes', string $extension = 'webp'): ImageStorage
    {
        return new ImageStorage($this->filesystem, new class ($bytes, $extension) implements ImageEncoderInterface {
            public function __construct(private string $bytes, private string $extension)
            {
            }

            public function encode(string $sourcePath): string
            {
                return $this->bytes;
            }

            public function extension(): string
            {
                return $this->extension;
            }
        });
    }

    private function upload(): UploadedFile
    {
        return new UploadedFile($this->sourcePath, 'whatever.jpg', null, null, true);
    }

    public function testSaveWritesTheEncodedBytesUnderTheSubDirectory(): void
    {
        $this->filesystem->expects($this->once())
            ->method('write')
            ->with($this->matchesRegularExpression('#^7/[A-Za-z0-9]{40}\.webp$#'), 'encoded-bytes');

        $fileName = $this->storage()->save($this->upload(), '7');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.webp$/', $fileName);
    }

    /**
     * The extension is the encoder's to declare, not a literal in the storage
     * class — otherwise swapping the encoder would silently mislabel files.
     */
    public function testFileExtensionComesFromTheEncoder(): void
    {
        $this->filesystem->expects($this->once())
            ->method('write')
            ->with($this->stringEndsWith('.avif'));

        $fileName = $this->storage(extension: 'avif')->save($this->upload(), '7');

        $this->assertStringEndsWith('.avif', $fileName);
    }

    public function testSaveTranslatesAFilesystemFailureIntoImageProcessingException(): void
    {
        $this->filesystem->expects($this->once())
            ->method('write')
            ->willThrowException(UnableToWriteFile::atLocation('7/x.webp'));

        $this->expectException(ImageProcessingException::class);
        $this->expectExceptionMessage('The image could not be saved.');

        $this->storage()->save($this->upload(), '7');
    }

    /**
     * basename() on both halves of the key is a path-traversal guard: a
     * subdirectory of '../../etc' must not let a write escape the upload root.
     */
    public function testKeyIsFlattenedSoTheSubDirectoryCannotTraverseUpwards(): void
    {
        $this->filesystem->expects($this->once())
            ->method('write')
            ->with($this->stringStartsWith('etc/'));

        $this->storage()->save($this->upload(), '../../etc');
    }

    public function testDeleteRemovesAnExistingFile(): void
    {
        $this->filesystem->method('fileExists')->with('7/a.webp')->willReturn(true);
        $this->filesystem->expects($this->once())->method('delete')->with('7/a.webp');

        $this->storage()->delete('7', 'a.webp');
    }

    public function testDeleteIsANoOpWhenTheFileIsAlreadyGone(): void
    {
        $this->filesystem->method('fileExists')->willReturn(false);
        $this->filesystem->expects($this->never())->method('delete');

        $this->storage()->delete('7', 'a.webp');
    }

    public function testDeleteAlsoFlattensTheKey(): void
    {
        $this->filesystem->expects($this->once())
            ->method('fileExists')
            ->with('etc/passwd')
            ->willReturn(false);

        $this->storage()->delete('../../etc', '../passwd');
    }
}
