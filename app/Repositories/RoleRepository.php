<?php

namespace App\Repositories;

use App\Contracts\Repository\RoleRepositoryInterface;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @extends BaseRepository<Role>
 */
class RoleRepository extends BaseRepository implements RoleRepositoryInterface
{
    protected function modelClass(): string
    {
        return Role::class;
    }

    protected function viewRelations(): array
    {
        return ['permissions'];
    }

    public function findByName(string $name): ?Role
    {
        return $this->findOneByColumn('name', $name);
    }

    /**
     * @param string[] $names
     *
     * @return Role[]
     */
    public function findByNames(array $names): array
    {
        return $this->findByColumnIn('name', $names);
    }

    /**
     * @return Role[] roles assigned to the user
     */
    public function findByUser(int $userId): array
    {
        return Role::query()
            ->join('user_role', 'user_role.role_id', '=', 'roles.id')
            ->where('user_role.user_id', $userId)
            ->orderBy('roles.name')
            ->select('roles.*')
            ->get()
            ->all();
    }

    /**
     * @return string[] role names assigned to the user
     */
    public function namesByUser(int $userId): array
    {
        return DB::table('roles')
            ->join('user_role', 'user_role.role_id', '=', 'roles.id')
            ->where('user_role.user_id', $userId)
            ->orderBy('roles.name')
            ->pluck('roles.name')
            ->all();
    }

    /**
     * Replaces the role's permission set.
     *
     * @param string[] $permissionNames
     */
    public function syncPermissions(int $roleId, array $permissionNames): void
    {
        $this->replaceLinks('role_permission', 'role_id', $roleId, 'permission_name', $permissionNames);
    }

    /**
     * Replaces the user's role set.
     *
     * @param int[] $roleIds
     */
    public function setUserRoles(int $userId, array $roleIds): void
    {
        $this->replaceLinks('user_role', 'user_id', $userId, 'role_id', $roleIds);
    }

    /**
     * Replaces every row of a two-column junction table that shares the given
     * owner-column value with a fresh set (delete-all + batch-insert).
     *
     * @param array<int|string> $values
     */
    private function replaceLinks(
        string $table,
        string $ownerColumn,
        int $ownerId,
        string $valueColumn,
        array $values,
    ): void {
        DB::table($table)->where($ownerColumn, $ownerId)->delete();

        if ($values !== []) {
            DB::table($table)->insert(array_map(
                static fn (int|string $value) => [$ownerColumn => $ownerId, $valueColumn => $value],
                array_unique($values)
            ));
        }
    }

    /**
     * Adds one role to a user; already having it is not an error.
     */
    public function addUserRole(int $userId, int $roleId): void
    {
        DB::table('user_role')->upsert(
            ['user_id' => $userId, 'role_id' => $roleId],
            ['user_id', 'role_id']
        );
    }

    /**
     * Does any of the given roles grant at least one of the permissions?
     *
     * @param int[] $roleIds
     * @param string[] $permissionNames
     */
    public function anyGrants(array $roleIds, array $permissionNames): bool
    {
        if ($roleIds === []) {
            return false;
        }

        return DB::table('role_permission')
            ->whereIn('role_id', $roleIds)
            ->whereIn('permission_name', $permissionNames)
            ->exists();
    }

    public function userHasPermission(int $userId, string $permissionName): bool
    {
        return $this->userRolePermissionQuery()
            ->where('ur.user_id', $userId)
            ->where('rp.permission_name', $permissionName)
            ->exists();
    }

    /**
     * Acquires a write lock (SELECT ... FOR UPDATE) on the `user_role` rows that
     * currently grant `role.manage`. Two concurrent RBAC mutations could each
     * read "there is still a manager", pass the invariant check and then both
     * remove the last one; taking this lock first forces them to serialize, so
     * the second re-reads the state the first committed. Must be called inside a
     * transaction — the lock is held until it ends.
     */
    public function lockManageHolders(): void
    {
        $this->userRolePermissionQuery()
            ->where('rp.permission_name', Permission::ROLE_MANAGE)
            ->select('ur.user_id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Counts the users holding a permission, optionally pretending a role or
     * a user is already gone — this is how the "the system must never lose
     * its last role manager" invariant is evaluated before a mutation.
     */
    public function countPermissionHolders(
        string $permissionName,
        ?int $excludeRoleId = null,
        ?int $excludeUserId = null,
    ): int {
        $query = $this->userRolePermissionQuery()->where('rp.permission_name', $permissionName);

        if ($excludeRoleId !== null) {
            $query->where('ur.role_id', '!=', $excludeRoleId);
        }
        if ($excludeUserId !== null) {
            $query->where('ur.user_id', '!=', $excludeUserId);
        }

        return (int) $query->distinct()->count('ur.user_id');
    }

    /**
     * Base query joining `user_role` to `role_permission`, the shared shape
     * behind every "does this user's roles grant permission X" lookup.
     */
    private function userRolePermissionQuery(): Builder
    {
        return DB::table('user_role as ur')
            ->join('role_permission as rp', 'rp.role_id', '=', 'ur.role_id');
    }
}
