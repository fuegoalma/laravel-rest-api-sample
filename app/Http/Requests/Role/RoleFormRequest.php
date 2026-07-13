<?php

namespace App\Http\Requests\Role;

use App\Http\Requests\ApiFormRequest;
use App\Models\Permission;
use App\Rules\AllExistInColumn;

/**
 * Shared rules for role request data. A role is composed exclusively from
 * catalog permissions: the code is what enforces a permission, so a role can
 * never introduce a name the code does not check. `is_system` is
 * server-managed and never accepted from the client.
 */
abstract class RoleFormRequest extends ApiFormRequest
{
    /**
     * The `name` field's type/length constraint, shared by create ('required')
     * and update ('sometimes').
     */
    protected function nameRules(): array
    {
        return ['string', 'max:64'];
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', ...$this->nameRules()],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => [
                'bail', 'nullable', 'array',
                new AllExistInColumn(Permission::class, 'name', 'Unknown permission name(s).'),
            ],
        ];
    }
}
