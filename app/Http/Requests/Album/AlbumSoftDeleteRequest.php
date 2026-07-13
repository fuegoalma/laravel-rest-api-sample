<?php

namespace App\Http\Requests\Album;

use App\Http\Requests\ApiFormRequest;

/**
 * Body of a moderator's `DELETE /albums/<id>` (pseudo-deletion): an optional
 * reason for the admin who reviews the flagged album.
 */
class AlbumSoftDeleteRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
