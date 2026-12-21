<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Activities\Pages\CreateActivity;
use App\Filament\Admin\Resources\Activities\Pages\EditActivity;
use App\Filament\Admin\Resources\Activities\Pages\ViewActivity;
use App\Filament\Admin\Resources\Activities\RelationManagers\ActivityAudiencesRelationManager;
use App\Filament\Support\Person;
use App\Models\Activity;
use App\Models\ActivityAudience;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\Qualification;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class ActivityQualificationRequirementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    public function test_an_activity_with_no_rows_accepts_a_member_with_no_qualifications(): void
    {
        $pairing = $this->offering();
        $member = User::factory()->teamMember()->create();

        $this->assertFalse($pairing->requiresQualification());
        $this->assertSame(0, $member->qualifications()->count());
        $this->assertTrue($pairing->metBy($member));
    }

    public function test_any_current_qualification_that_covers_a_row_is_enough(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'mountain_training',
                'criteria' => ['award' => 'Climbing Wall Instructor'],
            ],
            ['kind' => 'girlguiding'],
        ]);

        $member = User::factory()->teamMember()->create();
        $this->assertFalse($pairing->metBy($member));

        Qualification::factory()->forMember($member)->mountainTraining('Rock Climbing Instructor')->create();

        $this->assertTrue($pairing->metBy($member->fresh()));

        $other = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($other)->mountainTraining('Lowland Leader')->create();

        $this->assertFalse($pairing->metBy($other));

        $guide = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($guide)->girlguiding('2')->create();

        $this->assertTrue($pairing->metBy($guide));
    }

    public function test_a_scout_permit_matches_on_activity_category_and_type_and_ignores_restrictions(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'activity' => 'Climbing and Abseiling',
                    'category' => 'Artificial Top Rope',
                    'permit_type' => 'leadership',
                ],
            ],
        ]);

        $member = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($member)->scoutPermit([
            'category' => 'Natural Lead Climbing',
            'permit_type' => 'supervisory',
            'restrictions' => 'No night climbing',
        ])->create();

        $this->assertTrue($pairing->metBy($member));

        $personal = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($personal)->scoutPermit([
            'permit_type' => 'personal',
            'restrictions' => 'Unrestricted',
        ])->create();

        $this->assertFalse($pairing->metBy($personal));

        $rockPairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'activity' => 'Climbing and Abseiling',
                    'category' => 'Natural Top Rope',
                    'permit_type' => 'leadership',
                ],
            ],
        ]);

        $tower = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($tower)->scoutPermit([
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
        ])->create();

        $this->assertFalse($rockPairing->metBy($tower));

        $expired = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($expired)->scoutPermit([
            'permit_type' => 'leadership',
        ])->create([
            'expires_on' => now()->subDay()->toDateString(),
        ]);

        $this->assertFalse($pairing->metBy($expired));
    }

    public function test_a_river_permit_does_not_meet_an_open_inland_requirement(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'activity' => 'Canoeing Open Inland',
                    'category' => 'B1',
                ],
            ],
        ]);

        $river = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($river)->scoutPermit([
            'activity' => 'Canoeing River',
            'category' => 'B2',
            'permit_type' => 'leadership',
        ])->create();

        $this->assertFalse($pairing->metBy($river));

        $inland = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($inland)->scoutPermit([
            'activity' => 'Canoeing Open Inland',
            'category' => 'B2',
            'permit_type' => 'leadership',
        ])->create();

        $this->assertTrue($pairing->metBy($inland));

        $sameRiverPairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'activity' => 'Canoeing River',
                    'category' => 'B1',
                ],
            ],
        ]);

        $this->assertTrue($sameRiverPairing->metBy($river));
    }

    public function test_a_permit_must_still_be_valid_on_the_booking_end_date(): void
    {
        $this->travelTo('2026-10-25 12:00:00');

        $pairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'activity' => 'Climbing and Abseiling',
                    'permit_type' => 'leadership',
                ],
            ],
        ]);
        $activity = $pairing->activity;

        $member = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($member)->scoutPermit()->create([
            'expires_on' => '2026-11-01',
        ]);

        $this->assertTrue($pairing->metBy($member));

        $booking = Booking::factory()->create([
            'activity_id' => $activity->id,
            'start_at' => '2026-11-02 09:30:00',
            'end_at' => '2026-11-02 16:00:00',
            'timezone' => 'Europe/London',
        ]);

        $this->assertFalse($pairing->metBy($member, $booking));

        $lastDay = Booking::factory()->create([
            'activity_id' => $activity->id,
            'start_at' => '2026-11-01 09:30:00',
            'end_at' => '2026-11-01 16:00:00',
            'timezone' => 'Europe/London',
        ]);

        $this->assertTrue($pairing->metBy($member, $lastDay));

        $booking->attendees()->attach($member->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $lastDay->attendees()->attach($member->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        $this->assertSame([], $booking->fresh()->leadOptions());
        $this->assertSame(
            ['Adult' => [(string) $member->id => Person::optionLabel($member)]],
            $lastDay->fresh()->leadOptions(),
        );
    }

    public function test_an_nsra_requirement_uses_the_short_name_and_covers_lower_awards(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'nsra',
                'criteria' => ['award' => 'Club Instructor'],
            ],
        ]);

        $this->assertSame(
            'NSRA — Club Instructor',
            $pairing->qualificationRequirements()->first()?->summary,
        );

        $coach = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($coach)->nsra('Club Coach')->create();

        $this->assertTrue($pairing->metBy($coach));

        $tutor = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($tutor)->nsra('YPS Tutor')->create();

        $this->assertFalse($pairing->metBy($tutor));
    }

    public function test_an_archery_gb_requirement_does_not_treat_a_coach_as_an_instructor(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'archery_gb_awards',
                'criteria' => ['award' => 'Instructor Award'],
            ],
        ]);

        $this->assertSame(
            'Archery GB — Instructor Award',
            $pairing->qualificationRequirements()->first()?->summary,
        );

        $plus = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($plus)->archeryGb('Instructor Plus')->create();

        $this->assertTrue($pairing->metBy($plus));

        $coach = User::factory()->teamMember()->create();
        Qualification::factory()->forMember($coach)->archeryGb('Session Coach')->create();

        $this->assertFalse($pairing->metBy($coach));
    }

    public function test_a_requirement_does_not_keep_a_category_without_a_group(): void
    {
        $pairing = $this->offering([
            [
                'kind' => 'scout_permit',
                'criteria' => [
                    'category' => 'B1',
                ],
            ],
        ]);

        $this->assertSame([], $pairing->qualificationRequirements()->first()?->criteria);
    }

    public function test_a_system_admin_can_set_and_clear_alternatives(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->teamManager()->create();
        $audience = Audience::factory()->create(['name' => 'Scouts']);

        $this->actingAs($manager);
        $this->get(ActivityResource::getUrl('create'))->assertForbidden();

        $this->actingAs($admin);

        Livewire::test(CreateActivity::class)
            ->fillForm([
                'name' => 'Scout climbing',
                'activityAudiences' => [
                    [
                        'audience_id' => $audience->id,
                        'qualificationRequirements' => [
                            [
                                'kind' => 'scout_permit',
                                'group' => 'Climbing and Abseiling',
                                'permit_type' => 'leadership',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $activity = Activity::query()->where('name', 'Scout climbing')->first();
        $this->assertInstanceOf(Activity::class, $activity);

        $pairing = $activity->activityAudiences()->first();
        $this->assertInstanceOf(ActivityAudience::class, $pairing);
        $this->assertTrue($pairing->requiresQualification());
        $this->assertSame(
            'Scout permit — Climbing and Abseiling — Leadership',
            $pairing->qualificationRequirements()->first()?->summary,
        );

        $this->get(ActivityResource::getUrl('view', ['record' => $activity]))
            ->assertOk();

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => ViewActivity::class,
        ])->assertSee('Scout permit — Climbing and Abseiling — Leadership');

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->callTableAction('edit', $pairing, data: [
            'qualificationRequirements' => [],
        ])->assertHasNoFormErrors();

        $this->assertFalse($pairing->fresh()->requiresQualification());

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => ViewActivity::class,
        ])->assertSee('This audience needs no qualifications.');
    }

    public function test_a_requirement_row_stores_one_scout_group(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $audience = Audience::factory()->create();
        $this->actingAs($admin);

        Livewire::test(CreateActivity::class)
            ->fillForm([
                'name' => 'Canoeing',
                'activityAudiences' => [
                    [
                        'audience_id' => $audience->id,
                        'qualificationRequirements' => [
                            [
                                'kind' => 'scout_permit',
                                'group' => 'Canoeing Open Inland',
                                'node' => 'B2',
                            ],
                            [
                                'kind' => 'scout_permit',
                                'group' => 'Canoeing River',
                                'node' => 'B2',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $activity = Activity::query()->where('name', 'Canoeing')->first();
        $this->assertInstanceOf(Activity::class, $activity);

        $this->assertSame(2, $activity->activityAudiences()->first()?->qualificationRequirements()->count());
        $this->assertSame(
            ['Canoeing Open Inland', 'Canoeing River'],
            $activity->activityAudiences()->firstOrFail()->qualificationRequirements()->orderBy('sort')->get()->map(fn ($row) => $row->criteria['activity'])->all(),
        );
    }

    public function test_creating_an_activity_requires_at_least_one_audience(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateActivity::class)
            ->fillForm([
                'name' => 'No audience yet',
                'activityAudiences' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['activityAudiences']);
    }

    public function test_cannot_remove_the_last_audience_from_an_activity(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $pairing = $this->offering();
        $activity = $pairing->activity;
        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->callTableAction('delete', $pairing)
            ->assertNotified(__('An activity must keep at least one audience.'));

        $this->assertTrue($activity->activityAudiences()->whereKey($pairing->id)->exists());
    }

    public function test_can_remove_an_audience_when_another_remains(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $firstAudience = Audience::factory()->create();
        $secondAudience = Audience::factory()->create();
        $activity = Activity::factory()
            ->withAudience($firstAudience)
            ->andAudience($secondAudience)
            ->create();
        $first = $activity->activityAudiences()->where('audience_id', $firstAudience->id)->sole();
        $second = $activity->activityAudiences()->where('audience_id', $secondAudience->id)->sole();
        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->callTableAction('delete', $first);

        $this->assertFalse($activity->activityAudiences()->whereKey($first->id)->exists());
        $this->assertTrue($activity->activityAudiences()->whereKey($second->id)->exists());
    }

    public function test_adding_qualifications_preselects_the_only_audience(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $activity = Activity::factory()->withoutAudiences()->create();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->mountTableAction('create')
            ->assertSet('mountedActions.0.data.audience_id', $audience->id);

        Audience::factory()->create(['name' => 'Guides']);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->mountTableAction('create')
            ->assertSet('mountedActions.0.data.audience_id', null);
    }

    public function test_a_requirement_category_stays_hidden_until_a_group_is_chosen(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $activity = $this->offering()->activity;
        $this->actingAs($admin);

        Livewire::test(ActivityAudiencesRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => EditActivity::class,
        ])->mountTableAction('create')
            ->fillForm([
                'qualificationRequirements' => [
                    ['kind' => 'scout_permit'],
                ],
            ])
            ->assertFormFieldIsHidden('qualificationRequirements.0.node')
            ->fillForm([
                'qualificationRequirements' => [
                    [
                        'kind' => 'scout_permit',
                        'group' => 'Canoeing River',
                    ],
                ],
            ])
            ->assertFormFieldIsVisible('qualificationRequirements.0.node')
            ->assertFormFieldIsVisible('qualificationRequirements.0.permit_type');
    }

    /**
     * @param  list<array{kind: string, criteria?: array<string, mixed>}>  $requirements
     */
    private function offering(array $requirements = []): ActivityAudience
    {
        $audience = Audience::factory()->create();

        return Activity::factory()
            ->withAudience($audience, $requirements)
            ->create()
            ->activityAudiences()
            ->sole();
    }
}
