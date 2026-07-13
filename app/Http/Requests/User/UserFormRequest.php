<?php

namespace App\Http\Requests\User;

use App\Http\Requests\ApiFormRequest;

/**
 * Shared type/length rules for user request data. The client sends a plain
 * password; it is hashed in UserService. auth_key / access_token are
 * server-managed and never accepted from the client.
 */
abstract class UserFormRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'string', 'max:255'],
            'last_name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'max:255', 'email'],
            'password' => ['sometimes', 'string', 'min:6', 'max:72'],
        ];
    }
}
