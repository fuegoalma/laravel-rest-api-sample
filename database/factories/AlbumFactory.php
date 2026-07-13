<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Album>
 */
class AlbumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'is_deleted' => false,
            'delete_reason' => null,
        ];
    }

    public function softDeleted(?string $reason = null): static
    {
        return $this->state(fn (array $attributes) => [
            'is_deleted' => true,
            'delete_reason' => $reason,
        ]);
    }
}
