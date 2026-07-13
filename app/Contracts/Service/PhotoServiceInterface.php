<?php

namespace App\Contracts\Service;

use App\DTOs\SearchCriteria;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

interface PhotoServiceInterface extends ApiServiceInterface
{
    /**
     * The parent album of the nested photo routes; controllers need the model
     * itself to run visibility and ownership checks against it.
     *
     * @throws NotFoundHttpException when the album does not exist
     */
    public function findAlbumOrFail(int $albumId): Album;

    /**
     * Photos are only ever listed within an album.
     */
    public function getByAlbum(int $albumId, ?SearchCriteria $criteria = null): LengthAwarePaginator;

    /**
     * Stores the uploaded image and creates a photo in the given album.
     * File presence is guaranteed by the form request, so the file is required here.
     */
    public function createInAlbum(int $albumId, string $title, UploadedFile $file): Photo;
}
