<?php

namespace App\Http\Requests\User;

class UserCreateRequest extends UserFormRequest
{
    public function rules(): array
    {
        $rules = $this->withPresence('required', $this->fieldRules());
        $rules['email'][] = 'unique:users,email';

        return $rules;
    }
}
