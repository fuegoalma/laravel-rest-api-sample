<?php

namespace App\Http\Requests\User;

use App\Http\Requests\ApiFormRequest;
use App\Models\Role;
use App\Rules\AllExistInColumn;

/**
 * Body of `PUT /users/<id>/roles`: the full replacement role set. An empty
 * array is valid (revokes every role — the user becomes a base user again),
 * but the field itself must be present.
 */
class RoleAssignRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'roles' => ['bail', 'present', 'array', new AllExistInColumn(Role::class, 'name', 'Unknown role name(s).')],
        ];
    }

    /**
     * @return string[] normalized (unique, string) role names
     */
    public function roles(): array
    {
        return array_values(array_unique(array_map('strval', (array) $this->input('roles', []))));
    }
}
