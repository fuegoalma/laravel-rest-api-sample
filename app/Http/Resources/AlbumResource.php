<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Album
 */
class AlbumResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'is_deleted' => (bool) $this->is_deleted,
            'delete_reason' => $this->delete_reason,
            // only present when the controller eager-loaded the relation —
            // mirrors the original's view-only "extraFields" expansion.
            // Must use the callback form: passing whenLoaded('photos')
            // straight into ::collection() loses the "missing" marker, so
            // the key would never actually be omitted.
            'photos' => $this->whenLoaded('photos', fn () => PhotoResource::collection($this->photos)),
        ];
    }
}
