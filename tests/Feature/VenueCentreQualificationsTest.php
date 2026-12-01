<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Activities\Pages\EditActivity;
use App\Filament\Admin\Resources\Activities\RelationManagers\ActivityAudiencesRelationManager;
use App\Filament\Admin\Resources\Venues\Pages\EditVenue;
use App\Models\Activity;
use App\Models\ActivityAudience;
use App\Models\ActivityAudienceCentreRequirement;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Qualification;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VenueCentreQualificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_flag_off_uses_default_rows_only(): void
    {
        [$pairing, $booking, $permitHolder, $cwiHolder] = $this->scoutsClimbingWithCentreRows(requiresCentre: false);

        $this->assertTrue($booking->metBy($permitHolder));
        $this->assertFalse($booking->metBy($cwiHolder));
        $this->assertTrue($pairing->requiresQualification($booking));
    }

    public function test_flag_on_with_centre_rows_requires_both_sets(): void
    {
        [$pairing, $booking, $permitHolder, $cwiHolder] = $this->scoutsClimbingWithCentreRows(requiresCentre: true);

        $both = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($both)->scoutPermit([
            'permit_type' => 'leadership',
        ])->create();
        Qualification::factory()->forMember($both)->mountainTraining('Climbing Wall Instructor')->create();

        $this->assertFalse($booking->metBy($permitHolder));
        $this->assertFalse($booking->metBy($cwiHolder));
        $this->assertTrue($booking->metBy($both));
        $this->assertTrue($pairing->requiresQualification($booking));
    }

    public function test_flag_on_without_centre_set_keeps_public_mountain_training_defaults(): void
    {
        $audience = Audience::factory()->create(['name' => 'Public']);
        $activity = Activity::factory()
            ->withAudience($audience, [
                [
                    'kind' => 'mountain_training',
                    'criteria' => ['award' => 'Climbing Wall Instructor'],
                ],
            ])
            ->create(['name' => 'Climbing']);

        $venue = Venue::factory()->create(['requires_centre_qualifications' => true]);
        $booking = Booking::factory()->create([
            'activity_id' => $activity->getKey(),
            'audience_id' => $audience->getKey(),
            'venue_id' => $venue->getKey(),
        ]);

        $instructor = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($instructor)->mountainTraining('Climbing Wall Instructor')->create();

        $this->assertTrue($booking->metBy($instructor));
        $this->assertTrue($booking->requiresQualification());
    }

    public function test_private_venues_do_not_require_centre_qualifications(): void
    {
        $venue = Venue::factory()->create(['requires_centre_qualifications' => true]);
        $booking = Booking::factory()->create(['venue_id' => $venue->getKey()]);

        $private = new Venue([
            'name' => 'Home wall',
            'country' => 'GB',
            'requires_centre_qualifications' => true,
        ]);
        $private->booking_id = $booking->getKey();
        $private->save();

        $this->assertFalse($private->fresh()->requires_centre_qualifications);
    }

    public function test_admin_can_toggle_requires_centre_qualifications_on_a_catalog_venue(): void
    {
        Filament::setCurrentPanel('admin');

        $admin = User::factory()->systemAdmin()->create();
        $venue = Venue::factory()->create(['requires_centre_qualifications' => false]);

        $this->actingAs($admin);

        Livewire::test(EditVenue::class, ['record' => $venue->getKey()])
            ->assertFormFieldExists('requires_centre_qualifications')
            ->fillForm([
                'requires_centre_qualifications' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($venue->fresh()->requires_centre_qualifications);
    }

    public function test_admin_can_add_and_remove_centre_qualification_rows_on_an_audience(): void
    {
        Filament::setCurrentPanel('admin');

        $admin = User::factory()->systemAdmin()->create();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()
            ->withAudience($audience, [
                [
                    'kind' => 'scout_permit',
                    'criteria' => [
                        'activity' => 'Climbing and Abseiling',
                        'permit_type' => 'leadership',
                    ],
                ],
            ])
            ->create();
        $pairing = $activity->activityAudiences()->sole();

        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])
            ->callTableAction('edit', $pairing, data: [
                'audience_id' => $audience->getKey(),
                'qualificationRequirements' => [
                    [
                        'kind' => 'scout_permit',
                        'group' => 'Climbing and Abseiling',
                        'permit_type' => 'leadership',
                    ],
                ],
                'centreRequirements' => [
                    [
                        'qualificationRequirements' => [
                            [
                                'kind' => 'mountain_training',
                                'node' => 'Climbing Wall Instructor',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertHasNoTableActionErrors();

        $pairing->refresh();
        $this->assertInstanceOf(ActivityAudienceCentreRequirement::class, $pairing->centreRequirement);
        $this->assertSame(
            ['mountain_training'],
            $pairing->centreRequirement->qualificationRequirements->pluck('kind')->all(),
        );

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])
            ->callTableAction('edit', $pairing, data: [
                'audience_id' => $audience->getKey(),
                'qualificationRequirements' => [
                    [
                        'kind' => 'scout_permit',
                        'group' => 'Climbing and Abseiling',
                        'permit_type' => 'leadership',
                    ],
                ],
                'centreRequirements' => [],
            ])
            ->assertHasNoTableActionErrors();

        $this->assertNull($pairing->fresh()->centreRequirement);
    }

    public function test_empty_centre_set_is_rejected_on_save(): void
    {
        Filament::setCurrentPanel('admin');

        $admin = User::factory()->systemAdmin()->create();
        $audience = Audience::factory()->create();
        $activity = Activity::factory()->withAudience($audience)->create();
        $pairing = $activity->activityAudiences()->sole();

        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])
            ->callTableAction('edit', $pairing, data: [
                'audience_id' => $audience->getKey(),
                'qualificationRequirements' => [],
                'centreRequirements' => [
                    [
                        'qualificationRequirements' => [],
                    ],
                ],
            ])
            ->assertHasTableActionErrors(['centreRequirements.0.qualificationRequirements']);
    }

    /**
     * @return array{0: ActivityAudience, 1: Booking, 2: User, 3: User}
     */
    private function scoutsClimbingWithCentreRows(bool $requiresCentre): array
    {
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()
            ->withAudience($audience, [
                [
                    'kind' => 'scout_permit',
                    'criteria' => [
                        'activity' => 'Climbing and Abseiling',
                        'permit_type' => 'leadership',
                    ],
                ],
            ])
            ->create(['name' => 'Climbing']);

        $pairing = $activity->activityAudiences()->sole();
        $centre = ActivityAudienceCentreRequirement::factory()
            ->for($pairing, 'activityAudience')
            ->withMountainTraining()
            ->create();

        $this->assertTrue($centre->qualificationRequirements()->exists());

        $venue = Venue::factory()->create([
            'requires_centre_qualifications' => $requiresCentre,
        ]);
        $booking = Booking::factory()->create([
            'activity_id' => $activity->getKey(),
            'audience_id' => $audience->getKey(),
            'venue_id' => $venue->getKey(),
        ]);

        $permitHolder = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($permitHolder)->scoutPermit([
            'permit_type' => 'leadership',
        ])->create();

        $cwiHolder = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($cwiHolder)->mountainTraining('Climbing Wall Instructor')->create();

        return [$pairing, $booking, $permitHolder, $cwiHolder];
    }
}
