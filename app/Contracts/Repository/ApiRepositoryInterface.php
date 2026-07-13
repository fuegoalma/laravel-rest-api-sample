<?php

namespace App\Contracts\Repository;

use App\DTOs\SearchCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

interface ApiRepositoryInterface
{
    public function getAllDP(?SearchCriteria $criteria = null): LengthAwarePaginator;

    public function findById(int $id): ?Model;

    public function save(Model $model): bool;

    public function delete(Model $model): bool;
}
