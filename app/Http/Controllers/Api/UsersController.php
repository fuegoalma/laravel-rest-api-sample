<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Service\AccessControlInterface;
use App\Contracts\Service\ApiServiceInterface;
use App\Contracts\Service\RoleServiceInterface;
use App\Http\Requests\User\RoleAssignRequest;
use App\Http\Requests\User\UserCreateRequest;
use App\Http\Requests\User\UserSearchRequest;
use App\Http\Requests\User\UserUpdateRequest;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class UsersController extends ApiController
{
    public function __construct(
        ApiServiceInterface $service,
        AccessControlInterface $access,
        private readonly RoleServiceInterface $roleService,
    ) {
        parent::__construct($service, $access);
    }

    public function index(UserSearchRequest $request): JsonResponse
    {
        $this->requireCollectionAccess('index');

        return $this->paginatedResponse($this->service->getAll($request->criteria()));
    }

    public function store(UserCreateRequest $request): JsonResponse
    {
        $this->requireCollectionAccess('create');

        $user = $this->service->create($request->validated());

        return response()->json($this->resource($user), 201);
    }

    /**
     * Who am I — available to every authenticated user, no permission needed.
     */
    public function me(): JsonResponse
    {
        /** @var User $user */
        $user = $this->service->findOrFail((int) Auth::id());
        $user->load('albums');

        return response()->json([
            ...UserResource::make($user)->resolve(),
            'roles' => $this->access->getRoles(),
        ]);
    }

    /**
     * Everything the caller is allowed to do, for the client to build its UI
     * from: role names plus the union of their role-granted permissions
     * (what a user may do with their own records is implicit and static, so
     * it is not repeated here).
     */
    public function mePermissions(): JsonResponse
    {
        return response()->json([
            'roles' => $this->access->getRoles(),
            'permissions' => $this->access->getPermissions(),
        ]);
    }

    public function roles(int $id): AnonymousResourceCollection
    {
        $this->access->requirePermission(Permission::ROLE_ASSIGN);
        $this->service->findOrFail($id);

        return RoleResource::collection($this->roleService->getUserRoles($id));
    }

    /**
     * Replaces the user's role set. Anti-escalation and the last-role-manager
     * invariant are enforced by the role service.
     */
    public function setRoles(int $id, RoleAssignRequest $request): AnonymousResourceCollection
    {
        $this->access->requirePermission(Permission::ROLE_ASSIGN);
        $this->service->findOrFail($id);

        return RoleResource::collection($this->roleService->assignRoles($id, $request->roles()));
    }

    public function update(int $id, UserUpdateRequest $request): JsonResource
    {
        // an admin must never take over a role manager's account
        $this->roleService->assertUserManageable($id);

        $user = $this->service->findOrFail($id);
        $this->requireMemberAccess('update', $user);

        return $this->resource($this->service->update($id, $request->validated()));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->roleService->assertUserRemovable($id);

        return parent::destroy($id);
    }

    protected function accessResource(): string
    {
        return 'user';
    }

    protected function resource(Model $model): JsonResource
    {
        return new UserResource($model);
    }
}
