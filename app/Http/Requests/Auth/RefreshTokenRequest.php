<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiFormRequest;

/**
 * Validates a request carrying a refresh token — shared by
 * POST /auth/refresh, /auth/logout and /auth/logout-all.
 */
class RefreshTokenRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'refresh_token' => ['required', 'string'],
        ];
    }
}
