<?php

namespace App\Http\Requests\User;

class UserCreateRequest extends UserFormRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:72'],
        ]);
    }
}
