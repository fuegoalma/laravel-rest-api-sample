<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current hashed password being used by the factory.
     *
     * Static state in a factory is normally a smell, but here it memoises one
     * bcrypt call for the whole process — every generated user shares the same
     * password by design, and re-hashing it per row would dominate the runtime
     * of a seeding test even at BCRYPT_ROUNDS=4.
     */
    protected static ?string $passwordHash;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            // unique() is safe on safeEmail (a large generated space) where it
            // would not be on a small word pool — cf. RoleFactory
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => static::$passwordHash ??= User::getEncryptedPassword(
                config('params.default_password', '123456')
            ),
        ];
    }
}
