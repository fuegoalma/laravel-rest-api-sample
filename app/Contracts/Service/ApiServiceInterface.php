<?php

namespace App\Contracts\Service;

use App\DTOs\SearchCriteria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

interface ApiServiceInterface
{
    public function getAll(?SearchCriteria $criteria = null): LengthAwarePaginator;

    public function findOrFail(int $id): Model;

    public function create(array $data): Model;

    public function update(int $id, array $data): Model;

    public function delete(int $id): void;
}
