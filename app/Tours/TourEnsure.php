<?php

namespace App\Tours;

/**
 * Named preconditions recognised by resources/js/tours.js.
 *
 * Handlers must open UI without .click() on a step that uses advanceOn('click')
 * for the same control — that double-advances and skips the following step.
 */
final class TourEnsure
{
    public const UserMenuOpen = 'user-menu-open';

    public const HelpModalOpen = 'help-modal-open';

    public const NotificationCentreOpen = 'notification-centre-open';

    public const RespondMenuOpen = 'respond-menu-open';

    public const RespondMenuClosed = 'respond-menu-closed';

    public const PassModalOpen = 'pass-modal-open';

    public const GiveActivityModalOpen = 'give-activity-modal-open';

    public const GiveVenueModalOpen = 'give-venue-modal-open';

    /** Dismiss the open Filament action modal (Pass / Give, etc.). */
    public const ModalClosed = 'modal-closed';

    public const BookingActivityLabelOpen = 'booking-activity-label-open';

    public const CompleteDebriefModalOpen = 'complete-debrief-modal-open';

    /** Expand the guest-list group that contains the lead-tour person row. */
    public const LeadPersonVisible = 'lead-person-visible';

    public const LeadPersonModalOpen = 'lead-person-modal-open';

    public const LeadPersonQualificationsTab = 'lead-person-qualifications-tab';

    public const LeadPersonKeysTab = 'lead-person-keys-tab';

    public const TaskRespondMenuOpen = 'task-respond-menu-open';

    public const BookingPeopleMenuOpen = 'booking-people-menu-open';

    public const BookingInviteModalOpen = 'booking-invite-modal-open';

    public const BookingAddModalOpen = 'booking-add-modal-open';

    /** Close any open modal, then expand the guest-list group for the attendance tour person. */
    public const BookingAttendancePersonVisible = 'booking-attendance-person-visible';

    public const BookingAttendanceMenuOpen = 'booking-attendance-menu-open';

    public const BookingEditAttendanceModalOpen = 'booking-edit-attendance-modal-open';

    public const InviteMemberModalOpen = 'invite-member-modal-open';

    public const EquipmentAddSetModalOpen = 'equipment-add-set-modal-open';
}
