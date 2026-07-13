<?php

namespace App\Http\Requests\Role;

class RoleCreateRequest extends RoleFormRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'name' => ['required', 'string', 'max:64', 'unique:roles,name'],
        ]);
    }
}
