<?php

namespace App\Services;

use App\Contracts\Service\PermissionServiceInterface;
use App\Repositories\PermissionRepository;
use Illuminate\Support\Collection;

readonly class PermissionService implements PermissionServiceInterface
{
    public function __construct(
        private PermissionRepository $repository,
    ) {
    }

    public function getAll(): Collection
    {
        return collect($this->repository->findAllOrdered());
    }
}
