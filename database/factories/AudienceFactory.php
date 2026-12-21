<?php

namespace Database\Factories;

use App\Models\Audience;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * @extends Factory<Audience>
 */
class AudienceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => Str::title(implode(' ', Arr::wrap(fake()->unique()->words(2)))),
            'description' => fake()->optional()->sentence(),
        ];
    }
}
