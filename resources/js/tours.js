import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

const PROGRESS_KEY = 'app-tour-progress';

let activeDriver = null;
let activeKey = null;
let activePageClass = null;
let activeSteps = [];
let activeEntryPages = [];
let activeStepOffset = 0;
let suppressRecord = false;
let leaveBound = false;
/** @type {MutationObserver|null} */
let modalAdvanceObserver = null;
let choiceObserver = null;
/**
 * Absolute step index last passed to onHighlightStarted. Used to detect an
 * advanceOn → soft-modal handoff (as opposed to Previous / resume / Start).
 */
let lastHighlightedAbsIndex = null;
/**
 * Soft-modal step is waiting for an in-flight advanceOn open — do not skipIfMissing
 * and do not .click() the trigger again (that can delay or replace Filament's mount).
 */
let softModalAwaitingAdvanceOnOpen = false;

const ensureHandlers = {
    'user-menu-open': ensureUserMenuOpen,
    'help-modal-open': ensureHelpModalOpen,
    'notification-centre-open': ensureNotificationCentreOpen,
    'respond-menu-open': ensureRespondMenuOpen,
    'respond-menu-closed': ensureRespondMenuClosed,
    'task-respond-menu-open': ensureTaskRespondMenuOpen,
    'pass-modal-open': ensurePassModalOpen,
    'give-activity-modal-open': ensureGiveActivityModalOpen,
    'give-venue-modal-open': ensureGiveVenueModalOpen,
    'modal-closed': ensureModalClosed,
    'booking-activity-label-open': ensureBookingActivityLabelOpen,
    'complete-debrief-modal-open': ensureCompleteDebriefModalOpen,
    'lead-person-visible': ensureLeadPersonVisible,
    'lead-person-modal-open': ensureLeadPersonModalOpen,
    'lead-person-qualifications-tab': ensureLeadPersonQualificationsTab,
    'lead-person-keys-tab': ensureLeadPersonKeysTab,
    'booking-people-menu-open': ensureBookingPeopleMenuOpen,
    'booking-invite-modal-open': ensureBookingInviteModalOpen,
    'booking-add-modal-open': ensureBookingAddModalOpen,
    'booking-attendance-person-visible': ensureBookingAttendancePersonVisible,
    'booking-attendance-menu-open': ensureBookingAttendanceMenuOpen,
    'booking-edit-attendance-modal-open': ensureBookingEditAttendanceModalOpen,
    'invite-member-modal-open': ensureInviteMemberModalOpen,
    'equipment-add-set-modal-open': ensureEquipmentAddSetModalOpen,
    'logbook-add-modal-open': ensureLogbookAddModalOpen,
    'logbook-ignore-modal-open': ensureLogbookIgnoreModalOpen,
    'logbook-add-session-modal-open': ensureLogbookAddSessionModalOpen,
    'merchandise-item-variants-tab': ensureMerchandiseItemVariantsTab,
    'merchandise-item-personalisation-tab': ensureMerchandiseItemPersonalisationTab,
    'merchandise-item-stock-tab': ensureMerchandiseItemStockTab,
    'merchandise-accept-modal-open': ensureMerchandiseAcceptModalOpen,
    'merchandise-decline-modal-open': ensureMerchandiseDeclineModalOpen,
    'merchandise-adjust-price-modal-open': ensureMerchandiseAdjustPriceModalOpen,
    'merchandise-order-discount-modal-open': ensureMerchandiseOrderDiscountModalOpen,
    'merchandise-backorders-board-ready': ensureMerchandiseBackordersBoardReady,
    'merchandise-send-backorder-modal-open': ensureMerchandiseSendBackorderModalOpen,
    'merchandise-hand-over-modal-open': ensureMerchandiseHandOverModalOpen,
    'navbar-shortcut-ready': ensureNavbarShortcutReady,
    'shop-basket-visible': ensureNavbarShortcutReady,
    'orders-review-filters-needed': ensureOrdersReviewFiltersNeeded,
    'shop-remove-all-modal-open': ensureShopRemoveAllModalOpen,
};

/**
 * Soft confirmation modals (TourStep::softModal / step.softModal): wait for the
 * open window, redrive off Driver's dummy, advance when the dialog closes.
 */
function stepIsSoftModal(stepMeta) {
    return Boolean(stepMeta?.softModal);
}

/** Header chrome after an action (TourStep::navbarShortcut). */
function stepIsNavbarShortcut(stepMeta) {
    return Boolean(stepMeta?.navbarShortcut)
        || stepMeta?.ensure === 'navbar-shortcut-ready'
        || stepMeta?.ensure === 'shop-basket-visible';
}

function isVisible(element) {
    if (!element || !element.isConnected) {
        return false;
    }

    const style = window.getComputedStyle(element);

    if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
        return false;
    }

    // Parents with x-show/x-cloak keep children' own display intact — use layout size.
    const rect = element.getBoundingClientRect();

    return rect.width > 0 && rect.height > 0;
}

function isEffectivelyDisabled(element) {
    if (!(element instanceof Element)) {
        return true;
    }

    if (
        element.matches(':disabled')
        || element.hasAttribute('disabled')
        || element.getAttribute('aria-disabled') === 'true'
        || element.classList.contains('fi-disabled')
    ) {
        return true;
    }

    // data-tour may wrap the control Filament disables — do not treat large
    // containers (e.g. an open modal) as disabled because a child is.
    const control = element.matches('button, a, [role="button"]')
        ? element
        : element.querySelector(':scope > button, :scope > a, :scope > [role="button"]');

    if (! control) {
        return false;
    }

    return control.matches(':disabled')
        || control.hasAttribute('disabled')
        || control.getAttribute('aria-disabled') === 'true'
        || control.classList.contains('fi-disabled');
}

/**
 * skipIfMissing treats a missing or disabled target as unusable (e.g. Remove all
 * after the basket is empty still has a disabled button in the DOM).
 */
function stepTargetAbsent(step) {
    if (!step?.element) {
        return false;
    }

    const element = document.querySelector(step.element);

    if (!element) {
        return true;
    }

    const disabled = isEffectivelyDisabled(element);

    return step.onlyWhenDisabled ? !disabled : disabled;
}

function ensureUserMenuOpen() {
    const panel = document.querySelector('.fi-user-menu .fi-dropdown-panel');

    if (isVisible(panel)) {
        return;
    }

    const trigger = document.querySelector('.fi-user-menu .fi-dropdown-trigger');

    if (!trigger) {
        return;
    }

    trigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));
}

function ensureHelpModalOpen() {
    if (document.querySelector('[data-tour="member.help.auto-start"]')) {
        return;
    }

    // Open via Livewire — do not click the Help shortcut. That control is the
    // current step's advanceOn target; a programmatic click would advance twice
    // (once from advanceOn, once from Next's moveNext) and skip the last step.
    window.Livewire?.dispatch('tours-open-help');
}

function notificationCentrePanel() {
    return document.querySelector('[data-tour="member.header.inbox-panel"]');
}

function ensureNotificationCentreOpen() {
    if (isVisible(notificationCentrePanel())) {
        return;
    }

    // Open via Livewire — do not click the bell. That control is often the
    // previous step's advanceOn target.
    window.Livewire?.dispatch('tours-open-notifications');
}

function respondMenuRoot() {
    return document.querySelector(
        '[data-tour="member.dashboard.respond-choice"], [data-tour="member.booking.respond-choice"]',
    );
}

function respondMenuPanel() {
    return respondMenuRoot()?.querySelector('.fi-dropdown-panel');
}

function ensureRespondMenuOpen() {
    const panel = respondMenuPanel();

    if (isVisible(panel)) {
        return;
    }

    // Open via the Filament dropdown shell (mousedown), not a .click() on the
    // Respond button — that button is often the current step's advanceOn target.
    const dropdownTrigger = respondMenuRoot()?.querySelector('.fi-dropdown-trigger');

    if (dropdownTrigger) {
        dropdownTrigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));
    }
}

function ensureRespondMenuClosed() {
    const panel = respondMenuPanel();

    if (!isVisible(panel)) {
        return;
    }

    const dropdownTrigger = respondMenuRoot()?.querySelector('.fi-dropdown-trigger');

    if (dropdownTrigger) {
        dropdownTrigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));

        return;
    }

    document.dispatchEvent(new KeyboardEvent('keydown', {
        key: 'Escape',
        code: 'Escape',
        keyCode: 27,
        bubbles: true,
        cancelable: true,
    }));
}

function openDropdownByRoot(root) {
    const panel = root?.querySelector('.fi-dropdown-panel');

    if (isVisible(panel)) {
        return;
    }

    const trigger = root?.querySelector('.fi-dropdown-trigger');

    if (trigger) {
        trigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));
    }
}

function ensureTaskRespondMenuOpen() {
    openDropdownByRoot(document.querySelector('[data-tour="member.dashboard.task-respond-choice"]'));
}

function ensureBookingPeopleMenuOpen() {
    openDropdownByRoot(document.querySelector('[data-tour="teams.booking.people-choice"]'));
}

function ensureBookingInviteModalOpen() {
    if (document.querySelector('[data-tour="teams.booking.invite-panel"]')) {
        return;
    }

    ensureBookingPeopleMenuOpen();
    document.querySelector('[data-tour="teams.booking.invite"]')?.click();
}

function ensureBookingAddModalOpen() {
    if (document.querySelector('[data-tour="teams.booking.add-form"]')) {
        return;
    }

    ensureBookingPeopleMenuOpen();
    document.querySelector('[data-tour="teams.booking.add"]')?.click();
}

function ensureBookingAttendancePersonVisible() {
    ensureModalClosed();
    expandGuestRosterGroup(document.querySelector('[data-tour="teams.booking.attendance-menu"]'));
}

function ensureBookingAttendanceMenuOpen() {
    ensureBookingAttendancePersonVisible();
    openDropdownByRoot(document.querySelector('[data-tour="teams.booking.attendance-menu"]'));
}

function ensureBookingEditAttendanceModalOpen() {
    if (document.querySelector('[data-tour="teams.booking.edit-attendance-form"]')) {
        return;
    }

    ensureBookingAttendanceMenuOpen();
    document.querySelector('[data-tour="teams.booking.edit-attendance"]')?.click();
}

function expandGuestRosterGroup(target) {
    if (!target || isVisible(target)) {
        return;
    }

    const group = target.closest('.guest-roster-group');

    if (!group) {
        return;
    }

    // Expand via Alpine state — do not .click() an advanceOn target in the same turn.
    if (typeof window.Alpine?.$data === 'function') {
        const data = window.Alpine.$data(group);

        if (data) {
            data.expanded = true;

            return;
        }
    }

    const heading = group.querySelector('.invite-group-heading');

    if (heading && heading.getAttribute('aria-expanded') !== 'true') {
        heading.click();
    }
}

function ensureInviteMemberModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="teams.members.add-form"]',
        '[data-tour="teams.members.add"]',
    );
}

function ensureEquipmentAddSetModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="teams.equipment.add-set-form"]',
        '[data-tour="teams.equipment.add-set"]',
    );
}

function ensureLogbookModalOpen(triggerSelector) {
    if (openModalRoot()) {
        return;
    }

    // Previous / resume only — advanceOn handoffs wait for the in-flight open
    // instead of calling ensure (a second click can delay Filament's mountAction).
    document.querySelector(triggerSelector)?.click();
}

function ensureLogbookAddModalOpen() {
    ensureLogbookModalOpen('[data-tour="member.logbook.add"]');
}

function ensureLogbookIgnoreModalOpen() {
    ensureLogbookModalOpen('[data-tour="member.logbook.ignore"]');
}

function ensureLogbookAddSessionModalOpen() {
    ensureLogbookModalOpen('[data-tour="member.logbook.add-session"]');
}

function ensureMerchandiseItemTab(tourKey) {
    const trigger = document.querySelector(`[data-tour="${tourKey}"]`);

    if (!trigger || trigger.classList.contains('fi-active')) {
        return;
    }

    // Tab buttons are not advanceOn targets on the content step.
    trigger.click();
}

function ensureMerchandiseItemVariantsTab() {
    ensureMerchandiseItemTab('teams.merchandise.items.tab-variants');
}

function ensureMerchandiseItemPersonalisationTab() {
    ensureMerchandiseItemTab('teams.merchandise.items.tab-personalisation');
}

function ensureMerchandiseItemStockTab() {
    ensureMerchandiseItemTab('teams.merchandise.items.tab-stock');
}

function ensureMerchandiseAcceptModalOpen() {
    ensureModalFieldVisible(
        '.fi-modal.fi-modal-open .fi-modal-window',
        '[data-tour="teams.merchandise.orders.accept"]',
    );
}

function ensureMerchandiseDeclineModalOpen() {
    ensureModalFieldVisible(
        '.fi-modal.fi-modal-open .fi-modal-window',
        '[data-tour="teams.merchandise.orders.decline"]',
    );
}

function ensureMerchandiseAdjustPriceModalOpen() {
    ensureModalFieldVisible(
        '.fi-modal.fi-modal-open .fi-modal-window',
        '[data-tour="teams.merchandise.orders.adjust-price"]',
    );
}

function ensureMerchandiseOrderDiscountModalOpen() {
    ensureModalFieldVisible(
        '.fi-modal.fi-modal-open .fi-modal-window',
        '[data-tour="teams.merchandise.orders.order-discount"]',
    );
}

function ensureMerchandiseBackordersBoardReady() {
    // The board also renders for a supplier with nothing to order; the page decides.
    const wireHost = document
        .querySelector('[data-tour="teams.merchandise.backorders.supplier"]')
        ?.closest('[wire\\:id]');
    const wireId = wireHost?.getAttribute('wire:id');
    const component = wireId && window.Livewire?.find?.(wireId);

    if (component && typeof component.call === 'function') {
        component.call('tourPrepareBoard');
    }
}

function ensureMerchandiseSendBackorderModalOpen() {
    if (openModalRoot()) {
        return;
    }

    const send = document.querySelector('[data-tour="teams.merchandise.backorders.send"]');

    if (!send || isEffectivelyDisabled(send)) {
        return;
    }

    send.click();
}

function ensureMerchandiseHandOverModalOpen() {
    if (openModalRoot()) {
        return;
    }

    document.querySelector('[data-tour="teams.merchandise.picking.hand-over"]')?.click();
}

function ensureNavbarShortcutReady() {
    // Async wait/dismiss lives in ensureStepTarget — toast often arrives after this sync hook.
}

function ensureOrdersReviewFiltersNeeded() {
    // Pre-skip when filters are already applied; otherwise the member clicks New orders.
}

function merchandiseOrdersReviewFiltersApplied() {
    const listTarget = document.querySelector('[data-tour="teams.merchandise.orders.list"]');
    const wireHost = listTarget?.closest('[wire\\:id]')
        ?? document.querySelector('.fi-resource-list-records-page[wire\\:id], .fi-page[wire\\:id]');
    const wireId = wireHost?.getAttribute('wire:id');
    const component = wireId && window.Livewire?.find?.(wireId);

    if (component && typeof component.get === 'function') {
        const filters = component.get('tableFilters') ?? {};

        if (filters?.status?.value === 'submitted' && filters?.user_id?.value === 'all') {
            return true;
        }
    }

    // Query-string handoff from Manager / recovery before Livewire hydrates filters.
    const params = new URLSearchParams(window.location.search);

    return params.get('filters[status][value]') === 'submitted'
        && params.get('filters[user_id][value]') === 'all';
}

function ensureShopRemoveAllModalOpen() {
    ensureModalFieldVisible(
        '.fi-modal.fi-modal-open .fi-modal-window',
        '[data-tour="teams.shop.remove-all"]',
    );
}

function isDriverDummyElement(element) {
    return element?.id === 'driver-dummy-element';
}

/**
 * When ensure opens a modal after Driver already latched onto the dummy
 * placeholder, refresh() will not re-query the selector — re-drive the step.
 */
function redriveIfHighlightingDummy(instance, localIndex) {
    if (! instance || ! isDriverDummyElement(instance.getActiveElement?.())) {
        return false;
    }

    instance.drive(localIndex);

    return true;
}

function dismissFilamentNotifications() {
    document
        .querySelectorAll('.fi-no-notification-close-btn')
        .forEach((button) => button.click());
}

/**
 * Add-to-basket toasts often mount a beat after the header cart. Wait briefly,
 * dismiss them, then wait for them to leave so the cart stays clickable.
 */
async function dismissFilamentNotificationsSoon(timeoutMs = 2500) {
    const appeared = await waitForSelector('.fi-no-notification-close-btn', timeoutMs);

    if (!appeared) {
        return;
    }

    dismissFilamentNotifications();
    await waitForSelectorGone('.fi-no-notification', 2000);
}

function ensureModalFieldVisible(fieldSelector, triggerSelector) {
    if (document.querySelector(fieldSelector)) {
        return;
    }

    const trigger = document.querySelector(triggerSelector);

    // Safe: this ensure runs on the modal step; the trigger is not this step's advanceOn.
    trigger?.click();
}

function ensurePassModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="member.keys.pass-holder"]',
        '[data-tour="member.keys.pass"]',
    );
}

function ensureGiveActivityModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="teams.activities.give-activity"]',
        '[data-tour="teams.activities.give"]',
    );
}

function ensureGiveVenueModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="teams.venues.give-venue"]',
        '[data-tour="teams.venues.give"]',
    );
}

function openModalRoot() {
    return document.querySelector('.fi-modal.fi-modal-open');
}

function ensureModalClosed() {
    const openModal = openModalRoot();

    if (!openModal) {
        return;
    }

    const closeButton = openModal.querySelector('.fi-modal-close-btn');

    if (closeButton) {
        closeButton.click();

        return;
    }

    // Fallback when the header close control is absent from the tab order.
    openModal.dispatchEvent(new KeyboardEvent('keydown', {
        key: 'Escape',
        code: 'Escape',
        keyCode: 27,
        bubbles: true,
        cancelable: true,
    }));
}

function ensureBookingActivityLabelOpen() {
    ensureModalFieldVisible(
        '[data-tour="teams.booking.activity-label"], #booking-activity-label',
        '[data-tour="teams.booking.activity-label-toggle"]',
    );
}

function ensureCompleteDebriefModalOpen() {
    ensureModalFieldVisible(
        '[data-tour="member.booking.debrief-session"]',
        '[data-tour="member.booking.complete-debrief"]',
    );
}

function ensureLeadPersonVisible() {
    expandGuestRosterGroup(document.querySelector('[data-tour="member.booking.lead-person"]'));
}

function ensureLeadPersonModalOpen() {
    if (
        document.querySelector('[data-tour="member.booking.person-qualifications"]')
        || document.querySelector('[data-tour="member.booking.person-keys"]')
        || document.querySelector('[data-tour="member.booking.person-contact"]')
        || document.querySelector('.booking-person-details')
    ) {
        return;
    }

    ensureLeadPersonVisible();
    document.querySelector('[data-tour="member.booking.lead-person"]')?.click();
}

function ensureLeadPersonQualificationsTab() {
    ensureLeadPersonModalOpen();
    document.querySelector('[data-tour="member.booking.person-qualifications-tab"]')?.click();
}

function ensureLeadPersonKeysTab() {
    ensureLeadPersonModalOpen();
    document.querySelector('[data-tour="member.booking.person-keys-tab"]')?.click();
}

function runEnsure(name) {
    if (!name || typeof ensureHandlers[name] !== 'function') {
        return;
    }

    ensureHandlers[name]();
}

function ensureDelay(name) {
    if (name === 'help-modal-open' || name === 'notification-centre-open') {
        return 400;
    }

    if (
        name === 'user-menu-open'
        || name === 'respond-menu-open'
        || name === 'pass-modal-open'
        || name === 'give-activity-modal-open'
        || name === 'give-venue-modal-open'
        || name === 'booking-activity-label-open'
        || name === 'complete-debrief-modal-open'
        || name === 'lead-person-visible'
        || name === 'lead-person-modal-open'
        || name === 'lead-person-qualifications-tab'
        || name === 'lead-person-keys-tab'
        || name === 'task-respond-menu-open'
        || name === 'booking-people-menu-open'
        || name === 'booking-invite-modal-open'
        || name === 'booking-add-modal-open'
        || name === 'booking-attendance-person-visible'
        || name === 'booking-attendance-menu-open'
        || name === 'booking-edit-attendance-modal-open'
        || name === 'invite-member-modal-open'
        || name === 'equipment-add-set-modal-open'
        || name === 'logbook-add-modal-open'
        || name === 'logbook-ignore-modal-open'
        || name === 'logbook-add-session-modal-open'
        || name === 'merchandise-item-variants-tab'
        || name === 'merchandise-item-personalisation-tab'
        || name === 'merchandise-item-stock-tab'
    ) {
        return 100;
    }

    return 0;
}

/**
 * Livewire/Filament lazy placeholders still awaiting intersection. Tours must
 * resume these without turning lazy loading off for normal browsing.
 */
const triggeredLazyWireIds = new Set();
const triggeredLazySchemaKeys = new Set();

function pendingLivewireLazyElements() {
    return Array.from(
        document.querySelectorAll('[x-intersect*="__lazyLoad"], [x-init*="__lazyLoad"]'),
    );
}

function pendingFilamentLazySchemas() {
    return Array.from(document.querySelectorAll('.fi-sc-loading[aria-busy="true"]'));
}

function hasPendingLazyContent() {
    return pendingLivewireLazyElements().length > 0
        || pendingFilamentLazySchemas().length > 0;
}

function lazyLoadPayload(el) {
    const expr = el.getAttribute('x-intersect')
        || el.getAttribute('x-init')
        || '';
    const match = expr.match(/\$wire\.__lazyLoad\(['"]([^'"]+)['"]\)/);

    return match?.[1] ?? null;
}

function triggerLivewireLazyLoad(el) {
    const encoded = lazyLoadPayload(el);
    const wireId = el.getAttribute('wire:id');

    if (!encoded || !wireId || triggeredLazyWireIds.has(wireId) || !window.Livewire) {
        return false;
    }

    const wire = window.Livewire.find(wireId);

    if (!wire) {
        return false;
    }

    const instance = wire.__instance;

    if (instance?.isLazy && instance?.hasBeenLazyLoaded) {
        return false;
    }

    triggeredLazyWireIds.add(wireId);
    wire.__lazyLoad(encoded);

    return true;
}

function triggerFilamentLazySchema(el) {
    const xData = el.getAttribute('x-data') || '';
    const keyMatch = xData.match(/schemaKey:\s*['"]([^'"]+)['"]/);
    const idMatch = xData.match(/livewireId:\s*['"]([^'"]+)['"]/);

    if (!keyMatch || !idMatch || !window.Livewire) {
        return false;
    }

    const dedupeKey = `${idMatch[1]}:${keyMatch[1]}`;

    if (triggeredLazySchemaKeys.has(dedupeKey)) {
        return false;
    }

    const wire = window.Livewire.find(idMatch[1]);

    if (!wire) {
        return false;
    }

    triggeredLazySchemaKeys.add(dedupeKey);
    wire.loadLazySchema(keyMatch[1]);

    return true;
}

function triggerPendingLazyContent() {
    let triggered = 0;

    for (const el of pendingLivewireLazyElements()) {
        if (triggerLivewireLazyLoad(el)) {
            triggered += 1;
        }
    }

    for (const el of pendingFilamentLazySchemas()) {
        if (triggerFilamentLazySchema(el)) {
            triggered += 1;
        }
    }

    return triggered;
}

/**
 * Force below-the-fold Livewire widgets / Filament schemas to mount so tour
 * targets exist before skipIfMissing runs. Leaves normal lazy behaviour intact.
 */
async function eagerLoadLazyContent(timeoutMs = 5000) {
    if (!hasPendingLazyContent()) {
        return true;
    }

    triggerPendingLazyContent();

    return waitUntil(() => {
        triggerPendingLazyContent();

        return !hasPendingLazyContent();
    }, timeoutMs);
}

/**
 * When upcoming same-page steps still lack their targets, resume lazy mounts
 * before deciding which steps to skip.
 */
async function eagerLoadLazyContentForSteps(fromAbsolute) {
    for (let index = fromAbsolute; index < activeSteps.length; index += 1) {
        const step = activeSteps[index];

        if (step?.page && step.page !== activePageClass) {
            break;
        }

        if (step?.element && !document.querySelector(step.element)) {
            await eagerLoadLazyContent();

            return;
        }
    }
}

/**
 * Match Driver's own lookup: presence in the document, not computed visibility.
 * A strict visibility check was timing out for 5s on targets that were already there.
 */
function waitForSelector(selector, timeoutMs = 3000) {
    return new Promise((resolve) => {
        if (!selector) {
            resolve(true);

            return;
        }

        if (document.querySelector(selector)) {
            resolve(true);

            return;
        }

        const startedAt = Date.now();

        const timer = window.setInterval(() => {
            if (document.querySelector(selector)) {
                window.clearInterval(timer);
                resolve(true);

                return;
            }

            // Keep waking lazy placeholders while we wait for the target.
            triggerPendingLazyContent();

            if (Date.now() - startedAt >= timeoutMs) {
                window.clearInterval(timer);
                resolve(false);
            }
        }, 50);
    });
}

function waitForSelectorGone(selector, timeoutMs = 3000) {
    return waitUntil(() => !document.querySelector(selector), timeoutMs);
}

function waitUntil(predicate, timeoutMs = 3000) {
    return new Promise((resolve) => {
        if (predicate()) {
            resolve(true);

            return;
        }

        const startedAt = Date.now();

        const timer = window.setInterval(() => {
            if (predicate()) {
                window.clearInterval(timer);
                resolve(true);

                return;
            }

            if (Date.now() - startedAt >= timeoutMs) {
                window.clearInterval(timer);
                resolve(false);
            }
        }, 50);
    });
}

function sleep(ms) {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function setNextBusy(instance, busy) {
    const nextButton = instance.getState?.()?.popover?.nextButton;

    if (!nextButton) {
        return;
    }

    if (busy) {
        if (!nextButton.dataset.idleLabel) {
            nextButton.dataset.idleLabel = nextButton.textContent ?? '';
        }

        nextButton.disabled = true;
        nextButton.setAttribute('aria-busy', 'true');
        nextButton.textContent = nextButton.dataset.idleLabel
            ? `${nextButton.dataset.idleLabel}…`
            : '…';

        return;
    }

    nextButton.disabled = false;
    nextButton.removeAttribute('aria-busy');

    if (nextButton.dataset.idleLabel) {
        nextButton.textContent = nextButton.dataset.idleLabel;
        delete nextButton.dataset.idleLabel;
    }
}

async function prepareNextStep(instance, nextStep) {
    const nextEnsure = nextStep?.data?.ensure;
    const nextElement = nextStep?.element;
    const targetMissing = Boolean(nextElement && !document.querySelector(nextElement));
    const needsWait = Boolean(nextEnsure) || targetMissing || hasPendingLazyContent();

    if (!needsWait) {
        return;
    }

    setNextBusy(instance, true);

    try {
        if (targetMissing || hasPendingLazyContent()) {
            await eagerLoadLazyContent();
        }

        runEnsure(nextEnsure);

        // Table/page targets often sit under an open modal or dropdown — wait
        // until that overlay is gone, not merely until the next selector exists.
        if (nextEnsure === 'modal-closed') {
            await waitForSelectorGone('.fi-modal.fi-modal-open');
        } else if (nextEnsure === 'respond-menu-closed') {
            await waitUntil(() => !isVisible(respondMenuPanel()));
        } else if (nextEnsure === 'lead-person-visible') {
            await waitUntil(() => isVisible(document.querySelector('[data-tour="member.booking.lead-person"]')));
        } else if (nextEnsure === 'booking-attendance-person-visible') {
            await waitForSelectorGone('.fi-modal.fi-modal-open');
            await waitUntil(() => isVisible(document.querySelector('[data-tour="teams.booking.attendance-menu"]')));
        } else {
            const delay = ensureDelay(nextEnsure);

            if (delay > 0) {
                await sleep(delay);
            }
        }

        await waitForSelector(nextElement);
    } finally {
        setNextBusy(instance, false);
    }
}

function readProgress() {
    try {
        const raw = window.sessionStorage.getItem(PROGRESS_KEY);

        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw);

        if (!parsed || typeof parsed.key !== 'string' || typeof parsed.stepIndex !== 'number') {
            window.sessionStorage.removeItem(PROGRESS_KEY);

            return null;
        }

        return parsed;
    } catch {
        return null;
    }
}

function writeProgress(progress) {
    try {
        window.sessionStorage.setItem(PROGRESS_KEY, JSON.stringify({
            ...progress,
            updatedAt: Date.now(),
        }));
    } catch {
        // Private mode / quota — ignore.
    }
}

function clearProgress() {
    try {
        window.sessionStorage.removeItem(PROGRESS_KEY);
    } catch {
        //
    }
}

function firstStepIndexForPage(steps, pageClass) {
    if (!pageClass || !Array.isArray(steps)) {
        return 0;
    }

    const index = steps.findIndex((step) => !step.page || step.page === pageClass);

    return index === -1 ? 0 : index;
}

function syncDormantToWire(component, progress) {
    if (!component) {
        return;
    }

    if (progress && !progress.handoff) {
        component.set('dormantTourKey', progress.key);
        component.set('dormantStepIndex', progress.stepIndex);

        return;
    }

    component.set('dormantTourKey', null);
    component.set('dormantStepIndex', null);
}

function absoluteIndex(localIndex) {
    return activeStepOffset + localIndex;
}

function destroyWithoutRecording() {
    if (!activeDriver) {
        return;
    }

    clearModalAdvanceObserver();
    lastHighlightedAbsIndex = null;
    softModalAwaitingAdvanceOnOpen = false;
    suppressRecord = true;
    activeDriver.destroy();
    suppressRecord = false;
    activeDriver = null;
    activeKey = null;
    activePageClass = null;
    activeSteps = [];
    activeEntryPages = [];
    activeStepOffset = 0;
}

function clearModalAdvanceObserver() {
    if (!modalAdvanceObserver) {
        return;
    }

    modalAdvanceObserver.disconnect();
    modalAdvanceObserver = null;
}

/**
 * Soft confirmation steps keep Next enabled (no advanceOn). When the member
 * confirms or cancels and the Filament modal closes, move on automatically.
 */
function watchModalClosedThenAdvance(instance) {
    clearModalAdvanceObserver();

    if (!openModalRoot()) {
        return;
    }

    modalAdvanceObserver = new MutationObserver(() => {
        if (openModalRoot()) {
            return;
        }

        clearModalAdvanceObserver();

        if (activeDriver !== instance) {
            return;
        }

        instance.moveNext();
    });

    modalAdvanceObserver.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['class'],
    });
}

function stepBackIn(instance) {
    document.body.classList.remove('tour-stepped-aside');
    instance.refresh?.();
}

/**
 * The page answers a choice with a `tour-choice` Livewire event ({ accepted }).
 * Pages that never answer accept any choice after a short wait.
 */
function pageAcceptsChoice(timeoutMs = 5000) {
    return new Promise((resolve) => {
        const timer = window.setTimeout(() => {
            window.removeEventListener('tour-choice', onChoice);
            resolve(true);
        }, timeoutMs);

        function onChoice(event) {
            window.clearTimeout(timer);
            window.removeEventListener('tour-choice', onChoice);
            resolve(event.detail?.accepted !== false);
        }

        window.addEventListener('tour-choice', onChoice);
    });
}

function clearChoiceObserver() {
    choiceObserver?.disconnect();
    choiceObserver = null;
    document.body.classList.remove('tour-stepped-aside');
}

/**
 * Choice steps: Filament's select dropdown cannot sit above the popover, so
 * step aside (hide popover and overlay) while it is open. Advance when it
 * closes on a different option; come back when it closes unchanged.
 */
function watchChoiceThenAdvance(instance, selector, advance) {
    clearChoiceObserver();

    const target = selector && document.querySelector(selector);

    if (!target) {
        return;
    }

    let choiceWhenOpened = null;

    choiceObserver = new MutationObserver((mutations) => {
        if (activeDriver !== instance) {
            clearChoiceObserver();

            return;
        }

        for (const { target: selectButton } of mutations) {
            if (
                !(selectButton instanceof Element)
                || selectButton.matches('input')
                || !selectButton.getAttribute('aria-controls')?.startsWith('fi-select-input-dropdown-')
            ) {
                continue;
            }

            const choice = selectButton.textContent.trim();

            if (selectButton.getAttribute('aria-expanded') === 'true') {
                choiceWhenOpened ??= choice;
                document.body.classList.add('tour-stepped-aside');

                continue;
            }

            if (choiceWhenOpened === null) {
                continue;
            }

            const chosen = choice !== choiceWhenOpened;
            choiceWhenOpened = null;

            if (!chosen) {
                stepBackIn(instance);

                continue;
            }

            pageAcceptsChoice().then((accepted) => {
                if (activeDriver !== instance || !choiceObserver) {
                    return;
                }

                if (!accepted) {
                    stepBackIn(instance);

                    return;
                }

                clearChoiceObserver();
                advance();
            });

            return;
        }
    });

    choiceObserver.observe(target, {
        subtree: true,
        attributes: true,
        attributeFilter: ['aria-expanded'],
    });
}

/**
 * advanceOn already clicked the trigger but the Filament dialog is still mounting.
 * Stay on the soft-modal step and re-drive once `.fi-modal-open` appears — do not
 * skipIfMissing through to the next trigger (Logbook Add → Ignore, issue #164).
 */
function watchModalOpenThenRedrive(instance, localIndex) {
    clearModalAdvanceObserver();

    if (openModalRoot()) {
        instance.drive(localIndex);

        return;
    }

    modalAdvanceObserver = new MutationObserver(() => {
        if (! openModalRoot()) {
            return;
        }

        clearModalAdvanceObserver();

        if (activeDriver !== instance) {
            return;
        }

        instance.drive(localIndex);
    });

    modalAdvanceObserver.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['class'],
    });
}

/**
 * True when this soft-modal step was reached by Driver advancing from the prior
 * step's advanceOn('click'), so the dialog open is already in flight.
 */
function softModalArrivedFromAdvanceOn(absIndex) {
    const prev = absIndex > 0 ? activeSteps[absIndex - 1] : null;

    return Boolean(
        prev?.advanceOn === 'click'
        && lastHighlightedAbsIndex === absIndex - 1
    );
}

/**
 * Next step after leaving the current page — skip sibling entry pages
 * (e.g. Teams list when departing Member list for a booking view).
 */
function nextHandoffAbsoluteIndex(fromAbsolute) {
    for (let index = fromAbsolute + 1; index < activeSteps.length; index += 1) {
        const step = activeSteps[index];
        const page = step?.page ?? null;

        if (!page || page === activePageClass) {
            continue;
        }

        if (activeEntryPages.includes(page)) {
            continue;
        }

        return index;
    }

    return fromAbsolute + 1;
}

function persistLeavingTour() {
    if (!activeKey || !activeDriver) {
        return;
    }

    const index = absoluteIndex(activeDriver.getActiveIndex() ?? 0);
    const handoffIndex = nextHandoffAbsoluteIndex(index);
    const nextStep = activeSteps[handoffIndex];
    const nextPage = nextStep?.page ?? null;

    if (nextPage && nextPage !== activePageClass) {
        writeProgress({
            key: activeKey,
            stepIndex: handoffIndex,
            handoff: true,
            expectedPage: nextPage,
            // A reload also fires pagehide — landing back here resumes this step, not the handoff.
            departurePage: activePageClass,
            departureIndex: index,
        });
    } else {
        writeProgress({
            key: activeKey,
            stepIndex: index,
            handoff: false,
            expectedPage: null,
        });
    }

    destroyWithoutRecording();
}

/**
 * Soft-stop steps whose target is (or contains) a navigable link must not let
 * Driver advanceOn moveNext before unload — that flashes the next popover.
 * Capture the click, persist a handoff to the next step, destroy quietly, and
 * leave the browser to follow the href.
 */
function bindAdvanceOnNavigationHandoff(localIndex) {
    const absIndex = absoluteIndex(localIndex);
    const step = activeSteps[absIndex];

    if (step?.advanceOn !== 'click' || !step.element) {
        return;
    }

    const target = document.querySelector(step.element);

    if (!target) {
        return;
    }

    const onClick = (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const link = event.target.closest('a[href]');

        if (!link || !target.contains(link)) {
            return;
        }

        // Prevent Driver's advanceOn listener from moveNext() before navigation.
        event.stopImmediatePropagation();

        if (!activeKey) {
            return;
        }

        const nextAbs = nextRunnableAbsoluteIndex(absIndex + 1);

        if (nextAbs >= activeSteps.length) {
            destroyWithoutRecording();

            return;
        }

        const nextPage = activeSteps[nextAbs]?.page ?? null;

        writeProgress({
            key: activeKey,
            stepIndex: nextAbs,
            handoff: true,
            expectedPage: nextPage && nextPage !== activePageClass ? nextPage : activePageClass,
        });
        destroyWithoutRecording();
    };

    target.addEventListener('click', onClick, { capture: true, once: true });
}

/**
 * Triggers that open a soft-modal step must not use Driver advanceOn: moveNext
 * runs before Filament mounts the dialog, and the missing `.fi-modal-open`
 * selector gets skipped (Add → Ignore). Wait for the open window, then drive.
 */
function bindAdvanceOnSoftModalHandoff(localIndex, instance) {
    const absIndex = absoluteIndex(localIndex);
    const step = activeSteps[absIndex];
    const next = activeSteps[absIndex + 1];

    if (step?.advanceOn !== 'click' || !step.element || ! stepIsSoftModal(next)) {
        return;
    }

    const target = document.querySelector(step.element);

    if (!target) {
        return;
    }

    const onClick = () => {
        const driverInstance = instance ?? activeDriver;
        const nextLocal = localIndex + 1;

        void (async () => {
            await waitForSelector('.fi-modal.fi-modal-open .fi-modal-window', 15000);

            if (activeDriver !== driverInstance) {
                return;
            }

            driverInstance.drive(nextLocal);
        })();
    };

    target.addEventListener('click', onClick, { capture: true, once: true });
}

/**
 * Whether skipIfMissing can drop this step before Driver highlights it.
 *
 * Soft modals always carry skipIfMissing + an ensure. The ensure is for
 * Previous / redrive after the trigger already opened the dialog (advanceOn).
 * When Next lands here with the dialog closed — typically because the trigger
 * step was itself skipIfMissing — pre-skip immediately. Do not wait on
 * ensureStepTarget’s ~3s modal timeout or the tour “auto-plays” through a
 * cascade of soft-modal steps.
 *
 * Dismiss-only ensures (modal-closed, respond-menu-closed) cannot create this
 * step’s target either — pre-skip when the element is absent.
 *
 * Most other ensures wait for onHighlightStarted (they create their target),
 * but shop-remove-all-confirm depends on an already-disabled trigger — pre-skip
 * so the confirm popover never flashes.
 */
function shouldPreSkipStep(step) {
    // Already on the filtered Orders list (e.g. handoff from Manager New orders).
    if (step?.ensure === 'orders-review-filters-needed' && merchandiseOrdersReviewFiltersApplied()) {
        return true;
    }

    if (!step?.skipIfMissing || !step.element) {
        return false;
    }

    if (stepIsSoftModal(step)) {
        return stepTargetAbsent(step);
    }

    if (
        step.ensure === 'modal-closed'
        || step.ensure === 'respond-menu-closed'
    ) {
        return stepTargetAbsent(step);
    }

    if (!step.ensure) {
        return stepTargetAbsent(step);
    }

    if (step.ensure === 'shop-remove-all-modal-open') {
        return stepTargetAbsent({
            element: '[data-tour="teams.shop.remove-all"]',
        });
    }

    // Soft Send / Hand over: do not burn the modal wait when the trigger is absent
    // or still disabled (no draft lines / nothing ready to pick).
    if (step.ensure === 'merchandise-send-backorder-modal-open') {
        return stepTargetAbsent({
            element: '[data-tour="teams.merchandise.backorders.send"]',
        });
    }

    if (step.ensure === 'merchandise-hand-over-modal-open') {
        return stepTargetAbsent({
            element: '[data-tour="teams.merchandise.picking.hand-over"]',
        });
    }

    if (step.ensure === 'orders-review-filters-needed') {
        return stepTargetAbsent(step);
    }

    // Other ensures may reveal the target — leave those for onHighlightStarted.
    return false;
}

/**
 * Setup steps whose outcome later steps on the same page depend on, with a
 * check for whether that setup still holds (e.g. the Orders list filters).
 */
const pageGates = {
    'orders-review-filters-needed': () => merchandiseOrdersReviewFiltersApplied(),
};

/**
 * Starting or resuming past a gate on this page whose setup no longer holds
 * (filters cleared or changed) rewinds to that gate step.
 */
function rewindToUnmetGate(fromAbsolute, pageClass) {
    for (let index = 0; index < fromAbsolute; index += 1) {
        const step = activeSteps[index];
        const gateHolds = pageGates[step?.ensure];

        if (!gateHolds || (step.page && step.page !== pageClass)) {
            continue;
        }

        if (!gateHolds()) {
            return index;
        }
    }

    return fromAbsolute;
}

function nextRunnableAbsoluteIndex(fromAbsolute) {
    let index = fromAbsolute;

    while (index < activeSteps.length) {
        const step = activeSteps[index];

        // Another page's targets cannot be checked from here; that page decides on arrival.
        if (step?.page && step.page !== activePageClass) {
            break;
        }

        if (shouldPreSkipStep(step)) {
            index += 1;

            continue;
        }

        break;
    }

    return index;
}

/**
 * Progress over the steps that will actually run from this page onward, so
 * branches (e.g. Send enabled vs disabled) and missing optional steps do not
 * pad the total. Other pages' steps cannot be checked yet and count as runnable;
 * sibling entry pages are skipped by Next, so they do not count.
 */
function runnableProgress(localIndex) {
    const activeAbsolute = absoluteIndex(localIndex);
    let current = 0;
    let total = 0;

    for (let index = activeStepOffset; index < activeSteps.length; index += 1) {
        const step = activeSteps[index];
        const onThisPage = !step?.page || step.page === activePageClass;

        if (!onThisPage && activeEntryPages.includes(step.page)) {
            continue;
        }

        if (index !== activeAbsolute && onThisPage && shouldPreSkipStep(step)) {
            continue;
        }

        total += 1;

        if (index <= activeAbsolute) {
            current += 1;
        }
    }

    return { current, total };
}

/**
 * Walk backward from fromAbsolute (inclusive) to the previous step that can run
 * on the current page. Returns -1 when none remain before leaving the page.
 */
function previousRunnableAbsoluteIndex(fromAbsolute) {
    let index = fromAbsolute;

    while (index >= activeStepOffset) {
        const step = activeSteps[index];

        if (step?.page && step.page !== activePageClass) {
            return -1;
        }

        if (shouldPreSkipStep(step)) {
            index -= 1;

            continue;
        }

        return index;
    }

    return -1;
}

/**
 * Run a step's ensure and wait for its element when skipIfMissing would otherwise
 * fire before advanceOn-opened UI (person modal, etc.) has appeared.
 */
async function ensureStepTarget(step) {
    if (step?.element && !document.querySelector(step.element)) {
        await eagerLoadLazyContent();
    }

    if (!step?.ensure) {
        return Boolean(!step?.element || document.querySelector(step.element));
    }

    // Soft modals: after advanceOn the trigger click is already in flight — wait
    // for that open (do not .click() again). Previous / resume still open via ensure.
    if (stepIsSoftModal(step)) {
        const windowSelector = '.fi-modal.fi-modal-open .fi-modal-window';
        const expectOpen = softModalAwaitingAdvanceOnOpen;
        softModalAwaitingAdvanceOnOpen = false;

        if (expectOpen) {
            // Livewire mountAction (Logbook Add) can exceed the usual 3s ensure budget.
            await waitForSelector(windowSelector, 15000);
        } else if (! await waitForSelector(windowSelector, 50)) {
            runEnsure(step.ensure);
            await waitForSelector(windowSelector, 3000);
        }
    } else {
        runEnsure(step.ensure);

        if (step.ensure === 'modal-closed') {
            await waitForSelectorGone('.fi-modal.fi-modal-open');
        } else if (step.ensure === 'respond-menu-closed') {
            await waitUntil(() => !isVisible(respondMenuPanel()));
        } else if (step.ensure === 'lead-person-visible') {
            await waitUntil(() => isVisible(document.querySelector('[data-tour="member.booking.lead-person"]')));
        } else if (step.ensure === 'booking-attendance-person-visible') {
            await waitForSelectorGone('.fi-modal.fi-modal-open');
            await waitUntil(() => isVisible(document.querySelector('[data-tour="teams.booking.attendance-menu"]')));
        } else if (stepIsNavbarShortcut(step)) {
            const shortcutSelector = step.element || null;

            await Promise.all([
                waitUntil(
                    () => Boolean(shortcutSelector && isVisible(document.querySelector(shortcutSelector))),
                    5000,
                ),
                dismissFilamentNotificationsSoon(),
            ]);
        } else {
            const delay = ensureDelay(step.ensure);

            if (delay > 0) {
                await sleep(delay);
            }
        }
    }

    if (!step.element) {
        return true;
    }

    return waitForSelector(step.element);
}

function bindLeaveListeners() {
    if (leaveBound) {
        return;
    }

    leaveBound = true;

    document.addEventListener('livewire:navigating', () => {
        persistLeavingTour();
    });

    window.addEventListener('pagehide', () => {
        persistLeavingTour();
    });
}

window.clearAppTourProgress = function clearAppTourProgress() {
    clearProgress();
};

window.getAppTourProgress = function getAppTourProgress() {
    return readProgress();
};

/**
 * Leave the current page for a tour entry page, then silent-resume on arrival.
 */
window.beginAppTourHandoff = function beginAppTourHandoff(payload) {
    if (!payload?.key || !payload?.url || !payload?.expectedPage) {
        return;
    }

    writeProgress({
        key: payload.key,
        stepIndex: typeof payload.stepIndex === 'number' ? payload.stepIndex : 0,
        handoff: true,
        expectedPage: payload.expectedPage,
        expectedPages: Array.isArray(payload.expectedPages) ? payload.expectedPages : [payload.expectedPage],
    });

    window.location.assign(payload.url);
};

/**
 * Decide whether to resume a handoff, keep dormant progress, or auto-start.
 */
window.bootstrapAppTour = function bootstrapAppTour(context, component) {
    bindLeaveListeners();

    const pageClass = context?.pageClass ?? null;
    const progress = readProgress();

    if (progress?.handoff) {
        const expectedPages = Array.isArray(progress.expectedPages) && progress.expectedPages.length > 0
            ? progress.expectedPages
            : (progress.expectedPage ? [progress.expectedPage] : []);

        if (pageClass && expectedPages.length > 0 && !expectedPages.includes(pageClass)) {
            // Still on the departure page (or unrelated): keep progress dormant so
            // Help can Resume once they reach the expected page — do not auto-start over it.
            const reloadedDeparture = pageClass === progress.departurePage
                && typeof progress.departureIndex === 'number';
            const dormant = {
                ...progress,
                handoff: false,
                stepIndex: reloadedDeparture ? progress.departureIndex : progress.stepIndex,
            };
            writeProgress(dormant);
            syncDormantToWire(component, dormant);

            return;
        }

        // Pass pageClass from the mount bootstrap — resumeTour runs as a Livewire
        // update whose route is not the Filament page.
        component?.call('resumeTour', progress.key, progress.stepIndex, pageClass);

        return;
    }

    if (progress) {
        syncDormantToWire(component, progress);

        return;
    }

    syncDormantToWire(component, null);

    if (context?.autoStart) {
        window.runAppTour(context.autoStart, component);
    }
};

window.runAppTour = function runAppTour(config, component, startIndex = null) {
    const key = config?.key;
    const steps = config?.steps;
    const overlayClickBehavior = config?.overlayClickBehavior || 'none';
    const pageClass = config?.pageClass ?? null;

    if (!key || !Array.isArray(steps) || steps.length === 0) {
        return;
    }

    bindLeaveListeners();

    if (activeDriver) {
        destroyWithoutRecording();
    }

    clearProgress();
    syncDormantToWire(component, null);

    activeKey = key;
    activePageClass = pageClass;
    activeSteps = steps;
    activeEntryPages = Array.isArray(config?.entryPages) ? config.entryPages : [];

    // Defer skipIfMissing until after lazy widgets/schemas have been asked to load.
    // Slice from this page’s first step so rewindToUnmetGate can still return to a
    // gate earlier than a mid-page resume index.
    const pageStart = firstStepIndexForPage(steps, pageClass);
    const requestedStart = typeof startIndex === 'number'
        ? startIndex
        : pageStart;

    if (requestedStart >= steps.length || pageStart >= steps.length) {
        return;
    }

    // Slice so progress reads 1/N for this page’s remaining steps, not 3/12.
    activeStepOffset = pageStart;
    const visibleSteps = steps.slice(pageStart);

    const driverSteps = visibleSteps.map((step, localIndex) => {
        const nextStep = visibleSteps[localIndex + 1];
        const opensSoftModal = stepIsSoftModal(nextStep);
        // Driver advanceOn moveNext before Filament mounts skips the soft-modal
        // step (missing `.fi-modal-open`). Hand off via bindAdvanceOnSoftModalHandoff.
        const driverAdvanceOn = step.advanceOn && ! opensSoftModal
            ? step.advanceOn
            : undefined;

        const driveStep = {
            element: step.element || undefined,
            allowPageInteraction: Boolean(step.allowPageInteraction),
            advanceOn: driverAdvanceOn,
            waitForElement: step.softModal ? 15000 : 0,
            skipMissingElement: false,
            data: {
                ensure: step.ensure || null,
                page: step.page || null,
                skipIfMissing: Boolean(step.skipIfMissing),
                softModal: Boolean(step.softModal),
                navbarShortcut: Boolean(step.navbarShortcut),
                advanceOnChoice: Boolean(step.advanceOnChoice),
                onlyWhenDisabled: Boolean(step.onlyWhenDisabled),
                opensSoftModal,
            },
            popover: {
                title: step.title,
                description: step.description,
                side: step.side || 'bottom',
                // Required UI action (e.g. open a booking) — Next cannot choose for them.
                // Driver already disables Previous on the first sliced step.
                disableButtons: step.advanceOn ? ['next'] : undefined,
                onPrevClick: (_element, _stepConfig, { driver: instance }) => {
                    // Backing out of a soft modal returns to its trigger — close the
                    // dialog without letting its close-to-advance watcher fire.
                    if (step.softModal) {
                        clearModalAdvanceObserver();
                        ensureModalClosed();
                    }

                    const localIndex = instance.getActiveIndex() ?? 0;
                    const absIndex = absoluteIndex(localIndex);

                    // Same-page only — no history.back() to a prior entry page.
                    const prevAbs = previousRunnableAbsoluteIndex(absIndex - 1);

                    if (prevAbs < activeStepOffset) {
                        return;
                    }

                    const prevLocal = prevAbs - activeStepOffset;

                    if (prevLocal === localIndex - 1) {
                        instance.movePrevious();
                    } else {
                        instance.drive(prevLocal);
                    }
                },
                onNextClick: (_element, _stepConfig, { driver: instance }) => advanceTour(instance),
            },
        };

        return driveStep;
    });

    async function advanceTour(instance) {
        if (instance.isLastStep()) {
            instance.moveNext();

            return;
        }

        const localIndex = instance.getActiveIndex() ?? 0;
        const absIndex = absoluteIndex(localIndex);

        setNextBusy(instance, true);

        try {
            // Load below-the-fold widgets before skipIfMissing drops them.
            await eagerLoadLazyContentForSteps(absIndex + 1);

            if (activeDriver !== instance) {
                return;
            }

            let nextAbs = nextRunnableAbsoluteIndex(absIndex + 1);

            if (nextAbs >= activeSteps.length) {
                instance.moveNext();

                return;
            }

            // Skip sibling entry pages when looking for a cross-page Next.
            if (
                activeSteps[nextAbs]?.page
                && activeSteps[nextAbs].page !== activePageClass
                && activeEntryPages.includes(activeSteps[nextAbs].page)
            ) {
                nextAbs = nextHandoffAbsoluteIndex(absIndex);
            }

            const nextStepConfig = activeSteps[nextAbs];

            // Planned handoff: next runnable step lives on another page.
            if (nextStepConfig?.page && nextStepConfig.page !== activePageClass) {
                writeProgress({
                    key: activeKey,
                    stepIndex: nextAbs,
                    handoff: true,
                    expectedPage: nextStepConfig.page,
                });

                // Table steps ("open one to continue"): Next opens the first record.
                const currentElement = activeSteps[absIndex]?.element;
                const recordLink = currentElement
                    ? document.querySelector(currentElement)?.querySelector('.fi-ta-row a[href]')
                    : null;

                destroyWithoutRecording();
                recordLink?.click();

                return;
            }

            const nextLocal = nextAbs - activeStepOffset;
            const nextDriverStep = instance.getConfig().steps?.[nextLocal];

            await prepareNextStep(instance, nextDriverStep);

            if (activeDriver !== instance) {
                return;
            }

            // Skip optional missing steps inside this page by jumping.
            if (nextLocal !== localIndex + 1) {
                instance.drive(nextLocal);

                return;
            }

            if ((instance.getActiveIndex() ?? 0) === localIndex) {
                instance.moveNext();
            }
        } finally {
            if (activeDriver === instance) {
                setNextBusy(instance, false);
            }
        }
    }

    activeDriver = driver({
        showProgress: true,
        animate: true,
        duration: 200,
        allowClose: true,
        overlayOpacity: 0.5,
        stagePadding: 8,
        // Never use Driver's wait UI — it greys the popover and skips the backdrop.
        waitForElement: 0,
        waitForRemovedElement: 0,
        onElementMissing: () => {
            // Livewire morphs can detach the highlighted node briefly; rebind on the
            // next mutation via Driver's selector lookup instead of greying the tour.
        },
        overlayClickBehavior,
        steps: driverSteps,
        onPopoverRender: (popover, { driver: instance } = {}) => {
            const progress = popover?.progress
                ?? popover?.wrapper?.querySelector('.driver-popover-progress-text');

            if (!progress || !instance) {
                return;
            }

            const { current, total } = runnableProgress(instance.getActiveIndex() ?? 0);
            progress.textContent = `${current} of ${total}`;
        },
        onHighlightStarted: async (_element, step, { driver: instance } = {}) => {
            const localIndex = instance?.getActiveIndex?.() ?? 0;
            const absIndex = absoluteIndex(localIndex);

            const stepMeta = {
                element: step?.element ?? null,
                ensure: step?.data?.ensure ?? null,
                skipIfMissing: Boolean(step?.data?.skipIfMissing),
                softModal: Boolean(step?.data?.softModal),
                navbarShortcut: Boolean(step?.data?.navbarShortcut),
                onlyWhenDisabled: Boolean(step?.data?.onlyWhenDisabled),
            };

            const fromAdvanceOn = stepIsSoftModal(stepMeta)
                && softModalArrivedFromAdvanceOn(absIndex);

            lastHighlightedAbsIndex = absIndex;
            softModalAwaitingAdvanceOnOpen = fromAdvanceOn;

            writeProgress({
                key: activeKey,
                stepIndex: absIndex,
                handoff: false,
                expectedPage: null,
            });

            // advanceOn (e.g. open person) does not go through prepareNextStep —
            // try lazy mounts / ensure before treating an optional target as missing.
            if (
                stepMeta.skipIfMissing
                && stepMeta.element
                && stepTargetAbsent(stepMeta)
            ) {
                await eagerLoadLazyContentForSteps(absIndex);

                if (activeDriver !== instance) {
                    return;
                }

                const revealed = await ensureStepTarget(stepMeta);

                if (activeDriver !== instance) {
                    return;
                }

                if (!revealed || stepTargetAbsent(stepMeta)) {
                    // User just clicked the trigger — keep this step and re-drive
                    // when the dialog mounts. Skipping lands on the next trigger
                    // while the modal opens underneath (issue #164).
                    if (fromAdvanceOn) {
                        watchModalOpenThenRedrive(instance, localIndex);

                        return;
                    }

                    const nextAbs = nextRunnableAbsoluteIndex(absIndex + 1);

                    if (nextAbs >= activeSteps.length) {
                        instance?.moveNext();

                        return;
                    }

                    if (activeSteps[nextAbs]?.page && activeSteps[nextAbs].page !== activePageClass) {
                        writeProgress({
                            key: activeKey,
                            stepIndex: nextAbs,
                            handoff: true,
                            expectedPage: activeSteps[nextAbs].page,
                        });
                        destroyWithoutRecording();

                        return;
                    }

                    instance?.drive(nextAbs - activeStepOffset);

                    return;
                }

                if (
                    stepIsSoftModal(stepMeta)
                    && redriveIfHighlightingDummy(instance, localIndex)
                ) {
                    return;
                }

                if (typeof instance?.refresh === 'function') {
                    instance.refresh();
                }

                if (stepIsSoftModal(stepMeta)) {
                    watchModalClosedThenAdvance(instance);
                }

                return;
            }

            if (stepMeta.ensure) {
                await ensureStepTarget(stepMeta);

                if (activeDriver !== instance) {
                    return;
                }
            }

            if (stepIsSoftModal(stepMeta)) {
                if (redriveIfHighlightingDummy(instance, localIndex)) {
                    return;
                }

                watchModalClosedThenAdvance(instance);
            } else {
                clearModalAdvanceObserver();
            }

            if (step?.data?.advanceOnChoice) {
                watchChoiceThenAdvance(instance, stepMeta.element, () => advanceTour(instance));
            } else {
                clearChoiceObserver();
            }

            // Expand/reveal can change target size after Driver measured — rebind.
            if (
                (stepMeta.ensure === 'lead-person-visible'
                    || stepMeta.ensure === 'booking-attendance-person-visible'
                    || stepIsNavbarShortcut(stepMeta)
                    || stepIsSoftModal(stepMeta))
                && typeof instance?.refresh === 'function'
            ) {
                window.requestAnimationFrame(() => {
                    if (activeDriver === instance) {
                        instance.refresh();
                    }
                });
            }

            bindAdvanceOnNavigationHandoff(localIndex);
            bindAdvanceOnSoftModalHandoff(localIndex, instance);
        },
        onDestroyed: (_element, _step, { reason } = {}) => {
            clearModalAdvanceObserver();
            clearChoiceObserver();
            lastHighlightedAbsIndex = null;
            softModalAwaitingAdvanceOnOpen = false;
            triggeredLazyWireIds.clear();
            triggeredLazySchemaKeys.clear();
            const keyToRecord = activeKey;
            activeKey = null;
            activeDriver = null;
            activePageClass = null;
            activeSteps = [];
            activeEntryPages = [];
            activeStepOffset = 0;

            if (suppressRecord || !keyToRecord || !component) {
                return;
            }

            if (reason === 'api' || reason === 'replaced') {
                return;
            }

            clearProgress();
            syncDormantToWire(component, null);
            component.call(reason === 'done' ? 'tourFinished' : 'tourSkipped', keyToRecord);
        },
    });

    window.setTimeout(async () => {
        if (!activeDriver) {
            return;
        }

        await eagerLoadLazyContentForSteps(requestedStart);

        if (!activeDriver) {
            return;
        }

        let startAbs = nextRunnableAbsoluteIndex(requestedStart);
        startAbs = rewindToUnmetGate(startAbs, pageClass);

        if (startAbs < pageStart) {
            startAbs = pageStart;
        }

        if (startAbs >= steps.length) {
            destroyWithoutRecording();

            return;
        }

        const startLocal = startAbs - activeStepOffset;
        const startStep = driverSteps[startLocal];
        const startEnsure = startStep?.data?.ensure;

        runEnsure(startEnsure);

        const delay = ensureDelay(startEnsure);

        if (delay > 0) {
            await sleep(delay);
        }

        if (!activeDriver) {
            return;
        }

        if (startStep?.element) {
            await waitForSelector(startStep.element);
        }

        if (activeDriver) {
            activeDriver.drive(startLocal);
        }
    }, 0);
};
