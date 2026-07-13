<?php

namespace App\Http\Requests\Album;

use App\Http\Requests\ApiFormRequest;

/**
 * All fields are optional: PUT/PATCH allow partial updates. `user_id` is
 * absent — album ownership is immutable after creation.
 */
class AlbumUpdateRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
