<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            // only present when the controller eager-loaded the relation —
            // mirrors the original's view-only "extraFields" expansion.
            // Must use the callback form: passing whenLoaded('albums')
            // straight into ::collection() loses the "missing" marker, so
            // the key would never actually be omitted.
            'albums' => $this->whenLoaded('albums', fn () => AlbumResource::collection($this->albums)),
        ];
    }
}
