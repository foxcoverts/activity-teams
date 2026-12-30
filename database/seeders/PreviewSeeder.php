<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TeamFeature;
use App\Models\Activity;
use App\Models\ActivityAudience;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Document;
use App\Models\Key;
use App\Models\Lock;
use App\Models\NewsPost;
use App\Models\Qualification;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Local preview dataset. Every account uses the password `password`.
 *
 * - johnny.admin@example.com — Johnny Admin, system admin
 * - adam.climbs@example.com — Adam Climbs, Climbing Team manager
 * - bob.climbs@example.com — Bob Climbs, Climbing Team member
 * - erin.climbs@example.com — Erin Climbs, Climbing Team member
 * - charlie.wardens@example.com — Charlie Wardens, Warden Team manager
 * - dave.wardens@example.com — Dave Wardens, Warden Team member and Climbing Team member
 *
 * Run with `php artisan db:seed --class=PreviewSeeder`.
 */
class PreviewSeeder extends Seeder
{
    // use WithoutModelEvents;

    const REQUIRES_SCOUT_CLIMBING_PERMIT = ['kind' => 'scout_permit', 'criteria' => ['activity' => 'Climbing and Abseiling', 'permit_type' => 'leadership']];

    const REQUIRES_GIRLGUIDING_CLIMBING = ['kind' => 'girlguiding', 'criteria' => ['scheme' => 'Climbing']];

    const REQUIRES_CWI = ['kind' => 'mountain_training', 'criteria' => ['award' => 'Climbing Wall Instructor']];

    const REQUIRES_CWI_ABSEIL = ['kind' => 'mountain_training', 'criteria' => ['award' => 'Climbing Wall Instructor (Abseil)']];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'johnny.admin@example.com'],
            [
                'name' => 'Johnny Admin',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'is_system_admin' => true,
                'privacy_notice_accepted_at' => now(),
            ]
        );
        $climbingManager = User::query()->firstOrCreate(
            ['email' => 'adam.climbs@example.com'],
            [
                'name' => 'Adam Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        $bobClimbs = User::query()->firstOrCreate(
            ['email' => 'bob.climbs@example.com'],
            [
                'name' => 'Bob Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        $erinClimbs = User::query()->firstOrCreate(
            ['email' => 'erin.climbs@example.com'],
            [
                'name' => 'Erin Climbs',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );
        $wardenManager = User::query()->firstOrCreate(
            ['email' => 'charlie.wardens@example.com'],
            [
                'name' => 'Charlie Wardens',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
            ]
        );
        $daveWardens = User::query()->firstOrCreate(
            ['email' => 'dave.wardens@example.com'],
            [
                'name' => 'Dave Wardens',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'remember_token' => Str::random(10),
                'timezone' => 'Europe/London',
                'privacy_notice_accepted_at' => now(),
            ]
        );

        $this->ensureQualification($climbingManager, 'mountain_training', [
            'award' => 'Rock Climbing Instructor',
        ]);
        $this->ensureQualification($climbingManager, 'mountain_training', [
            'award' => 'Climbing Wall Development Instructor',
        ]);
        $this->ensureQualification($climbingManager, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Natural Lead Climbing',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct and supervise top rope climbs, lead climbs and abseils on single pitch rock and artificial walls.',
        ], now()->addYears(3)->toDateString());
        $this->ensureQualification($climbingManager, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Natural Lead Climbing',
            'permit_type' => 'supervisory',
            'restrictions' => 'Instruct and supervise top rope climbs, lead climbs and abseils on single pitch rock and artificial walls.',
        ], now()->addYears(3)->toDateString());
        $this->ensureQualification($bobClimbs, 'mountain_training', [
            'award' => 'Indoor Climbing Assistant',
        ]);
        $this->ensureQualification($bobClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct a single top-rope climb on artificial walls.',
        ], now()->addYear()->toDateString());
        $this->ensureQualification($daveWardens, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct two climbs or a single abseil on artificial walls.',
        ], now()->addYears(2)->toDateString());
        $this->ensureQualification($erinClimbs, 'mountain_training', [
            'award' => 'Climbing Wall Instructor',
        ]);
        $this->ensureQualification($erinClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'leadership',
            'restrictions' => 'Instruct two climbs or a single abseil on artificial walls.',
        ], now()->addYears(2)->toDateString());
        $this->ensureQualification($erinClimbs, 'scout_permit', [
            'activity' => 'Climbing and Abseiling',
            'category' => 'Artificial Top Rope',
            'permit_type' => 'supervisory',
            'restrictions' => 'Supervise three climbs at Fox Coverts Campsite.',
        ], now()->addYears(2)->toDateString());

        $audiences = $this->seedAudiences();

        $climbingActivity = $this->seedClimbingActivity($audiences);
        $abseilingActivity = $this->seedAbseilingActivity($audiences);
        $climbingAccessActivity = $this->seedClimbingAccessActivity($audiences['team']);
        $wardenActivity = $this->seedWardenActivity($audiences['team']);

        $foxCovertsVenue = $this->seedFoxCovertsVenue();
        $lopcVenue = $this->seedLOPCVenue();
        $greenTowersVenue = $this->seedGreenTowersVenue();

        $campsiteClimbingLock = $this->seedLock('Campsite Climbing', $foxCovertsVenue, [$climbingActivity, $abseilingActivity, $climbingAccessActivity]);
        $climbingManagerKey = $this->seedKey("Adam's Climbing Key", [$campsiteClimbingLock]);
        $climbingSpareKey = $this->seedKey('Climbing Spare Key', [$campsiteClimbingLock]);

        $campsiteWardenLock = $this->seedLock('Campsite Warden', $foxCovertsVenue, [$wardenActivity], [$campsiteClimbingLock]);
        $wardenManagerKey = $this->seedKey("Charlie's Warden Key", [$campsiteWardenLock]);
        $daveWardenKey = $this->seedKey("Dave's Warden Key", [$campsiteWardenLock]);

        $climbingTeam = $this->seedClimbingTeam();
        $climbingTeam->addActivity($climbingActivity);
        $climbingTeam->addActivity($abseilingActivity);
        $climbingTeam->addActivity($climbingAccessActivity);
        $climbingTeam->addVenue($foxCovertsVenue);
        $climbingTeam->addVenue($lopcVenue);
        $climbingTeam->addVenue($greenTowersVenue);
        $climbingTeam->setDefaultAudience($climbingActivity, $audiences['scouts']);
        $climbingTeam->setDefaultAudience($abseilingActivity, $audiences['scouts']);
        $climbingTeam->setDefaultAudience($climbingAccessActivity, $audiences['team']);
        $climbingTeam->setDefaultActivity($climbingActivity);
        $climbingTeam->setDefaultVenue($foxCovertsVenue);

        $wardenTeam = $this->seedWardenTeam();
        $wardenTeam->addActivity($wardenActivity);
        $wardenTeam->addVenue($foxCovertsVenue);
        $wardenTeam->setDefaultAudience($wardenActivity, $audiences['team']);
        $wardenTeam->setDefaultActivity($wardenActivity);
        $wardenTeam->setDefaultVenue($foxCovertsVenue);

        $climbingTeam->grant($climbingManager, MembershipRole::Manager);
        $climbingTeam->grant($bobClimbs, MembershipRole::Member);
        $climbingTeam->grant($daveWardens, MembershipRole::Member);
        $climbingTeam->grant($erinClimbs, MembershipRole::Member);

        $wardenTeam->grant($wardenManager, MembershipRole::Manager);
        $wardenTeam->grant($daveWardens, MembershipRole::Member);

        $climbingManagerKey->update(['holder_id' => $climbingManager->id]);
        $climbingSpareKey->update(['holder_id' => $erinClimbs->id]);
        $wardenManagerKey->update(['holder_id' => $wardenManager->id]);
        $daveWardenKey->update(['holder_id' => $daveWardens->id]);

        // published news post
        NewsPost::query()->firstOrCreate(
            ['slug' => 'caput-flammis-obortae-inarimen'],
            [
                'team_id' => $climbingTeam->id,
                'author_id' => $climbingManager->id,
                'title' => 'Caput flammis obortae Inarimen',
                'body' => <<<'EOS'
## Positoris largis inpia tenuit

Lorem markdownum prece frustra greges tonitrua mihi virtutis facti dant ante
infantem quam, taedae hiatus matrisque tecta! In *seram has Argos* caelitibus
sim subdit longoque, peccasse quae faveas. Vulgarunt inposuit quondam. Est
Eurotan? Parsque et Cipe cupiuntque mento: et foedera neque inter et Parnasia
cetera, moenia, secutum, faverat.

## Nec tamen fides auro

Ut fallere cortice perfide etiamnum. Mihi tecta ardebat clamanti est, hoc
dextra, occidit, praeclusaque super.

> Imbres tenuerunt vires temperat clam decentia mentita utilis, nisi usum. Humus
> quoque et sustinui caesumque Themis narremur mea, probarunt, locuta medii
> altum de? Inpune sed adunco, *nostros atque* cauda nulla illic et protinus
> spectat? Elementaque pennas magnanimus, retia fugit per quam iam vespere sine
> Quin.

## Defensatque voce ventis moderata

Venerat inque conplexus `log_paper` Amazone limina manet illa sunt ad! Quotiens
moenia et et seque semper; feror pectora accensus oculos, est opus Aegides
retinens pectore. Simul in flamma Thisbes sub natis deficiunt Phoebo? Tanta fata
esse fortibus Stygia sollicitatque loco. Ambustique et atque falleret `tween`
inprudens desunt pavore reget errabant.
EOS,
                'published_at' => now(),
                'notified_at' => now(),
            ]
        );

        // draft news post
        NewsPost::query()->firstOrCreate(
            ['slug' => 'spectantur-petit'],
            [
                'team_id' => $climbingTeam->id,
                'author_id' => $climbingManager->id,
                'title' => 'Spectantur petit',
                'body' => <<<'EOS'
Esse repugnas mihi, inobrutus vasti rura. Et Persea sua, cum, fata aut? Sui
nulla inputet quasi iusserat tenuere Agamemnonis inserui senior semicaper pater
anima oculos.

Transformat Anius [redditur elabique](#gradus-posses) contingere auribus
mollibus, furoris licet. Constitit telluris, est rauco pretium veniam, fata nunc
reliquit, **ablata**: prius hoc cum ut mora. Ferunt sine: cauda tabe Arethusa,
quod est `prom` intremuere parato nutrita. Et illos. Quam haerens malit in
conditus attraxerat et obnoxia nefas aut nec diversi damus.

## Gradus posses

> Erexit et motus cursu palmas qua tulit pennis! Cornua spoliantis illius; quod
> aranea, in dotem: telumque nubibus sum Myrrhae.

Culpa et turis occidit ferre pro divino et una dum: et Aeneas infelix veni
pericula nec `disk_sprite` et pars. Narremur aberant; fuga ad: illa miser
interdumque quorum, divino? Frigus longius Haemonio, vi non strepitum repperit
prodest solet alto **ictu**, regique? Filia falce motatque fallaci, est maior
volucres vivacisque caede surgere; vel adest harenae!
EOS,
            ]
        );

        $this->seedDocument($climbingTeam, $climbingManager);

        $towerSettingDate = $this->nextAnnualBookingDate(3, 1);
        $kitInspectionDate = $this->nextAnnualBookingDate(1, 31);
        $date1stMarch = $towerSettingDate->copy()->setDate($towerSettingDate->year, 3, 1);
        $date31stJanuary = $kitInspectionDate->copy()->setDate($kitInspectionDate->year, 1, 31);

        // tasks
        $washHoldsTask = $this->seedTask([
            'summary' => 'Wash Climbing Holds',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::High,
            'status' => TaskStatus::NeedsAction,
            'due_at' => $date1stMarch->copy()->setTime(10, 0),
        ]);

        $inspectTask = $this->seedTask([
            'summary' => 'Inspect Kit',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::NeedsAction,
            'due_at' => $date31stJanuary->copy()->setTime(17, 0),
        ], $climbingManager, TaskAttendeeStatus::Accepted);

        $this->seedTask([
            'summary' => 'Order new signs',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::Low,
            'status' => TaskStatus::InProcess,
            'started_at' => now()->subHour(),
        ]);

        // bookings
        $baseBookingAttributes = collect([
            'team_id' => $climbingTeam->id,
            'activity_id' => $climbingActivity->id,
            'audience_id' => $audiences['scouts']->id,
            'venue_id' => $foxCovertsVenue->id,
            'timezone' => 'Europe/London',
        ]);

        $this->seedBooking($baseBookingAttributes->merge([
            'activity_id' => $climbingAccessActivity->id,
            'activity_label' => 'Kit Inspection',
            'audience_id' => $audiences['team']->id,
            'lead_instructor_notes' => 'Preview fixture: kit-inspection',
            'start_at' => $kitInspectionDate,
            'end_at' => $kitInspectionDate->copy()->setTime(15, 0),
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $erinClimbs->id => BookingAttendeeStatus::NeedsAction,
        ], [
            $inspectTask,
        ]);

        $this->seedBooking($baseBookingAttributes->merge([
            'activity_label' => 'Tower Setting',
            'lead_instructor_notes' => 'Preview fixture: tower-setting',
            'start_at' => $towerSettingDate,
            'end_at' => $towerSettingDate->copy()->setTime(15, 0),
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::Tentative,
            $daveWardens->id => BookingAttendeeStatus::NeedsAction,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ], [
            $washHoldsTask,
        ]);

        $saturdayScoutsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0),
            'group_name' => 'Maple Grove Scouts',
            'lead_instructor_notes' => 'Preview fixture: scouts-saturday',
            'notes' => 'x8 Young People',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Tentative,
        ]);
        $saturdayCubsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(13, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(15, 0),
            'group_name' => 'Fernleigh Cubs',
            'lead_instructor_notes' => 'Preview fixture: cubs-saturday',
            'notes' => 'x24 Young People',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ]);
        $sundayScoutsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->addDay()->setTime(10, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->addDay()->setTime(12, 0),
            'group_name' => 'Maple Grove Scouts',
            'lead_instructor_notes' => 'Preview fixture: scouts-sunday',
            'notes' => 'x8 Young People',
        ])->all(), [
            $climbingManager->id => BookingAttendeeStatus::Declined,
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ]);

        $saturdayScoutsBooking->relate($saturdayCubsBooking);
        $saturdayScoutsBooking->relate($sundayScoutsBooking);

        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(2),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(2),
            'group_name' => 'Ashdown Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-two-weeks-out',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
            $erinClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(4),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(4),
            'group_name' => 'Cedarfield Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-four-weeks-out',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $erinClimbs->id,
        ])->all(), [
            $climbingManager->id => Arr::random(BookingAttendeeStatus::cases()),
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(8),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(8),
            'group_name' => 'Oakbridge Cubs',
            'lead_instructor_notes' => 'Preview fixture: session-eight-weeks-out',
            'status' => BookingStatus::Tentative,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
            $erinClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(12),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(12),
            'group_name' => 'Birchwood Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-twelve-weeks-out',
            'status' => BookingStatus::Tentative,
        ])->all(), [
            $climbingManager->id => BookingAttendeeStatus::NeedsAction,
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::NeedsAction,
            $erinClimbs->id => BookingAttendeeStatus::NeedsAction,
        ]);
    }

    /**
     * @return array<string, Audience>
     */
    private function seedAudiences(): array
    {
        return [
            'scouts' => Audience::query()->firstOrCreate(['name' => 'Scouts']),
            'girlguides' => Audience::query()->firstOrCreate(['name' => 'Girlguides']),
            'public' => Audience::query()->firstOrCreate(['name' => 'Public']),
            'team' => Audience::query()->firstOrCreate(['name' => 'Team']),
        ];
    }

    /**
     * @param  array<string, Audience>  $audiences
     */
    private function seedAbseilingActivity(array $audiences): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Abseiling']);
        $this->ensureActivityAudience($activity, $audiences['scouts'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['girlguides'],
            [self::REQUIRES_GIRLGUIDING_CLIMBING, self::REQUIRES_CWI_ABSEIL],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['public'],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['team'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI_ABSEIL]
        );

        return $activity;
    }

    /**
     * @param  array<string, Audience>  $audiences
     */
    private function seedClimbingActivity(array $audiences): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Climbing']);
        $this->ensureActivityAudience($activity, $audiences['scouts'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['girlguides'],
            [self::REQUIRES_GIRLGUIDING_CLIMBING, self::REQUIRES_CWI],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['public'],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['team'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI]
        );

        return $activity;
    }

    private function seedClimbingAccessActivity(Audience $teamAudience): Activity
    {
        $activity = Activity::query()->updateOrCreate(
            ['name' => 'Climbing Access'],
            ['description' => 'Tower access only - e.g., inspection', 'requires_activity_label' => true]
        );
        $this->ensureActivityAudience($activity, $teamAudience);

        return $activity;
    }

    private function seedWardenActivity(Audience $teamAudience): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Wardening']);
        $this->ensureActivityAudience($activity, $teamAudience);

        return $activity;
    }

    private function seedFoxCovertsVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Fox Coverts Campsite'],
            [
                'street' => 'Newbold Road',
                'city' => 'Kirkby Mallory',
                'postcode' => 'LE9 7QG',
                'country' => 'GB',
                'latitude' => '52.6116754',
                'longitude' => '-1.3357186',
                'requires_centre_qualifications' => false,
            ]
        );
    }

    private function seedLOPCVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Leicester Outdoor Pursuits Centre'],
            [
                'notes' => 'LOPC',
                'street' => 'Loughborough Rd',
                'city' => 'Leicester',
                'postcode' => 'LE4 5PN',
                'country' => 'GB',
                'latitude' => '52.6634794',
                'longitude' => '-1.1268926',
                'requires_centre_qualifications' => false,
            ]
        );
    }

    private function seedGreenTowersVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Green Towers'],
            [
                'notes' => 'Green Towers Hinckley Club for Young People (HC4YP)',
                'street' => 'Richmond Park',
                'street2' => 'Richmond Road',
                'city' => 'Hinckley',
                'postcode' => 'LE10 0DZ',
                'country' => 'GB',
                'latitude' => '52.552557446946',
                'longitude' => '-1.3772392272949',
                'requires_centre_qualifications' => true,
            ]
        );
    }

    /**
     * @param  Activity[]  $activities
     * @param  Lock[]  $covers
     */
    private function seedLock(string $name, ?Venue $venue = null, array $activities = [], array $covers = []): Lock
    {
        $lock = Lock::query()->firstOrCreate(
            ['name' => $name]
        );
        if ($venue instanceof Venue) {
            foreach ($activities as $activity) {
                $this->ensureLockRequiredFor($lock, $activity, $venue);
            }
        }
        $lock->covers()->syncWithoutDetaching($covers);

        return $lock;
    }

    /**
     * @param  Lock[]  $locks
     */
    private function seedKey(string $name, array $locks): Key
    {
        $key = Key::query()->updateOrCreate(
            ['name' => $name]
        );
        $key->locks()->syncWithoutDetaching($locks);

        return $key;
    }

    private function seedClimbingTeam(): Team
    {
        $attributes = [
            'name' => 'Climbing Team',
            'color' => null,
            'mail_from_name' => 'Fox Coverts Climbing Team',
        ];

        $team = Team::query()->firstOrCreate(['slug' => 'climbing'], $attributes);
        $this->ensureTeamFeature($team, TeamFeature::Tasks);
        $team->update($attributes);

        return $team;
    }

    private function seedWardenTeam(): Team
    {
        $attributes = [
            'name' => 'Warden Team',
            'color' => null,
            'mail_from_name' => 'Fox Coverts Warden Team',
        ];

        $team = Team::query()->firstOrCreate(['slug' => 'warden'], $attributes);
        $this->ensureTeamFeature($team, TeamFeature::Tasks);
        $team->update($attributes);

        return $team;
    }

    private function ensureTeamFeature(Team $team, TeamFeature $feature): void
    {
        $activatedAt = $team->featureActivatedAt($feature);
        $team->enableFeature($feature, $activatedAt);
    }

    /**
     * @param  array<int, array<string, array<string, string>|string>>  $qualificationRequirements
     * @param  array<int, array<string, array<string, string>|string>>  $centreRequirements
     */
    private function ensureActivityAudience(Activity $activity, Audience $audience, array $qualificationRequirements = [], array $centreRequirements = []): void
    {
        $pairing = ActivityAudience::query()->firstOrCreate(
            ['activity_id' => $activity->id, 'audience_id' => $audience->id]
        );
        $pairing->qualificationRequirements()->delete();
        foreach ($qualificationRequirements as $qualificationRequirement) {
            $pairing->qualificationRequirements()->create($qualificationRequirement);
        }
        $pairing->centreRequirements()->delete();
        if ($centreRequirements !== []) {
            $centre = $pairing->centreRequirements()->create([]);
            foreach ($centreRequirements as $centreRequirement) {
                $centre->qualificationRequirements()->create([
                    ...$centreRequirement,
                    'activity_audience_id' => $pairing->id,
                ]);
            }
        }
    }

    private function ensureLockRequiredFor(Lock $lock, Activity $activity, Venue $venue): void
    {
        $lock->requirements()->firstOrCreate([
            'activity_id' => $activity->id,
            'venue_id' => $venue->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ensureQualification(User $user, string $kind, array $payload, mixed $expiresOn = null): void
    {
        $query = Qualification::query()
            ->whereBelongsTo($user)
            ->where('kind', $kind);

        foreach ($payload as $key => $value) {
            $query->where('payload->'.$key, $value);
        }

        if ($expiresOn !== null) {
            $query->whereFuture('expires_on');
        }

        if ($query->exists()) {
            return;
        }

        Qualification::record($user, $kind, $payload, $expiresOn);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedTask(array $attributes, ?User $assignedTo = null, TaskAttendeeStatus $status = TaskAttendeeStatus::NeedsAction): Task
    {
        $task = Task::query()->firstOrCreate(
            Arr::only($attributes, ['team_id', 'summary', 'due_at']),
            Arr::except($attributes, ['team_id', 'summary', 'due_at'])
        );
        if ($assignedTo instanceof User) {
            $task->attendance()->updateOrCreate([], [
                'user_id' => $assignedTo->id,
                'status' => $status->value,
            ]);
        }

        return $task;
    }

    private function seedDocument(Team $team, User $uploader): Document
    {
        $title = 'Climbing Session Safety Checklist (Preview)';
        $document = Document::query()
            ->forTeam($team)
            ->where('title', $title)
            ->first();

        if ($document instanceof Document) {
            return $document;
        }

        $filePath = 'documents/'.$team->getKey().'/preview-climbing-session-safety-checklist.pdf';
        if (! Storage::disk('local')->put($filePath, $this->previewDocumentPdf())) {
            throw new \RuntimeException('Could not write the preview document file.');
        }

        return Document::query()->create([
            'team_id' => $team->getKey(),
            'uploader_id' => $uploader->getKey(),
            'title' => $title,
            'notes' => 'Preview copy only. Refer to the team’s approved activity procedures.',
            'file_path' => $filePath,
            'file_name' => 'Climbing session safety checklist.pdf',
        ]);
    }

    private function previewDocumentPdf(): string
    {
        $stream = "BT\n/F1 16 Tf\n72 720 Td\n(Preview copy - refer to your team's approved activity procedures.) Tj\nET";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, BookingAttendeeStatus>  $attendees
     * @param  Task[]  $tasks
     */
    private function seedBooking(array $attributes, array $attendees = [], array $tasks = []): Booking
    {
        $booking = Booking::query()
            ->where('team_id', $attributes['team_id'])
            ->where('lead_instructor_notes', $attributes['lead_instructor_notes'])
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereFuture('end_at')
            ->first();

        if ($booking instanceof Booking) {
            return $booking;
        }

        $booking = Booking::query()->create(
            Arr::except($attributes, ['status', 'lead_instructor_id'])
        );
        if (isset($attributes['lead_instructor_id']) && is_string($attributes['lead_instructor_id'])) {
            $attendees[$attributes['lead_instructor_id']] = BookingAttendeeStatus::Accepted;
        }
        foreach ($attendees as $attendee => $status) {
            $booking->attendees()->syncWithoutDetaching([
                $attendee => [
                    'status' => $status->value,
                ],
            ]);
        }
        foreach ($tasks as $task) {
            $booking->attachTask($task);
        }
        switch (Arr::get($attributes, 'status', BookingStatus::Tentative)) {
            case BookingStatus::Confirmed:
                if (is_null(Arr::get($attributes, 'lead_instructor_id', null)) && Arr::get($attributes, 'requires_lead_instructor', true)) {
                    break;
                }
            case BookingStatus::Cancelled:
                $booking->update(Arr::only($attributes, ['status', 'lead_instructor_id']));
                break;
        }

        return $booking;
    }

    private function nextAnnualBookingDate(int $month, int $day): Carbon
    {
        $today = today();
        $date = $today->copy()->setDate($today->year, $month, $day);

        if ($date->lt($today)) {
            $date->addYear();
        }

        $bookingDate = $date->copy()->previous(Carbon::SATURDAY)->setTime(9, 0);

        if ($bookingDate->copy()->setTime(15, 0)->lte(now())) {
            $bookingDate = $date->addYear()->previous(Carbon::SATURDAY)->setTime(9, 0);
        }

        return $bookingDate;
    }
}
