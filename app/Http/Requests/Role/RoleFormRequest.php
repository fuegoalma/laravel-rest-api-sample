<?php

namespace App\Http\Requests\Role;

use App\Http\Requests\ApiFormRequest;
use App\Models\Permission;
use Illuminate\Validation\Validator;

/**
 * Shared rules for role request data. A role is composed exclusively from
 * catalog permissions: the code is what enforces a permission, so a role can
 * never introduce a name the code does not check. `is_system` is
 * server-managed and never accepted from the client.
 */
abstract class RoleFormRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
        ];
    }

    /**
     * The list must be an array of known catalog permission names.
     * Absent entirely ⇒ a partial update leaves the set untouched.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $permissions = $this->input('permissions');

            if ($permissions === null || $validator->errors()->has('permissions')) {
                return; // not sent at all, or already invalid as a type
            }

            $names = array_unique(array_map('strval', (array) $permissions));
            $known = Permission::query()->whereIn('name', $names)->count();

            if ($known !== count($names)) {
                $validator->errors()->add('permissions', 'Unknown permission name(s).');
            }
        });
    }
}
