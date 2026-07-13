<?php

namespace App\Http\Requests\User;

use App\Http\Requests\ApiFormRequest;
use App\Models\Role;
use Illuminate\Validation\Validator;

/**
 * Body of `PUT /users/<id>/roles`: the full replacement role set. An empty
 * array is valid (revokes every role — the user becomes a base user again),
 * but the field itself must be present.
 */
class RoleAssignRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('roles')) {
                return;
            }

            $names = array_unique(array_map('strval', (array) $this->input('roles', [])));
            $known = $names === [] ? 0 : Role::query()->whereIn('name', $names)->count();

            if ($known !== count($names)) {
                $validator->errors()->add('roles', 'Unknown role name(s).');
            }
        });
    }

    /**
     * @return string[] normalized (unique, string) role names
     */
    public function roles(): array
    {
        return array_values(array_unique(array_map('strval', (array) $this->input('roles', []))));
    }
}
