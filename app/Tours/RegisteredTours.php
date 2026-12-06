<?php

declare(strict_types=1);

namespace App\Tours;

use App\Tours\Contracts\Tour;

final class RegisteredTours
{
    /**
     * Shared Help catalogue for Member and Teams panels.
     * Keep entries alphabetical by Role\Tour class.
     *
     * @return list<class-string<Tour>>
     */
    public static function all(): array
    {
        return [
            Assignee\RespondToTaskTour::class,
            Attendee\BookingViewTour::class,
            Attendee\MaybeBookingTour::class,
            Attendee\RespondToBookingTour::class,
            LeadInstructor\CompleteDebriefTour::class,
            LeadInstructor\LeadInstructorTour::class,
            Manager\ActivitiesTour::class,
            Manager\CreateBookingTour::class,
            Manager\EquipmentSetsTour::class,
            Manager\InviteBookingPeopleTour::class,
            Manager\InviteTeamMembersTour::class,
            Manager\ManageBookingAttendanceTour::class,
            Manager\MerchandiseBackordersTour::class,
            Manager\MerchandiseCatalogueTour::class,
            Manager\MerchandiseGoodsInTour::class,
            Manager\MerchandiseOrderReviewTour::class,
            Manager\MerchandisePickingTour::class,
            Manager\MerchandiseStockTour::class,
            Manager\OrganiseEquipmentSetsTour::class,
            Manager\VenuesTour::class,
            Member\LogbookTour::class,
            Member\MerchandiseShopTour::class,
            Member\OpenTeamTour::class,
            Member\PassKeyTour::class,
            User\AvatarTour::class,
            User\CalendarFeedsTour::class,
            User\DashboardTour::class,
            User\InboxTour::class,
        ];
    }
}
