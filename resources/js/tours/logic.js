/**
 * Pure tour helpers — unit-tested via Vitest; used by the Vite tours entry.
 */

export const PROGRESS_KEY = 'app-tour-progress';

/**
 * @param {Storage} [storage]
 * @returns {Record<string, unknown>|null}
 */
export function readProgress(storage = globalThis.sessionStorage) {
    try {
        const raw = storage.getItem(PROGRESS_KEY);

        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw);

        if (!parsed || typeof parsed.key !== 'string' || typeof parsed.stepIndex !== 'number') {
            storage.removeItem(PROGRESS_KEY);

            return null;
        }

        return parsed;
    } catch {
        return null;
    }
}

/**
 * @param {Record<string, unknown>} progress
 * @param {Storage} [storage]
 */
export function writeProgress(progress, storage = globalThis.sessionStorage) {
    try {
        storage.setItem(PROGRESS_KEY, JSON.stringify({
            ...progress,
            updatedAt: Date.now(),
        }));
    } catch {
        // Private mode / quota — ignore.
    }
}

/**
 * @param {Storage} [storage]
 */
export function clearProgress(storage = globalThis.sessionStorage) {
    try {
        storage.removeItem(PROGRESS_KEY);
    } catch {
        //
    }
}

/**
 * @param {Record<string, unknown>|null|undefined} stepMeta
 */
export function stepIsSoftModal(stepMeta) {
    return Boolean(stepMeta?.softModal);
}

const modalTriggers = {
    'shop-remove-all-modal-open': '[data-tour="teams.shop.remove-all"]',
    'merchandise-send-backorder-modal-open': '[data-tour="teams.merchandise.backorders.send"]',
    'merchandise-hand-over-modal-open': '[data-tour="teams.merchandise.picking.hand-over"]',
};

/**
 * @param {Record<string, unknown>|null|undefined} step
 * @param {(step: Record<string, unknown>) => boolean} isTargetAbsent
 * @param {Record<string, () => boolean>} [pageGates]
 */
export function shouldPreSkipStep(step, isTargetAbsent, pageGates = {}) {
    const gateHolds = pageGates[step?.ensure];
    if (gateHolds?.()) {
        return true;
    }

    if (!step?.skipIfMissing || !step.element) {
        return false;
    }

    // A skipped trigger leaves no open soft modal. Avoid waiting for its ensure.
    if (
        !step.ensure
        || stepIsSoftModal(step)
        || gateHolds
        || step.ensure === 'modal-closed'
        || step.ensure === 'respond-menu-closed'
    ) {
        return isTargetAbsent(step);
    }

    // Other ensures can reveal their target unless the required trigger is unavailable.
    const trigger = modalTriggers[step.ensure];
    return trigger ? isTargetAbsent({ element: trigger }) : false;
}

/**
 * @param {number} fromAbsolute
 * @param {{
 *   steps: Array<Record<string, unknown>|null|undefined>,
 *   pageClass: string|null,
 *   pageGates?: Record<string, () => boolean>,
 *   isTargetAbsent: (step: Record<string, unknown>) => boolean,
 * }} ctx
 */
export function nextRunnableAbsoluteIndex(fromAbsolute, { steps, pageClass, pageGates, isTargetAbsent }) {
    let index = fromAbsolute;

    while (index < steps.length) {
        const step = steps[index];

        // Another page's targets cannot be checked from here; that page decides on arrival.
        if (step?.page && step.page !== pageClass) {
            break;
        }

        if (shouldPreSkipStep(step, isTargetAbsent, pageGates)) {
            index += 1;

            continue;
        }

        break;
    }

    return index;
}

/**
 * @param {number} fromAbsolute
 * @param {{
 *   steps: Array<Record<string, unknown>|null|undefined>,
 *   pageClass: string|null,
 *   pageGates?: Record<string, () => boolean>,
 *   stepOffset: number,
 *   isTargetAbsent: (step: Record<string, unknown>) => boolean,
 * }} ctx
 */
export function previousRunnableAbsoluteIndex(fromAbsolute, {
    steps,
    pageClass,
    pageGates,
    stepOffset,
    isTargetAbsent,
}) {
    let index = fromAbsolute;

    while (index >= stepOffset) {
        const step = steps[index];

        if (step?.page && step.page !== pageClass) {
            return -1;
        }

        if (shouldPreSkipStep(step, isTargetAbsent, pageGates)) {
            index -= 1;

            continue;
        }

        return index;
    }

    return -1;
}

/**
 * Next step after leaving the current page — skip sibling entry pages
 * (e.g. Teams list when departing Member list for a booking view).
 *
 * @param {number} fromAbsolute
 * @param {{
 *   steps: Array<Record<string, unknown>|null|undefined>,
 *   pageClass: string|null,
 *   entryPages: string[],
 * }} ctx
 */
export function nextHandoffAbsoluteIndex(fromAbsolute, { steps, pageClass, entryPages }) {
    for (let index = fromAbsolute + 1; index < steps.length; index += 1) {
        const step = steps[index];
        const page = step?.page ?? null;

        if (!page || page === pageClass) {
            continue;
        }

        if (entryPages.includes(page)) {
            continue;
        }

        return index;
    }

    return fromAbsolute + 1;
}

/**
 * Progress over the steps that will actually run from this page onward.
 *
 * @param {number} localIndex
 * @param {{
 *   steps: Array<Record<string, unknown>|null|undefined>,
 *   pageClass: string|null,
 *   pageGates?: Record<string, () => boolean>,
 *   entryPages: string[],
 *   stepOffset: number,
 *   isTargetAbsent: (step: Record<string, unknown>) => boolean,
 * }} ctx
 * @returns {{ current: number, total: number }}
 */
export function runnableProgress(localIndex, {
    steps,
    pageClass,
    pageGates,
    entryPages,
    stepOffset,
    isTargetAbsent,
}) {
    const activeAbsolute = stepOffset + localIndex;
    let current = 0;
    let total = 0;

    for (let index = stepOffset; index < steps.length; index += 1) {
        const step = steps[index];
        const onThisPage = !step?.page || step.page === pageClass;

        if (!onThisPage && entryPages.includes(step.page)) {
            continue;
        }

        if (index !== activeAbsolute && onThisPage && shouldPreSkipStep(step, isTargetAbsent, pageGates)) {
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
 * @param {string|null|undefined} name
 */
export function ensureDelay(name) {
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
