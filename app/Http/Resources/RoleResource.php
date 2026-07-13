<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Role
 */
class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'is_system' => (bool) $this->is_system,
            // only present when the controller eager-loaded the relation —
            // mirrors the original's view-only "extraFields" expansion.
            // Must use the callback form: passing whenLoaded('permissions')
            // straight into ::collection() loses the "missing" marker, so
            // the key would never actually be omitted.
            'permissions' => $this->whenLoaded('permissions', fn () => PermissionResource::collection($this->permissions)),
        ];
    }
}
