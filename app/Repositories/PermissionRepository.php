<?php

namespace App\Repositories;

use App\Contracts\Repository\PermissionRepositoryInterface;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;

/**
 * Read-only access to the permission catalog. Permissions are created and
 * changed exclusively by migrations, so unlike the resource repositories this
 * one implements no generic CRUD contract.
 */
class PermissionRepository implements PermissionRepositoryInterface
{
    /**
     * @return Permission[] the whole catalog, ordered by name
     */
    public function findAllOrdered(): array
    {
        return Permission::query()->orderBy('name')->get()->all();
    }

    /**
     * Permission names granted to the user through their roles.
     *
     * @return string[]
     */
    public function namesByUser(int $userId): array
    {
        return DB::table('role_permission as rp')
            ->join('user_role as ur', 'ur.role_id', '=', 'rp.role_id')
            ->where('ur.user_id', $userId)
            ->distinct()
            ->pluck('rp.permission_name')
            ->all();
    }
}
