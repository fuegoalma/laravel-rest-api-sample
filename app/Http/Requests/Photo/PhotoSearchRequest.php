<?php

namespace App\Http\Requests\Photo;

use App\Http\Requests\Search\ApiSearchRequest;

/**
 * List-query form for `GET /albums/<id>/photos`: partial search on title and
 * sorting. The album scope is forced by the service, not client-controlled,
 * and photos carry no `updated_at`.
 */
class PhotoSearchRequest extends ApiSearchRequest
{
    protected function filterRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function sortableAttributes(): array
    {
        return ['id', 'title', 'created_at'];
    }

    protected function likeAttributes(): array
    {
        return ['title'];
    }
}
