<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'album_id' => Album::factory(),
            'title' => fake()->words(2, true),
            'file_name' => Str::random(40).'.webp',
            'source' => Photo::SOURCE_SEED,
        ];
    }

    public function uploaded(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => Photo::SOURCE_PHOTO,
        ]);
    }
}
