<?php

namespace App\Services;

use App\Contracts\Repository\AlbumRepositoryInterface;
use App\Contracts\Repository\PhotoRepositoryInterface;
use App\Contracts\Service\ImageStorageInterface;
use App\Contracts\Service\PhotoServiceInterface;
use App\DTOs\SearchCriteria;
use App\Exceptions\ImageProcessingException;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class PhotoService extends BaseCrudService implements PhotoServiceInterface
{
    public function __construct(
        PhotoRepositoryInterface $repository,
        private AlbumRepositoryInterface $albumRepository,
        private ImageStorageInterface $imageStorage,
    ) {
        parent::__construct($repository);
    }

    protected function modelClass(): string
    {
        return Photo::class;
    }

    /**
     * @throws NotFoundHttpException when the album does not exist
     */
    public function findAlbumOrFail(int $albumId): Album
    {
        /** @var ?Album $album */
        $album = $this->albumRepository->findById($albumId);

        if ($album === null) {
            throw new NotFoundHttpException('Album not found');
        }

        return $album;
    }

    /**
     * @throws NotFoundHttpException when the album does not exist
     */
    public function getByAlbum(int $albumId, ?SearchCriteria $criteria = null): LengthAwarePaginator
    {
        $this->findAlbumOrFail($albumId);

        $criteria = ($criteria ?? new SearchCriteria())->withScope(['album_id' => $albumId]);

        return $this->repository->getAllDP($criteria);
    }

    /**
     * @throws NotFoundHttpException when the album does not exist
     * @throws ValidationException when the file cannot be decoded as an image
     */
    public function createInAlbum(int $albumId, string $title, UploadedFile $file): Photo
    {
        $this->findAlbumOrFail($albumId);

        try {
            $fileName = $this->imageStorage->save($file, (string) $albumId);
        } catch (ImageProcessingException $e) {
            throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
        }

        $photo = new Photo([
            'album_id' => $albumId,
            'title' => $title,
            'source' => Photo::SOURCE_PHOTO,
            'file_name' => $fileName,
        ]);

        try {
            $this->repository->save($photo);
        } catch (\Throwable $e) {
            // don't leave an orphan file when the record can't be persisted
            $this->imageStorage->delete((string) $albumId, $fileName);
            throw $e;
        }

        return $photo;
    }

    /**
     * Deletes the record together with its stored image file.
     *
     * @throws NotFoundHttpException
     */
    public function delete(int $id): void
    {
        /** @var Photo $photo */
        $photo = $this->findOrFail($id);

        $this->repository->delete($photo);
        $this->imageStorage->delete((string) $photo->album_id, $photo->file_name);
    }
}
