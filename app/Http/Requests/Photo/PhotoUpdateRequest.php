<?php

namespace App\Http\Requests\Photo;

use App\Http\Requests\ApiFormRequest;

/**
 * Only the title may change; the album and the uploaded image are immutable.
 */
class PhotoUpdateRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
