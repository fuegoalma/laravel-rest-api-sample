<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\PhotoServiceInterface;
use App\Http\Controllers\Api\Concerns\AlbumVisibilityTrait;
use App\Http\Requests\Photo\PhotoCreateRequest;
use App\Http\Requests\Photo\PhotoSearchRequest;
use App\Http\Requests\Photo\PhotoUpdateRequest;
use App\Http\Resources\PhotoResource;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class PhotosController extends ApiController
{
    use AlbumVisibilityTrait;

    public function __construct(
        private readonly PhotoServiceInterface $photoService,
        AccessControlInterface $access,
    ) {
        parent::__construct($photoService, $access);
    }

    /**
     * Photos are always listed within their album; there is no flat
     * photo collection (the route always supplies an album id).
     */
    public function index(int $albumId, PhotoSearchRequest $request): JsonResponse
    {
        $album = $this->photoService->findAlbumOrFail($albumId);
        $this->requireVisibleAlbum($album);
        $this->access->requireOn('photo.view', $album);

        return $this->paginatedResponse($this->photoService->getByAlbum($albumId, $request->criteria()));
    }

    public function store(int $albumId, PhotoCreateRequest $request): JsonResponse
    {
        $album = $this->photoService->findAlbumOrFail($albumId);
        $this->requireVisibleAlbum($album);
        $this->access->requireOn('photo.create', $album);

        $photo = $this->photoService->createInAlbum($albumId, (string) $request->validated('title'), $request->file('file'));

        return response()->json($this->resource($photo), 201);
    }

    /** view/delete use the generic base actions; update needs its own
     *  FormRequest type-hint, so — unlike the original — it can't be
     *  inherited unchanged from the abstract base controller.
     */
    public function update(int $id, PhotoUpdateRequest $request): JsonResource
    {
        $photo = $this->photoService->findOrFail($id);
        $this->requireMemberAccess('update', $photo);

        return $this->resource($this->photoService->update($id, $request->validated()));
    }

    protected function accessResource(): string
    {
        return 'photo';
    }

    /**
     * A photo is only as visible as its album: photos of a soft-deleted
     * album are a 404 outside the review audience.
     */
    protected function assertVisible(Model $model): void
    {
        /** @var Photo $model */
        $this->requireVisibleAlbum($model->album);
    }

    protected function resource(Model $model): JsonResource
    {
        return new PhotoResource($model);
    }
}
