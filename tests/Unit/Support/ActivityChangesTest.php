<?php

namespace Tests\Unit\Support;

use App\Support\ActivityChanges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spatie\Activitylog\Models\Activity;

class ActivityChangesTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>|null, array<string, mixed>, array<string, mixed>}>
     */
    public static function changes(): array
    {
        return [
            'both sections' => [
                ['attributes' => ['status' => 'cancelled'], 'old' => ['status' => 'tentative']],
                ['status' => 'cancelled'],
                ['status' => 'tentative'],
            ],
            'no changes recorded' => [null, [], []],
            'missing old section' => [['attributes' => ['name' => 'Crag day']], ['name' => 'Crag day'], []],
            'section that is not an array' => [['attributes' => 'status', 'old' => 3], [], []],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $old
     */
    #[DataProvider('changes')]
    public function test_it_reads_each_section_as_an_array(?array $changes, array $attributes, array $old): void
    {
        $activity = new Activity;
        $activity->attribute_changes = $changes === null ? null : collect($changes);

        $this->assertSame($attributes, ActivityChanges::attributes($activity));
        $this->assertSame($old, ActivityChanges::old($activity));
    }
}
