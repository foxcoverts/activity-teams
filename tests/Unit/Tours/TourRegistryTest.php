<?php

declare(strict_types=1);

namespace Tests\Unit\Tours;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Tours\Assignee\RespondToTaskTour;
use App\Tours\Attendee\BookingViewTour;
use App\Tours\Attendee\MaybeBookingTour;
use App\Tours\Attendee\RespondToBookingTour;
use App\Tours\LeadInstructor\CompleteDebriefTour;
use App\Tours\LeadInstructor\LeadInstructorTour;
use App\Tours\Manager\ActivitiesTour;
use App\Tours\Manager\CreateBookingTour;
use App\Tours\Manager\EquipmentSetsTour;
use App\Tours\Manager\InviteBookingPeopleTour;
use App\Tours\Manager\InviteTeamMembersTour;
use App\Tours\Manager\ManageBookingAttendanceTour;
use App\Tours\Manager\MerchandiseBackordersTour;
use App\Tours\Manager\MerchandiseCatalogueTour;
use App\Tours\Manager\MerchandiseGoodsInTour;
use App\Tours\Manager\MerchandiseOrderReviewTour;
use App\Tours\Manager\MerchandisePickingTour;
use App\Tours\Manager\MerchandiseStockTour;
use App\Tours\Manager\OrganiseEquipmentSetsTour;
use App\Tours\Manager\VenuesTour;
use App\Tours\Member\LogbookTour;
use App\Tours\Member\MerchandiseShopTour;
use App\Tours\Member\OpenTeamTour;
use App\Tours\Member\PassKeyTour;
use App\Tours\RegisteredTours;
use App\Tours\TourRegistry;
use App\Tours\User\AvatarTour;
use App\Tours\User\CalendarFeedsTour;
use App\Tours\User\DashboardTour;
use App\Tours\User\InboxTour;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Tours\Fixtures\EarlyTour;
use Tests\Unit\Tours\Fixtures\LateAlphaTour;
use Tests\Unit\Tours\Fixtures\LateBetaTour;

final class TourRegistryTest extends TestCase
{
    public function test_all_orders_tours_by_rank_then_key(): void
    {
        $registry = new TourRegistry([LateBetaTour::class, EarlyTour::class, LateAlphaTour::class]);

        $this->assertSame(
            ['fake.early', 'fake.alpha', 'fake.beta'],
            $registry->all()->map->key()->all(),
        );
    }

    public function test_register_tours_merges_without_duplicates(): void
    {
        $registry = new TourRegistry([EarlyTour::class]);

        $registry->registerTours([LateAlphaTour::class]);
        $registry->registerTours([EarlyTour::class]);

        $this->assertSame(['fake.early', 'fake.alpha'], $registry->all()->map->key()->all());
    }

    public function test_set_tours_replaces_the_registered_tours(): void
    {
        $registry = new TourRegistry([EarlyTour::class, LateAlphaTour::class]);

        $registry->setTours([LateBetaTour::class]);

        $this->assertSame(['fake.beta'], $registry->all()->map->key()->all());
    }

    public function test_find_returns_the_tour_with_the_key(): void
    {
        $registry = new TourRegistry([EarlyTour::class, LateAlphaTour::class]);

        $this->assertInstanceOf(LateAlphaTour::class, $registry->find('fake.alpha'));
        $this->assertNull($registry->find('fake.missing'));
    }

    public function test_registered_tours_match_respond_tour_on_member_and_teams_dashboards(): void
    {
        $registry = new TourRegistry(RegisteredTours::all());

        $this->assertTrue(
            $registry->forPage(Dashboard::class)->contains(fn ($tour): bool => $tour->key() === RespondToBookingTour::KEY),
        );
        $this->assertTrue(
            $registry->forPage(TeamsDashboard::class)->contains(fn ($tour): bool => $tour->key() === RespondToBookingTour::KEY),
        );
    }

    public function test_registered_tours_catalogue_is_ordered_by_rank_then_key(): void
    {
        $keys = (new TourRegistry(RegisteredTours::all()))->all()->map->key()->all();

        $this->assertSame([
            DashboardTour::KEY,
            OpenTeamTour::KEY,
            RespondToBookingTour::KEY,
            MaybeBookingTour::KEY,
            RespondToTaskTour::KEY,
            CompleteDebriefTour::KEY,
            LeadInstructorTour::KEY,
            InboxTour::KEY,
            BookingViewTour::KEY,
            CreateBookingTour::KEY,
            InviteBookingPeopleTour::KEY,
            ManageBookingAttendanceTour::KEY,
            PassKeyTour::KEY,
            InviteTeamMembersTour::KEY,
            LogbookTour::KEY,
            ActivitiesTour::KEY,
            EquipmentSetsTour::KEY,
            OrganiseEquipmentSetsTour::KEY,
            VenuesTour::KEY,
            MerchandiseShopTour::KEY,
            MerchandiseCatalogueTour::KEY,
            MerchandiseOrderReviewTour::KEY,
            MerchandiseBackordersTour::KEY,
            MerchandiseGoodsInTour::KEY,
            MerchandisePickingTour::KEY,
            MerchandiseStockTour::KEY,
            CalendarFeedsTour::KEY,
            AvatarTour::KEY,
        ], $keys);
    }
}
