<?php

namespace App\Http\Requests\Photo;

use App\Http\Requests\ApiFormRequest;

/**
 * `POST /albums/<id>/photos` — multipart upload. Only the extension is
 * whitelisted here (not the MIME type, which can lie); the real content is
 * validated by Imagick when {@see \App\Services\ImageProcessor} decodes the
 * file, so a renamed non-image still fails with a 422.
 */
class PhotoCreateRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'extensions:jpg,jpeg,png,webp,gif,avif'],
        ];
    }
}
