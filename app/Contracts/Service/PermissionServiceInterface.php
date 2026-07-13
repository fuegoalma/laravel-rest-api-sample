<?php

namespace App\Contracts\Service;

use App\Models\Permission;
use Illuminate\Support\Collection;

interface PermissionServiceInterface
{
    /**
     * The whole permission catalog (it is migration-managed and small, so no
     * pagination or filtering).
     *
     * @return Collection<int, Permission>
     */
    public function getAll(): Collection;
}
