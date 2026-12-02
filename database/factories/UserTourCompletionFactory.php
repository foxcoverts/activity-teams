<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserTourCompletion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserTourCompletion>
 */
class UserTourCompletionFactory extends Factory
{
    protected $model = UserTourCompletion::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tour_key' => 'member.dashboard',
            'completed_at' => now(),
            'skipped_at' => null,
        ];
    }

    public function skipped(): static
    {
        return $this->state(fn (): array => [
            'completed_at' => null,
            'skipped_at' => now(),
        ]);
    }
}
