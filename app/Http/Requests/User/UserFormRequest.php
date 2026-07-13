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
    /**
     * Field type/length constraints without a presence rule, so create
     * ('required') and update ('sometimes') can share this one declaration.
     */
    protected function fieldRules(): array
    {
        return [
            'first_name' => ['string', 'max:255'],
            'last_name' => ['string', 'max:255'],
            'email' => ['string', 'max:255', 'email'],
            'password' => ['string', 'min:6', 'max:72'],
        ];
    }

    public function rules(): array
    {
        return $this->withPresence('sometimes', $this->fieldRules());
    }
}
