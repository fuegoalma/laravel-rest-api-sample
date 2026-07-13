<?php

namespace App\Http\Requests\User;

use App\Http\Requests\Search\ApiSearchRequest;

/**
 * List-query form for `GET /users`: partial search on name/email and sorting
 * by any user column. Server-managed columns are deliberately not exposed.
 */
class UserSearchRequest extends ApiSearchRequest
{
    protected function filterRules(): array
    {
        return [
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function sortableAttributes(): array
    {
        return ['id', 'first_name', 'last_name', 'email', 'created_at', 'updated_at'];
    }

    protected function likeAttributes(): array
    {
        return ['first_name', 'last_name', 'email'];
    }
}
