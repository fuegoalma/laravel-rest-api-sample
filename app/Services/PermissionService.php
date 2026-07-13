<?php

namespace App\Services;

use App\Contracts\Repository\PermissionRepositoryInterface;
use App\Contracts\Service\PermissionServiceInterface;
use Illuminate\Support\Collection;

readonly class PermissionService implements PermissionServiceInterface
{
    public function __construct(
        private PermissionRepositoryInterface $repository,
    ) {
    }

    public function getAll(): Collection
    {
        return collect($this->repository->findAllOrdered());
    }
}
