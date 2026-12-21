<?php

namespace Database\Factories;

use App\Models\ActivityAudience;
use App\Models\ActivityAudienceCentreRequirement;
use App\Models\ActivityQualificationRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityAudienceCentreRequirement>
 */
class ActivityAudienceCentreRequirementFactory extends Factory
{
    protected $model = ActivityAudienceCentreRequirement::class;

    /**
     * @return ActivityAudienceFactory[]
     */
    public function definition(): array
    {
        return [
            'activity_audience_id' => ActivityAudience::factory(),
        ];
    }

    public function withMountainTraining(?string $award = 'Climbing Wall Instructor'): static
    {
        return $this->afterCreating(function (ActivityAudienceCentreRequirement $centreRequirement) use ($award): void {
            ActivityQualificationRequirement::factory()->create([
                'activity_audience_id' => $centreRequirement->activity_audience_id,
                'activity_audience_centre_requirement_id' => $centreRequirement->getKey(),
                'kind' => 'mountain_training',
                'criteria' => ['award' => $award],
                'sort' => 0,
            ]);
        });
    }
}
