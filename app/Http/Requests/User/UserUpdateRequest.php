<?php

namespace App\Http\Requests\User;

/**
 * All fields are optional: PUT/PATCH allow partial updates. The email must
 * stay unique, but the record being updated is excluded from the check so a
 * user can keep their own email.
 */
class UserUpdateRequest extends UserFormRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['email'][] = $this->uniqueIgnoringSelf('users', 'email');

        return $rules;
    }
}
