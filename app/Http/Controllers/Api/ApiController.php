<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\ApiServiceInterface;
use App\DTOs\PaginationMeta;
use App\DTOs\SearchCriteria;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared plumbing for resource controllers: generic view/delete actions,
 * permission gating and the {items, pagination} list shape. Concrete
 * controllers set `$service`/`$access` via constructor injection, implement
 * {@see accessResource()} and {@see resource()}, and declare their own
 * index()/store()/update().
 *
 * Those three *methods* can't be inherited — each needs its own FormRequest
 * type-hinted for Laravel's automatic validation — but their *bodies* are the
 * same everywhere, so they live here as {@see indexResponse()},
 * {@see createdResponse()} and {@see updateResponse()} and each controller's
 * action is a one-line delegation carrying only its own request type.
 */
abstract class ApiController extends Controller
{
    public function __construct(
        protected readonly ApiServiceInterface $service,
        protected readonly AccessControlInterface $access,
    ) {
    }

    public function show(int $id): JsonResource|JsonResponse
    {
        $model = $this->service->findOrFail($id);
        $this->requireMemberAccess('view', $model);

        return $this->resource($model);
    }

    /**
     * The shared index-action body: gate the collection, then page the result.
     */
    protected function indexResponse(SearchCriteria $criteria): JsonResponse
    {
        $this->requireCollectionAccess('index');

        return $this->paginatedResponse($this->service->getAll($criteria));
    }

    /**
     * The shared 201 response for a freshly created resource. Deliberately
     * carries no permission gate: whether creating is allowed differs per
     * resource (an album is a base ability of every authenticated user, a user
     * or a role needs `.create`), so each controller states its own gate
     * instead of having it hidden in here.
     */
    protected function createdResponse(Model $model): JsonResponse
    {
        return response()->json($this->resource($model), 201);
    }

    /**
     * The shared update-action body: load, gate the member action, persist.
     */
    protected function updateResponse(int $id, array $data): JsonResource
    {
        $model = $this->service->findOrFail($id);
        $this->requireMemberAccess('update', $model);

        return $this->resource($this->service->update($id, $data));
    }

    public function destroy(int $id): JsonResponse
    {
        $model = $this->service->findOrFail($id);
        $this->requireMemberAccess('delete', $model);

        $this->service->delete($id);

        return response()->json(null, 204);
    }

    /**
     * Prefix of this resource's permission names, e.g. 'album' →
     * `album.view.any` / `album.index.any`.
     */
    abstract protected function accessResource(): string;

    abstract protected function resource(Model $model): JsonResource;

    /**
     * Permission gate for the collection actions (index/create). Resources
     * whose permissions don't follow the `<resource>.<action>[.any]` naming
     * override this (and {@see requireMemberAccess}).
     */
    protected function requireCollectionAccess(string $action): void
    {
        $suffix = $action === 'index' ? '.index.any' : '.create';
        $this->access->requirePermission($this->accessResource().$suffix);
    }

    /**
     * Permission gate for the member actions (view/update/delete): the model
     * must be visible to the caller, and either an `.any` permission or
     * ownership must allow the ability.
     */
    protected function requireMemberAccess(string $action, Model $model): void
    {
        $this->assertVisible($model);
        $this->access->requireOn($this->accessResource().'.'.$action, $model);
    }

    /**
     * Resource-specific visibility hook, e.g. a soft-deleted album is a 404
     * for callers who may not review it. Default: everything is visible.
     */
    protected function assertVisible(Model $model): void
    {
    }

    /**
     * The shared index-action response shape: `{items, pagination}`.
     */
    protected function paginatedResponse(LengthAwarePaginator $paginator): JsonResponse
    {
        return response()->json([
            'items' => array_map(
                fn (Model $model) => $this->resource($model)->resolve(),
                $paginator->items()
            ),
            'pagination' => PaginationMeta::fromPaginator($paginator)->toArray(),
        ]);
    }
}
