<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Activity;
use App\Models\ActivityAudience;
use App\Models\Audience;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityAudience>
 */
class ActivityAudienceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'audience_id' => Audience::factory(),
        ];
    }
}
