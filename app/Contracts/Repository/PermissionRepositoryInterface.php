<?php

namespace App\Contracts\Repository;

use App\Models\Permission;

interface PermissionRepositoryInterface
{
    /**
     * @return Permission[] the whole catalog, ordered by name
     */
    public function findAllOrdered(): array;

    /**
     * Permission names granted to the user through their roles.
     *
     * @return string[]
     */
    public function namesByUser(int $userId): array;
}
