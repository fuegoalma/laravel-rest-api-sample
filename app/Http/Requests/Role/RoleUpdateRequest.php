<?php

namespace App\Http\Requests\Role;

use Illuminate\Validation\Rule;

/**
 * All fields are optional: PUT/PATCH allow partial updates. The name must
 * stay unique, excluding the record being updated (renaming a system role is
 * rejected by the service, not here).
 */
class RoleUpdateRequest extends RoleFormRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'name' => [
                'sometimes', 'string', 'max:64',
                Rule::unique('roles', 'name')->ignore($this->route('id')),
            ],
        ]);
    }
}
