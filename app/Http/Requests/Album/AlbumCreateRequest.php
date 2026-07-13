<?php

namespace App\Http\Requests\Album;

use App\Http\Requests\ApiFormRequest;

/**
 * `user_id` is deliberately absent: the owner is server-managed — set from
 * the authenticated user on create — so a client can never assign it.
 */
class AlbumCreateRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
        ];
    }
}
