<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\ApiServiceInterface;
use App\Http\Requests\Role\RoleCreateRequest;
use App\Http\Requests\Role\RoleSearchRequest;
use App\Http\Requests\Role\RoleUpdateRequest;
use App\Http\Resources\RoleResource;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Role composition. The permissions here are flat (no own/any axis): anyone
 * with `role.index` may list roles (name + description, e.g. for an admin's
 * assignment UI), `role.view` reveals a role's permission set, and every
 * mutation requires `role.manage`.
 */
class RolesController extends ApiController
{
    public function __construct(
        ApiServiceInterface $service,
        AccessControlInterface $access,
    ) {
        parent::__construct($service, $access);
    }

    public function index(RoleSearchRequest $request): JsonResponse
    {
        return $this->indexResponse($request->criteria());
    }

    public function store(RoleCreateRequest $request): JsonResponse
    {
        $this->requireCollectionAccess('create');

        return $this->createdResponse($this->service->create($request->validated()));
    }

    public function update(int $id, RoleUpdateRequest $request): JsonResource
    {
        return $this->updateResponse($id, $request->validated());
    }

    /**
     * Required by ApiController, but never consulted: the base class reads it
     * only from requireCollectionAccess()/requireMemberAccess(), and this
     * controller overrides both — role permissions (role.index / role.view /
     * role.manage / role.assign) don't follow the `<resource>.<action>[.any]`
     * naming the base builds from this prefix. Unreachable by construction,
     * not merely untested.
     *
     * @codeCoverageIgnore
     */
    protected function accessResource(): string
    {
        return 'role';
    }

    protected function requireCollectionAccess(string $action): void
    {
        $this->access->requirePermission(
            $action === 'index' ? 'role.index' : Permission::ROLE_MANAGE
        );
    }

    protected function requireMemberAccess(string $action, Model $model): void
    {
        $this->access->requirePermission(
            $action === 'view' ? 'role.view' : Permission::ROLE_MANAGE
        );
    }

    protected function resource(Model $model): JsonResource
    {
        /** @var Role $model */
        return new RoleResource($model);
    }
}
