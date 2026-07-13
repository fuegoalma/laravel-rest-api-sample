<?php

namespace App\Http\Requests\Role;

class RoleCreateRequest extends RoleFormRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['required', ...$this->nameRules(), 'unique:roles,name'];

        return $rules;
    }
}
