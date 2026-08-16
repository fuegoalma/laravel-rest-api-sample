<?php

namespace Tests\Unit;

use App\Exceptions\ImageProcessingException;
use App\Models\Album;
use App\Models\Photo;
use App\Contracts\Service\ImageStorageInterface;
use App\Contracts\Repository\AlbumRepositoryInterface;
use App\Contracts\Repository\PhotoRepositoryInterface;
use App\Services\PhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\AppTestCase;

/**
 * On AppTestCase, not UnitTestCase: createInAlbum() translates ImageProcessingException via ValidationException::withMessages(), which resolves the validator binding internally — a container dependency that is invisible from the imports.
 */
class PhotoServiceTest extends AppTestCase
{
    private PhotoRepositoryInterface $photos;

    private AlbumRepositoryInterface $albums;

    private ImageStorageInterface $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // The album repository is only ever asked whether the album exists, so
        // it stays a stub; the other two are passed in per test by whichever
        // test actually verifies them.
        $this->albums = $this->createStub(AlbumRepositoryInterface::class);
        $this->photos = $this->createStub(PhotoRepositoryInterface::class);
        $this->storage = $this->createStub(ImageStorageInterface::class);
    }

    private function service(?PhotoRepositoryInterface $photos = null, ?ImageStorageInterface $storage = null): PhotoService
    {
        return new PhotoService($photos ?? $this->photos, $this->albums, $storage ?? $this->storage);
    }

    private function albumExists(int $id): void
    {
        $this->albums->method('findById')->willReturn($this->album($id));
    }

    private function albumMissing(): void
    {
        $this->albums->method('findById')->willReturn(null);
    }

    // ==================== getByAlbum ====================

    public function testGetByAlbumReturnsDataProviderWhenAlbumExists(): void
    {
        $this->albumExists(1);

        $paginator = new LengthAwarePaginator([], 0, 20);
        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->once())
            ->method('getAllDP')
            ->with($this->callback(
                fn ($criteria) => $criteria->scope === ['album_id' => 1]
            ))
            ->willReturn($paginator);

        $this->assertSame($paginator, $this->service($photos)->getByAlbum(1));
    }

    public function testGetByAlbumThrowsNotFoundWhenAlbumMissing(): void
    {
        $this->albumMissing();

        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->never())->method('getAllDP');

        $this->expectException(NotFoundHttpException::class);
        $this->service($photos)->getByAlbum(99999);
    }

    // ==================== createInAlbum ====================

    public function testCreateInAlbumProcessesFileAndBuildsPhoto(): void
    {
        $this->albumExists(7);

        $file = $this->createStub(UploadedFile::class);
        $storage = $this->createMock(ImageStorageInterface::class);
        $storage->expects($this->once())
            ->method('save')
            ->with($file, '7')
            ->willReturn('generated.webp');

        $result = $this->service(storage: $storage)->createInAlbum(7, 'Sunset', $file);

        $this->assertInstanceOf(Photo::class, $result);
        $this->assertSame(7, $result->album_id);
        $this->assertSame('Sunset', $result->title);
        $this->assertSame('generated.webp', $result->file_name);
        $this->assertSame(Photo::SOURCE_PHOTO, $result->source);
    }

    public function testCreateInAlbumThrowsNotFoundWhenAlbumMissing(): void
    {
        $this->albumMissing();

        $storage = $this->createMock(ImageStorageInterface::class);
        $storage->expects($this->never())->method('save');

        $this->expectException(NotFoundHttpException::class);
        $this->service(storage: $storage)->createInAlbum(99999, 'X', $this->createStub(UploadedFile::class));
    }

    public function testCreateInAlbumThrowsValidationExceptionWhenImageInvalid(): void
    {
        $this->albumExists(1);
        $this->storage->method('save')->willThrowException(new ImageProcessingException('bad image'));

        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->expects($this->never())->method('save');

        $this->expectException(ValidationException::class);
        $this->service($photos)->createInAlbum(1, 'Broken', $this->createStub(UploadedFile::class));
    }

    /**
     * The file is stored before the row is written, so a failing insert would
     * otherwise leave an orphan on disk that nothing ever reclaims.
     */
    public function testCreateInAlbumDeletesTheStoredFileWhenThePhotoRowCannotBeSaved(): void
    {
        $this->albumExists(1);
        $this->photos->method('save')->willThrowException(new \RuntimeException('db is down'));

        $storage = $this->createMock(ImageStorageInterface::class);
        $storage->method('save')->willReturn('stored.webp');
        $storage->expects($this->once())->method('delete')->with('1', 'stored.webp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('db is down');

        $this->service(storage: $storage)->createInAlbum(1, 'Doomed', $this->createStub(UploadedFile::class));
    }

    // ==================== delete ====================

    public function testDeleteRemovesRecordAndFile(): void
    {
        $photo = new Photo();
        $photo->id = 1;
        $photo->album_id = 5;
        $photo->file_name = 'p.webp';
        $photo->source = Photo::SOURCE_PHOTO;

        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->method('findById')->with(1)->willReturn($photo);
        $photos->expects($this->once())->method('delete')->with($photo)->willReturn(true);

        $storage = $this->createMock(ImageStorageInterface::class);
        $storage->expects($this->once())->method('delete')->with('5', 'p.webp');

        $this->service($photos, $storage)->delete(1);
    }

    public function testDeleteThrowsNotFoundWhenPhotoMissing(): void
    {
        $photos = $this->createMock(PhotoRepositoryInterface::class);
        $photos->method('findById')->with(99999)->willReturn(null);
        $photos->expects($this->never())->method('delete');

        $storage = $this->createMock(ImageStorageInterface::class);
        $storage->expects($this->never())->method('delete');

        $this->expectException(NotFoundHttpException::class);
        $this->service($photos, $storage)->delete(99999);
    }

    private function album(int $id): Album
    {
        $album = new Album();
        $album->id = $id;

        return $album;
    }
}
