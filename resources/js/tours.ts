import { driver, type DriveStep, type Driver, type Side } from 'driver.js';
import 'driver.js/dist/driver.css';
import {
    clearProgress as clearProgressLogic,
    ensureDelay as ensureDelayLogic,
    nextHandoffAbsoluteIndex as nextHandoffAbsoluteIndexLogic,
    nextRunnableAbsoluteIndex as nextRunnableAbsoluteIndexLogic,
    previousRunnableAbsoluteIndex as previousRunnableAbsoluteIndexLogic,
    readProgress as readProgressLogic,
    runnableProgress as runnableProgressLogic,
    stepIsSoftModal,
    writeProgress as writeProgressLogic,
    type TourProgress,
    type TourStep,
} from './tours/logic.js';

interface TourWire {
    set: (key: string, value: unknown) => void;
    call: (method: string, ...args: unknown[]) => unknown;
}

function clickElement(node: Element | null | undefined) {
    if (node instanceof HTMLElement) {
        node.click();
    }
}

function selectorOf(element: DriveStep['element'] | string | null | undefined): string | undefined {
    return typeof element === 'string' ? element : undefined;
}

function stringData(value: unknown): string | null {
    return typeof value === 'string' ? value : null;
}

function popoverSide(side: string | undefined): Side {
    return side === 'top' || side === 'right' || side === 'bottom' || side === 'left' ? side : 'bottom';
}

let activeDriver: Driver | null = null;
let activeKey: string | null = null;
let activePageClass: string | null = null;
let activeSteps: TourStep[] = [];
let activeEntryPages: string[] = [];
let activeStepOffset = 0;
let suppressRecord = false;
let leaveBound = false;

let modalAdvanceObserver: MutationObserver|null = null;
/**
 * Absolute step index last passed to onHighlightStarted. Used to detect an
 * advanceOn → soft-modal handoff (as opposed to Previous / resume / Start).
 */
let lastHighlightedAbsIndex: number | null = null;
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
};

function isVisible(element: Element | null | undefined) {
    if (!element?.isConnected) {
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

function isEffectivelyDisabled(element: Element | null | undefined) {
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
 * skipIfMissing treats a missing or disabled target as unusable (an action
 * Filament renders disabled is still in the DOM).
 */
function stepTargetAbsent(step: TourStep) {
    if (!step.element) {
        return false;
    }

    const element = document.querySelector(step.element);

    if (!element) {
        return true;
    }

    return isEffectivelyDisabled(element);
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
        bubbles: true,
        cancelable: true,
    }));
}

function openDropdownByRoot(root: Element | null) {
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
    clickElement(document.querySelector('[data-tour="teams.booking.invite"]'));
}

function ensureBookingAddModalOpen() {
    if (document.querySelector('[data-tour="teams.booking.add-form"]')) {
        return;
    }

    ensureBookingPeopleMenuOpen();
    clickElement(document.querySelector('[data-tour="teams.booking.add"]'));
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
    clickElement(document.querySelector('[data-tour="teams.booking.edit-attendance"]'));
}

function expandGuestRosterGroup(target: Element | null) {
    if (!target || isVisible(target)) {
        return;
    }

    const group = target.closest('.guest-roster-group');

    if (!group) {
        return;
    }

    // Expand via Alpine state — do not .click() an advanceOn target in the same turn.
    if (window.Alpine && typeof window.Alpine.$data === 'function') {
        const data = window.Alpine.$data(group);

        if (data) {
            data.expanded = true;

            return;
        }
    }

    const heading = group.querySelector('.invite-group-heading');

    if (heading && heading.getAttribute('aria-expanded') !== 'true') {
        clickElement(heading);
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

function ensureLogbookModalOpen(triggerSelector: string) {
    if (openModalRoot()) {
        return;
    }

    // Previous / resume only — advanceOn handoffs wait for the in-flight open
    // instead of calling ensure (a second click can delay Filament's mountAction).
    clickElement(document.querySelector(triggerSelector));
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

function isDriverDummyElement(element: Element | undefined) {
    return element?.id === 'driver-dummy-element';
}

/**
 * When ensure opens a modal after Driver already latched onto the dummy
 * placeholder, refresh() will not re-query the selector — re-drive the step.
 */
function redriveIfHighlightingDummy(instance: Driver | null | undefined, localIndex: number) {
    if (!instance || !isDriverDummyElement(instance.getActiveElement())) {
        return false;
    }

    instance.drive(localIndex);

    return true;
}

function ensureModalFieldVisible(fieldSelector: string, triggerSelector: string) {
    if (document.querySelector(fieldSelector)) {
        return;
    }

    const trigger = document.querySelector(triggerSelector);

    // Safe: this ensure runs on the modal step; the trigger is not this step's advanceOn.
    clickElement(trigger);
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
        clickElement(closeButton);

        return;
    }

    // Fallback when the header close control is absent from the tab order.
    openModal.dispatchEvent(new KeyboardEvent('keydown', {
        key: 'Escape',
        code: 'Escape',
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
    clickElement(document.querySelector('[data-tour="member.booking.lead-person"]'));
}

function ensureLeadPersonQualificationsTab() {
    ensureLeadPersonModalOpen();
    clickElement(document.querySelector('[data-tour="member.booking.person-qualifications-tab"]'));
}

function ensureLeadPersonKeysTab() {
    ensureLeadPersonModalOpen();
    clickElement(document.querySelector('[data-tour="member.booking.person-keys-tab"]'));
}

function isEnsureName(name: string): name is keyof typeof ensureHandlers {
    return Object.hasOwn(ensureHandlers, name);
}

function runEnsure(name: string | null | undefined) {
    if (!name || !isEnsureName(name)) {
        return;
    }

    ensureHandlers[name]();
}

function ensureDelay(name: string | null | undefined) {
    return ensureDelayLogic(name);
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

function lazyLoadPayload(el: Element) {
    const expr = el.getAttribute('x-intersect')
        ?? el.getAttribute('x-init')
        ?? '';
    const match = /\$wire\.__lazyLoad\(['"]([^'"]+)['"]\)/.exec(expr);

    return match?.[1] ?? null;
}

function triggerLivewireLazyLoad(el: Element) {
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

    if (instance?.isLazy && instance.hasBeenLazyLoaded) {
        return false;
    }

    triggeredLazyWireIds.add(wireId);
    wire.__lazyLoad(encoded);

    return true;
}

function triggerFilamentLazySchema(el: Element) {
    const xData = el.getAttribute('x-data') ?? '';
    const keyMatch = /schemaKey:\s*['"]([^'"]+)['"]/.exec(xData);
    const idMatch = /livewireId:\s*['"]([^'"]+)['"]/.exec(xData);

    if (!keyMatch || !idMatch || !window.Livewire) {
        return false;
    }

    const wireIdFromMatch = idMatch[1];
    const schemaKeyFromMatch = keyMatch[1];

    if (wireIdFromMatch === undefined || schemaKeyFromMatch === undefined) {
        return false;
    }

    const dedupeKey = `${wireIdFromMatch}:${schemaKeyFromMatch}`;

    if (triggeredLazySchemaKeys.has(dedupeKey)) {
        return false;
    }

    const wireId = wireIdFromMatch;
    const schemaKey = schemaKeyFromMatch;

    const wire = window.Livewire.find(wireId);

    if (!wire) {
        return false;
    }

    triggeredLazySchemaKeys.add(dedupeKey);
    wire.loadLazySchema(schemaKey);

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
async function eagerLoadLazyContentForSteps(fromAbsolute: number) {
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
function waitForSelector(selector: string | null | undefined, timeoutMs = 3000) {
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

function waitForSelectorGone(selector: string, timeoutMs = 3000) {
    return waitUntil(() => !document.querySelector(selector), timeoutMs);
}

function waitUntil(predicate: () => boolean, timeoutMs = 3000) {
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

function sleep(ms: number) {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function driverNextButton(instance: Driver): HTMLButtonElement | null {
    const state: unknown = instance.getState();

    if (!isRecord(state) || !isRecord(state.popover)) {
        return null;
    }

    const nextButton = state.popover.nextButton;

    return nextButton instanceof HTMLButtonElement ? nextButton : null;
}

function setNextBusy(instance: Driver, busy: boolean) {
    const nextButton = driverNextButton(instance);

    if (!nextButton) {
        return;
    }

    if (busy) {
        nextButton.dataset.idleLabel ??= nextButton.textContent;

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

async function prepareNextStep(instance: Driver, nextStep: DriveStep | undefined) {
    const nextEnsure = stringData(nextStep?.data?.ensure);
    const nextElement = selectorOf(nextStep?.element);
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
    return readProgressLogic();
}

function writeProgress(progress: TourProgress) {
    writeProgressLogic(progress);
}

function clearProgress() {
    clearProgressLogic();
}

function firstStepIndexForPage(steps: TourStep[], pageClass: string | null) {
    if (!pageClass || !Array.isArray(steps)) {
        return 0;
    }

    const index = steps.findIndex((step) => !step.page || step.page === pageClass);

    return index === -1 ? 0 : index;
}

function syncDormantToWire(component: TourWire | null | undefined, progress: TourProgress | null) {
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

function absoluteIndex(localIndex: number) {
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
function watchModalClosedThenAdvance(instance: Driver) {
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

/**
 * advanceOn already clicked the trigger but the Filament dialog is still mounting.
 * Stay on the soft-modal step and re-drive once `.fi-modal-open` appears — do not
 * skipIfMissing through to the next trigger (Logbook Add → Ignore, issue #164).
 */
function watchModalOpenThenRedrive(instance: Driver, localIndex: number) {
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
function softModalArrivedFromAdvanceOn(absIndex: number) {
    const prev = absIndex > 0 ? activeSteps[absIndex - 1] : null;

    return prev?.advanceOn === 'click'
        && lastHighlightedAbsIndex === absIndex - 1;
}

/**
 * Next step after leaving the current page — skip sibling entry pages
 * (e.g. Teams list when departing Member list for a booking view).
 */
function nextHandoffAbsoluteIndex(fromAbsolute: number) {
    return nextHandoffAbsoluteIndexLogic(fromAbsolute, {
        steps: activeSteps,
        pageClass: activePageClass,
        entryPages: activeEntryPages,
    });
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
function bindAdvanceOnNavigationHandoff(localIndex: number) {
    const absIndex = absoluteIndex(localIndex);
    const step = activeSteps[absIndex];

    if (step?.advanceOn !== 'click' || !step.element) {
        return;
    }

    const target = document.querySelector(step.element);

    if (!target) {
        return;
    }

    const onClick = (event: Event) => {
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
function bindAdvanceOnSoftModalHandoff(localIndex: number, instance: Driver) {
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
        const driverInstance = instance;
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
 * Other ensures may reveal the target — leave those for onHighlightStarted.
 */
function nextRunnableAbsoluteIndex(fromAbsolute: number) {
    return nextRunnableAbsoluteIndexLogic(fromAbsolute, {
        steps: activeSteps,
        pageClass: activePageClass,
        isTargetAbsent: stepTargetAbsent,
    });
}

/**
 * Progress over the steps that will actually run from this page onward, so
 * branches (e.g. Send enabled vs disabled) and missing optional steps do not
 * pad the total. Other pages' steps cannot be checked yet and count as runnable;
 * sibling entry pages are skipped by Next, so they do not count.
 */
function runnableProgress(localIndex: number) {
    return runnableProgressLogic(localIndex, {
        steps: activeSteps,
        pageClass: activePageClass,
        entryPages: activeEntryPages,
        stepOffset: activeStepOffset,
        isTargetAbsent: stepTargetAbsent,
    });
}

/**
 * Walk backward from fromAbsolute (inclusive) to the previous step that can run
 * on the current page. Returns -1 when none remain before leaving the page.
 */
function previousRunnableAbsoluteIndex(fromAbsolute: number) {
    return previousRunnableAbsoluteIndexLogic(fromAbsolute, {
        steps: activeSteps,
        pageClass: activePageClass,
        stepOffset: activeStepOffset,
        isTargetAbsent: stepTargetAbsent,
    });
}

/**
 * Run a step's ensure and wait for its element when skipIfMissing would otherwise
 * fire before advanceOn-opened UI (person modal, etc.) has appeared.
 */
async function ensureStepTarget(step: TourStep) {
    if (step.element && !document.querySelector(step.element)) {
        await eagerLoadLazyContent();
    }

    if (!step.ensure) {
        return !step.element || Boolean(document.querySelector(step.element));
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
    if (!payload?.key || !payload.url || !payload.expectedPage) {
        return;
    }

    writeProgress({
        key: payload.key,
        stepIndex: typeof payload.stepIndex === 'number' ? payload.stepIndex : 0,
        handoff: true,
        expectedPage: payload.expectedPage,
        expectedPages: Array.isArray(payload.expectedPages)
            ? payload.expectedPages.filter((page): page is string => typeof page === 'string')
            : [payload.expectedPage],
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
                stepIndex: reloadedDeparture && typeof progress.departureIndex === 'number'
                    ? progress.departureIndex
                    : progress.stepIndex,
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

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function driveStepData(step: DriveStep): Record<string, unknown> {
    const data: unknown = step.data;

    return isRecord(data) ? data : {};
}

function currentDriver(): Driver | null {
    return activeDriver;
}

function parseTourStep(value: unknown): TourStep | null {
    if (!isRecord(value)) {
        return null;
    }

    return {
        element: typeof value.element === 'string' || value.element === null ? value.element : undefined,
        title: typeof value.title === 'string' ? value.title : undefined,
        description: typeof value.description === 'string' ? value.description : undefined,
        side: typeof value.side === 'string' ? value.side : undefined,
        allowPageInteraction: value.allowPageInteraction === true,
        advanceOn: typeof value.advanceOn === 'string' || value.advanceOn === null ? value.advanceOn : undefined,
        ensure: typeof value.ensure === 'string' || value.ensure === null ? value.ensure : undefined,
        page: typeof value.page === 'string' || value.page === null ? value.page : undefined,
        skipIfMissing: value.skipIfMissing === true,
        softModal: value.softModal === true,
    };
}

window.runAppTour = function runAppTour(config, component, startIndex = null) {
    if (!isRecord(config)) {
        return;
    }

    const key = typeof config.key === 'string' ? config.key : null;
    const steps = Array.isArray(config.steps)
        ? config.steps.map(parseTourStep).filter((step): step is TourStep => step !== null)
        : [];
    const overlayClickBehavior = config.overlayClickBehavior === 'close' || config.overlayClickBehavior === 'nextStep' || config.overlayClickBehavior === 'none'
        ? config.overlayClickBehavior
        : 'none';
    const pageClass = typeof config.pageClass === 'string' ? config.pageClass : null;

    if (!key || steps.length === 0) {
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
    activeEntryPages = Array.isArray(config.entryPages) ? config.entryPages.filter((page): page is string => typeof page === 'string') : [];

    // Defer skipIfMissing until after lazy widgets/schemas have been asked to load.
    const provisionalStart = typeof startIndex === 'number'
        ? startIndex
        : firstStepIndexForPage(steps, pageClass);

    if (provisionalStart >= steps.length) {
        return;
    }

    // Slice so progress reads 1/N for this page’s remaining steps, not 3/12.
    activeStepOffset = provisionalStart;
    const visibleSteps = steps.slice(provisionalStart);

    const driverSteps = visibleSteps.map((step, localIndex) => {
        const nextStep = visibleSteps[localIndex + 1];
        const opensSoftModal = stepIsSoftModal(nextStep);
        // Driver advanceOn moveNext before Filament mounts skips the soft-modal
        // step (missing `.fi-modal-open`). Hand off via bindAdvanceOnSoftModalHandoff.
        const driverAdvanceOn = step.advanceOn && !opensSoftModal
            ? step.advanceOn
            : undefined;

        const driveStep: DriveStep = {
            element: step.element ?? undefined,
            allowPageInteraction: Boolean(step.allowPageInteraction),
            advanceOn: driverAdvanceOn,
            waitForElement: step.softModal ? 15000 : 0,
            skipMissingElement: false,
            data: {
                ensure: step.ensure ?? null,
                page: step.page ?? null,
                skipIfMissing: Boolean(step.skipIfMissing),
                softModal: Boolean(step.softModal),
                opensSoftModal,
            },
            popover: {
                title: step.title,
                description: step.description,
                side: popoverSide(step.side),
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
                onNextClick: (_element, _stepConfig, { driver: instance }) => {
                    void (async () => {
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
                        const siblingStep = activeSteps[nextAbs];

                        if (
                            siblingStep?.page
                            && siblingStep.page !== activePageClass
                            && activeEntryPages.includes(siblingStep.page)
                        ) {
                            nextAbs = nextHandoffAbsoluteIndex(absIndex);
                        }

                        const nextStepConfig = activeSteps[nextAbs];

                        // Planned handoff: next runnable step lives on another page.
                        if (nextStepConfig?.page && nextStepConfig.page !== activePageClass) {
                            if (!activeKey) {
                                return;
                            }

                            writeProgress({
                                key: activeKey,
                                stepIndex: nextAbs,
                                handoff: true,
                                expectedPage: nextStepConfig.page,
                            });
                            destroyWithoutRecording();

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
                    })();
                },
            },
        };

        return driveStep;
    });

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
        onPopoverRender: (popover, { driver: instance }) => {
            const progress = popover.progress;

            const { current, total } = runnableProgress(instance.getActiveIndex() ?? 0);
            progress.textContent = `${String(current)} of ${String(total)}`;
        },
        onHighlightStarted: (_element, step, { driver: instance }) => {
            void (async () => {
            const localIndex = instance.getActiveIndex() ?? 0;
            const absIndex = absoluteIndex(localIndex);
            const data = driveStepData(step);

            const stepMeta: TourStep = {
                element: selectorOf(step.element) ?? null,
                ensure: stringData(data.ensure),
                skipIfMissing: data.skipIfMissing === true,
                softModal: data.softModal === true,
            };

            const fromAdvanceOn = stepIsSoftModal(stepMeta)
                && softModalArrivedFromAdvanceOn(absIndex);

            lastHighlightedAbsIndex = absIndex;
            softModalAwaitingAdvanceOnOpen = fromAdvanceOn;

            if (activeKey) {
                writeProgress({
                    key: activeKey,
                    stepIndex: absIndex,
                    handoff: false,
                    expectedPage: null,
                });
            }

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
                        instance.moveNext();

                        return;
                    }

                    const handoffStep = activeSteps[nextAbs];

                    if (handoffStep?.page && handoffStep.page !== activePageClass) {
                        if (!activeKey) {
                            return;
                        }

                        writeProgress({
                            key: activeKey,
                            stepIndex: nextAbs,
                            handoff: true,
                            expectedPage: handoffStep.page,
                        });
                        destroyWithoutRecording();

                        return;
                    }

                    instance.drive(nextAbs - activeStepOffset);

                    return;
                }

                if (
                    stepIsSoftModal(stepMeta)
                    && redriveIfHighlightingDummy(instance, localIndex)
                ) {
                    return;
                }

                instance.refresh();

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

            // Expand/reveal can change target size after Driver measured — rebind.
            if (
                (stepMeta.ensure === 'lead-person-visible'
                    || stepMeta.ensure === 'booking-attendance-person-visible'
                    || stepIsSoftModal(stepMeta))
            ) {
                window.requestAnimationFrame(() => {
                    if (activeDriver === instance) {
                        instance.refresh();
                    }
                });
            }

            bindAdvanceOnNavigationHandoff(localIndex);
            bindAdvanceOnSoftModalHandoff(localIndex, instance);
            })();
        },
        onDestroyed: (_element, _step, { reason }) => {
            clearModalAdvanceObserver();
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

    window.setTimeout(() => {
        void (async () => {
            if (!currentDriver()) {
                return;
            }

            await eagerLoadLazyContentForSteps(provisionalStart);

            if (!currentDriver()) {
                return;
            }

            const startAbs = nextRunnableAbsoluteIndex(provisionalStart);

            if (startAbs >= steps.length) {
                destroyWithoutRecording();

                return;
            }

            const startLocal = startAbs - activeStepOffset;
            const startStep = driverSteps[startLocal];
            const startEnsure = stringData(startStep ? driveStepData(startStep).ensure : undefined);

            runEnsure(startEnsure);

            const delay = ensureDelay(startEnsure);

            if (delay > 0) {
                await sleep(delay);
            }

            if (!currentDriver()) {
                return;
            }

            if (startStep?.element) {
                await waitForSelector(selectorOf(startStep.element));
            }

            currentDriver()?.drive(startLocal);
        })();
    }, 0);
};
