<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Not fake()->unique()->word(): faker's word pool is ~150 entries
            // and unique() state accumulates for the whole PHPUnit process,
            // so it eventually throws OverflowException — and definition()
            // runs even when the caller overrides `name`, as Tests\TestCase's
            // insertRole() always does. Str::random has no such ceiling, and
            // the real uniqueness guarantee is the uq_roles_name index anyway.
            'name' => 'role_'.Str::random(12),
            'description' => fake()->sentence(),
            'is_system' => false,
        ];
    }
}
