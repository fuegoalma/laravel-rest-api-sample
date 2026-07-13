<?php

namespace App\Http\Requests\Role;

use App\Http\Requests\Search\ApiSearchRequest;

/**
 * List-query form for `GET /roles`: partial search on name and sorting.
 */
class RoleSearchRequest extends ApiSearchRequest
{
    protected function filterRules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:64'],
        ];
    }

    protected function sortableAttributes(): array
    {
        return ['id', 'name'];
    }

    protected function likeAttributes(): array
    {
        return ['name'];
    }
}
