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
        $this->requireAlbumAccess($albumId, 'photo.view');

        return $this->paginatedResponse($this->photoService->getByAlbum($albumId, $request->criteria()));
    }

    public function store(int $albumId, PhotoCreateRequest $request): JsonResponse
    {
        $this->requireAlbumAccess($albumId, 'photo.create');

        return $this->createdResponse(
            $this->photoService->createInAlbum($albumId, (string) $request->validated('title'), $request->file('file'))
        );
    }

    /** view/delete use the generic base actions; update needs its own
     *  FormRequest type-hint, so — unlike the original — it can't be
     *  inherited unchanged from the abstract base controller.
     */
    public function update(int $id, PhotoUpdateRequest $request): JsonResource
    {
        return $this->updateResponse($id, $request->validated());
    }

    /**
     * The gate every album-nested action shares: the album must exist, be
     * visible to the caller, and permit the ability being attempted. Photo
     * permissions are checked against the *album* — that is what carries the
     * ownership the implicit own-abilities are resolved from.
     */
    private function requireAlbumAccess(int $albumId, string $ability): void
    {
        $album = $this->photoService->findAlbumOrFail($albumId);
        $this->requireVisibleAlbum($album);
        $this->access->requireOn($ability, $album);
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
