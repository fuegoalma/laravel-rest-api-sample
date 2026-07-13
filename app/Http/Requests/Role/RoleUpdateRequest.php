<?php

namespace App\Http\Requests\Role;

/**
 * All fields are optional: PUT/PATCH allow partial updates. The name must
 * stay unique, excluding the record being updated (renaming a system role is
 * rejected by the service, not here).
 */
class RoleUpdateRequest extends RoleFormRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['sometimes', ...$this->nameRules(), $this->uniqueIgnoringSelf('roles', 'name')];

        return $rules;
    }
}
