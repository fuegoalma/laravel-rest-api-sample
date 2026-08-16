<?php

namespace Tests\Unit;

use App\Exceptions\ImageProcessingException;
use App\Models\Album;
use App\Models\Photo;
use App\Repositories\AlbumRepository;
use App\Repositories\PhotoRepository;
use App\Contracts\Service\ImageStorageInterface;
use App\Services\PhotoService;
use Tests\AppTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * On AppTestCase, not UnitTestCase: createInAlbum() translates ImageProcessingException via ValidationException::withMessages(), which resolves the validator binding internally — a container dependency that is invisible from the imports.
 */
class PhotoServiceTest extends AppTestCase
{
    private PhotoService $service;
    private PhotoRepository $photoRepository;
    private AlbumRepository $albumRepository;
    private ImageStorageInterface $imageStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->photoRepository = $this->createMock(PhotoRepository::class);
        $this->albumRepository = $this->createMock(AlbumRepository::class);
        $this->imageStorage = $this->createMock(ImageStorageInterface::class);
        $this->service = new PhotoService(
            $this->photoRepository,
            $this->albumRepository,
            $this->imageStorage,
        );
    }

    // ==================== getByAlbum ====================

    public function testGetByAlbumReturnsDataProviderWhenAlbumExists(): void
    {
        $this->albumRepository
            ->method('findById')
            ->with(1)
            ->willReturn($this->album(1));

        $paginator = new LengthAwarePaginator([], 0, 20);
        $this->photoRepository
            ->expects($this->once())
            ->method('getAllDP')
            ->with($this->callback(
                fn ($criteria) => $criteria->scope === ['album_id' => 1]
            ))
            ->willReturn($paginator);

        $this->assertSame($paginator, $this->service->getByAlbum(1));
    }

    public function testGetByAlbumThrowsNotFoundWhenAlbumMissing(): void
    {
        $this->albumRepository->method('findById')->with(99999)->willReturn(null);
        $this->photoRepository->expects($this->never())->method('getAllDP');

        $this->expectException(NotFoundHttpException::class);
        $this->service->getByAlbum(99999);
    }

    // ==================== createInAlbum ====================

    public function testCreateInAlbumProcessesFileAndBuildsPhoto(): void
    {
        $this->albumRepository->method('findById')->with(7)->willReturn($this->album(7));

        $file = $this->createMock(UploadedFile::class);
        $this->imageStorage
            ->expects($this->once())
            ->method('save')
            ->with($file, '7')
            ->willReturn('generated.webp');

        $result = $this->service->createInAlbum(7, 'Sunset', $file);

        $this->assertInstanceOf(Photo::class, $result);
        $this->assertSame(7, $result->album_id);
        $this->assertSame('Sunset', $result->title);
        $this->assertSame('generated.webp', $result->file_name);
        $this->assertSame(Photo::SOURCE_PHOTO, $result->source);
    }

    public function testCreateInAlbumThrowsNotFoundWhenAlbumMissing(): void
    {
        $this->albumRepository->method('findById')->with(99999)->willReturn(null);
        $this->imageStorage->expects($this->never())->method('save');

        $this->expectException(NotFoundHttpException::class);
        $this->service->createInAlbum(99999, 'X', $this->createMock(UploadedFile::class));
    }

    public function testCreateInAlbumThrowsValidationExceptionWhenImageInvalid(): void
    {
        $this->albumRepository->method('findById')->with(1)->willReturn($this->album(1));
        $this->photoRepository->expects($this->never())->method('save');
        $this->imageStorage
            ->method('save')
            ->willThrowException(new ImageProcessingException('bad image'));

        $this->expectException(ValidationException::class);
        $this->service->createInAlbum(1, 'Broken', $this->createMock(UploadedFile::class));
    }

    /**
     * The file is stored before the row is written, so a failing insert would
     * otherwise leave an orphan on disk that nothing ever reclaims.
     */
    public function testCreateInAlbumDeletesTheStoredFileWhenThePhotoRowCannotBeSaved(): void
    {
        $this->albumRepository->method('findById')->with(1)->willReturn($this->album(1));
        $this->imageStorage->method('save')->willReturn('stored.webp');
        $this->photoRepository->method('save')->willThrowException(new \RuntimeException('db is down'));

        $this->imageStorage->expects($this->once())->method('delete')->with('1', 'stored.webp');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('db is down');

        $this->service->createInAlbum(1, 'Doomed', $this->createMock(UploadedFile::class));
    }

    // ==================== delete ====================

    public function testDeleteRemovesRecordAndFile(): void
    {
        $photo = new Photo();
        $photo->id = 1;
        $photo->album_id = 5;
        $photo->file_name = 'p.webp';
        $photo->source = Photo::SOURCE_PHOTO;

        $this->photoRepository->method('findById')->with(1)->willReturn($photo);
        $this->photoRepository->expects($this->once())->method('delete')->with($photo)->willReturn(true);
        $this->imageStorage->expects($this->once())->method('delete')->with('5', 'p.webp');

        $this->service->delete(1);
    }

    public function testDeleteThrowsNotFoundWhenPhotoMissing(): void
    {
        $this->photoRepository->method('findById')->with(99999)->willReturn(null);
        $this->photoRepository->expects($this->never())->method('delete');
        $this->imageStorage->expects($this->never())->method('delete');

        $this->expectException(NotFoundHttpException::class);
        $this->service->delete(99999);
    }

    private function album(int $id): Album
    {
        $album = new Album();
        $album->id = $id;

        return $album;
    }
}
