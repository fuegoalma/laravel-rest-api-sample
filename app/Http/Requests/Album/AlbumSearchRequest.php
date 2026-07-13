<?php

namespace App\Http\Requests\Album;

use App\Http\Requests\Search\ApiSearchRequest;

/**
 * List-query form for `GET /albums`: partial search on title, exact filter by
 * owner, and sorting by any album column.
 */
class AlbumSearchRequest extends ApiSearchRequest
{
    protected function filterRules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'is_deleted' => ['nullable', 'boolean'],
        ];
    }

    protected function sortableAttributes(): array
    {
        return ['id', 'user_id', 'title', 'created_at', 'updated_at'];
    }

    protected function likeAttributes(): array
    {
        return ['title'];
    }

    protected function exactAttributes(): array
    {
        return ['user_id', 'is_deleted'];
    }

    public function isDeletedRequested(): bool
    {
        $value = $this->input('is_deleted');

        return $value !== null && $value !== '';
    }
}
