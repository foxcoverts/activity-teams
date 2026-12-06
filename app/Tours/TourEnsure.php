<?php

declare(strict_types=1);

namespace App\Tours;

/**
 * Named preconditions recognised by resources/js/tours.js.
 *
 * Handlers must open UI without .click() on a step that uses advanceOn('click')
 * for the same control — that double-advances and skips the following step.
 *
 * Soft Filament confirmation modals (explore without committing):
 * 1. Trigger step: data-tour on the action, allowPageInteraction(), advanceOn('click'),
 *    skipIfMissing() when the action can be absent.
 * 2. Modal step: TourStep::softModal(TourEnsure::YourModalOpen, …) — targets the open
 *    window, opens via ensure on Previous, advances when the dialog closes (cancel or
 *    confirm). Add the ensure constant here and a matching ensure* handler in tours.js
 *    that opens the dialog (click the trigger only when this step is not the advanceOn
 *    target — softModal runs after advanceOn already opened it). Triggers that open a
 *    soft modal must not use Driver advanceOn: moveNext before mountAction skips the
 *    modal step (issue #164). The runner waits for `.fi-modal-open` then drives.
 * 3. Optional following step: ensure(TourEnsure::ModalClosed) so Previous does not leave
 *    a stale dialog open.
 *
 * Do not rely on data-tour alone for the open modal — Alpine can hide it and Driver
 * latches onto a dummy placeholder. TourStep::softModal() uses the open window selector.
 *
 * Header / navbar shortcuts that appear after an action (cart after add-to-basket):
 * use TourStep::navbarShortcut('data-tour-key', …). That waits for the control, dismisses
 * Filament notifications that often cover top-right chrome, then soft-stops on click
 * with navigation handoff. Prefer that over a hand-rolled ensure + advanceOn pair.
 */
final class TourEnsure
{
    public const string UserMenuOpen = 'user-menu-open';

    public const string HelpModalOpen = 'help-modal-open';

    public const string NotificationCentreOpen = 'notification-centre-open';

    public const string RespondMenuOpen = 'respond-menu-open';

    public const string RespondMenuClosed = 'respond-menu-closed';

    public const string PassModalOpen = 'pass-modal-open';

    public const string GiveActivityModalOpen = 'give-activity-modal-open';

    public const string GiveVenueModalOpen = 'give-venue-modal-open';

    /** Dismiss the open Filament action modal (Pass / Give, etc.). */
    public const string ModalClosed = 'modal-closed';

    public const string BookingActivityLabelOpen = 'booking-activity-label-open';

    public const string CompleteDebriefModalOpen = 'complete-debrief-modal-open';

    /** Expand the guest-list group that contains the lead-tour person row. */
    public const string LeadPersonVisible = 'lead-person-visible';

    public const string LeadPersonModalOpen = 'lead-person-modal-open';

    public const string LeadPersonQualificationsTab = 'lead-person-qualifications-tab';

    public const string LeadPersonKeysTab = 'lead-person-keys-tab';

    public const string TaskRespondMenuOpen = 'task-respond-menu-open';

    public const string BookingPeopleMenuOpen = 'booking-people-menu-open';

    public const string BookingInviteModalOpen = 'booking-invite-modal-open';

    public const string BookingAddModalOpen = 'booking-add-modal-open';

    /** Close any open modal, then expand the guest-list group for the attendance tour person. */
    public const string BookingAttendancePersonVisible = 'booking-attendance-person-visible';

    public const string BookingAttendanceMenuOpen = 'booking-attendance-menu-open';

    public const string BookingEditAttendanceModalOpen = 'booking-edit-attendance-modal-open';

    public const string InviteMemberModalOpen = 'invite-member-modal-open';

    public const string EquipmentAddSetModalOpen = 'equipment-add-set-modal-open';

    public const string LogbookAddModalOpen = 'logbook-add-modal-open';

    public const string LogbookIgnoreModalOpen = 'logbook-ignore-modal-open';

    public const string LogbookAddSessionModalOpen = 'logbook-add-session-modal-open';

    public const string MerchandiseItemVariantsTab = 'merchandise-item-variants-tab';

    public const string MerchandiseItemPersonalisationTab = 'merchandise-item-personalisation-tab';

    public const string MerchandiseItemStockTab = 'merchandise-item-stock-tab';

    public const string MerchandiseAcceptModalOpen = 'merchandise-accept-modal-open';

    public const string MerchandiseDeclineModalOpen = 'merchandise-decline-modal-open';

    public const string MerchandiseAdjustPriceModalOpen = 'merchandise-adjust-price-modal-open';

    public const string MerchandiseOrderDiscountModalOpen = 'merchandise-order-discount-modal-open';

    public const string MerchandiseBackordersBoardReady = 'merchandise-backorders-board-ready';

    public const string MerchandiseSendBackorderModalOpen = 'merchandise-send-backorder-modal-open';

    public const string MerchandiseHandOverModalOpen = 'merchandise-hand-over-modal-open';

    /**
     * Orders list “click New orders” step: pre-skipped when status=submitted and
     * member=all are already applied (e.g. arrived from Manager New orders).
     */
    public const string OrdersReviewFiltersNeeded = 'orders-review-filters-needed';

    /**
     * Wait for a navbarShortcut step’s element and clear covering toasts.
     * Prefer TourStep::navbarShortcut() over wiring this ensure by hand.
     */
    public const string NavbarShortcutReady = 'navbar-shortcut-ready';

    /** @deprecated Use TourStep::navbarShortcut() / NavbarShortcutReady. */
    public const string ShopBasketVisible = 'shop-basket-visible';

    public const string ShopRemoveAllModalOpen = 'shop-remove-all-modal-open';
}
