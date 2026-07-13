<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\AlbumServiceInterface;
use App\DTOs\AlbumViewResponse;
use App\Http\Controllers\Api\Concerns\AlbumVisibilityTrait;
use App\Http\Requests\Album\AlbumCreateRequest;
use App\Http\Requests\Album\AlbumSearchRequest;
use App\Http\Requests\Album\AlbumSoftDeleteRequest;
use App\Http\Requests\Album\AlbumUpdateRequest;
use App\Http\Resources\AlbumResource;
use App\Models\Album;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class AlbumsController extends ApiController
{
    use AlbumVisibilityTrait;

    public function __construct(
        private readonly AlbumServiceInterface $albumService,
        AccessControlInterface $access,
    ) {
        parent::__construct($albumService, $access);
    }

    /**
     * The admin/moderator listing: requires `album.index.any`. Soft-deleted
     * albums are the review queue — hidden unless explicitly requested via
     * the `is_deleted` filter.
     */
    public function index(AlbumSearchRequest $request): JsonResponse
    {
        $this->requireCollectionAccess('index');

        $criteria = $request->criteria();
        if (!$request->isDeletedRequested()) {
            $criteria = $criteria->withScope(['is_deleted' => 0]);
        }

        return $this->paginatedResponse($this->albumService->getAll($criteria));
    }

    /**
     * The caller's own albums — available to every authenticated user.
     */
    public function my(AlbumSearchRequest $request): JsonResponse
    {
        return $this->paginatedResponse(
            $this->albumService->getByUser((int) Auth::id(), $request->criteria())
        );
    }

    public function show(int $id): JsonResponse
    {
        /** @var Album $album */
        $album = $this->albumService->findOrFail($id);
        $this->requireMemberAccess('view', $album);

        return response()->json(AlbumViewResponse::fromModel($album)->toArray());
    }

    /**
     * Creating an album is a base ability of every authenticated user. The
     * owner is forced to the caller, never taken from the request body.
     */
    public function store(AlbumCreateRequest $request): JsonResponse
    {
        $album = $this->albumService->create([...$request->validated(), 'user_id' => Auth::id()]);

        return response()->json($this->resource($album), 201);
    }

    public function update(int $id, AlbumUpdateRequest $request): JsonResource
    {
        $album = $this->albumService->findOrFail($id);
        $this->requireMemberAccess('update', $album);

        return $this->resource($this->albumService->update($id, $request->validated()));
    }

    /**
     * One endpoint, two outcomes decided by the caller's permissions:
     * permanent deletion for whoever may delete the album outright (its
     * owner, or `album.delete.any`), pseudo-deletion (flag + optional reason,
     * idempotent) for holders of `album.soft-delete.any` only.
     */
    public function destroy(int $id): JsonResponse
    {
        /** @var Album $album */
        $album = $this->albumService->findOrFail($id);
        $this->assertVisible($album);

        if ($this->access->canOn('album.delete', $album)) {
            $this->albumService->delete($id);
        } else {
            $this->access->requirePermission('album.soft-delete.any');
            // Resolved explicitly rather than via method injection: an
            // injected parameter would need a default (album.delete callers
            // never send this body), but PHP only allows adding an optional
            // *nullable* parameter over the parent's destroy(int $id), and a
            // nullable class-typed parameter with no matching route segment
            // is injected as null outright — Laravel never attempts to
            // resolve/validate it. Resolving it explicitly here (only when
            // actually needed) still goes through the same FormRequest
            // validation lifecycle via the container's `resolving()` hook.
            $reason = app(AlbumSoftDeleteRequest::class)->validated('reason');
            $this->albumService->softDelete($id, $reason === null ? null : (string) $reason);
        }

        return response()->json(null, 204);
    }

    /**
     * Lifts a pseudo-deletion after review.
     */
    public function restore(int $id): JsonResource
    {
        $this->access->requirePermission('album.restore');

        return $this->resource($this->albumService->restore($id));
    }

    protected function accessResource(): string
    {
        return 'album';
    }

    protected function assertVisible(Model $model): void
    {
        /** @var Album $model */
        $this->requireVisibleAlbum($model);
    }

    protected function resource(Model $model): JsonResource
    {
        return new AlbumResource($model);
    }
}
