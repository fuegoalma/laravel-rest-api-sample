<?php

namespace App\Http\Requests\User;

use Illuminate\Validation\Rule;

/**
 * All fields are optional: PUT/PATCH allow partial updates. The email must
 * stay unique, but the record being updated is excluded from the check so a
 * user can keep their own email.
 */
class UserUpdateRequest extends UserFormRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'email' => [
                'sometimes', 'string', 'max:255', 'email',
                Rule::unique('users', 'email')->ignore($this->route('id')),
            ],
        ]);
    }
}
