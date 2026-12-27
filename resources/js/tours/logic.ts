/**
 * Pure tour helpers — unit-tested via Vitest; used by the Vite tours entry.
 */

export const PROGRESS_KEY = 'app-tour-progress';

export function readProgress(storage: Storage = globalThis.sessionStorage): Record<string, unknown>|null {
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

export function writeProgress(progress: Record<string, unknown>, storage: Storage = globalThis.sessionStorage) {
    try {
        storage.setItem(PROGRESS_KEY, JSON.stringify({
            ...progress,
            updatedAt: Date.now(),
        }));
    } catch {
        // Private mode / quota — ignore.
    }
}

export function clearProgress(storage: Storage = globalThis.sessionStorage) {
    try {
        storage.removeItem(PROGRESS_KEY);
    } catch {
        //
    }
}

export function stepIsSoftModal(stepMeta: Record<string, unknown>|null|undefined) {
    return Boolean(stepMeta?.softModal);
}

export function shouldPreSkipStep(step: Record<string, unknown>|null|undefined, isTargetAbsent: (step: Record<string, unknown>) => boolean) {
    if (!step?.skipIfMissing || !step.element) {
        return false;
    }

    if (stepIsSoftModal(step)) {
        return isTargetAbsent(step);
    }

    if (
        step.ensure === 'modal-closed'
        || step.ensure === 'respond-menu-closed'
    ) {
        return isTargetAbsent(step);
    }

    if (step.ensure) {
        return false;
    }

    return isTargetAbsent(step);
}

export function nextRunnableAbsoluteIndex(fromAbsolute: number, { steps, pageClass, isTargetAbsent }: { steps: Array<Record<string, unknown>|null|undefined>, pageClass: string|null, isTargetAbsent: (step: Record<string, unknown>) => boolean, }) {
    let index = fromAbsolute;

    while (index < steps.length) {
        const step = steps[index];

        // Another page's targets cannot be checked from here; that page decides on arrival.
        if (step?.page && step.page !== pageClass) {
            break;
        }

        if (shouldPreSkipStep(step, isTargetAbsent)) {
            index += 1;

            continue;
        }

        break;
    }

    return index;
}

export function previousRunnableAbsoluteIndex(fromAbsolute: number, {
    steps,
    pageClass,
    stepOffset,
    isTargetAbsent,
}: { steps: Array<Record<string, unknown>|null|undefined>, pageClass: string|null, stepOffset: number, isTargetAbsent: (step: Record<string, unknown>) => boolean, }) {
    let index = fromAbsolute;

    while (index >= stepOffset) {
        const step = steps[index];

        if (step?.page && step.page !== pageClass) {
            return -1;
        }

        if (shouldPreSkipStep(step, isTargetAbsent)) {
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
 */
export function nextHandoffAbsoluteIndex(fromAbsolute: number, { steps, pageClass, entryPages }: { steps: Array<Record<string, unknown>|null|undefined>, pageClass: string|null, entryPages: string[], }) {
    for (let index = fromAbsolute + 1; index < steps.length; index += 1) {
        const step = steps[index];
        const page = step?.page ?? null;

        if (!page || page === pageClass) {
            continue;
        }

        if (entryPages.includes(String(page))) {
            continue;
        }

        return index;
    }

    return fromAbsolute + 1;
}

/** Progress over the steps that will actually run from this page onward. */
export function runnableProgress(localIndex: number, {
    steps,
    pageClass,
    entryPages,
    stepOffset,
    isTargetAbsent,
}: { steps: Array<Record<string, unknown>|null|undefined>, pageClass: string|null, entryPages: string[], stepOffset: number, isTargetAbsent: (step: Record<string, unknown>) => boolean, }): { current: number, total: number } {
    const activeAbsolute = stepOffset + localIndex;
    let current = 0;
    let total = 0;

    for (let index = stepOffset; index < steps.length; index += 1) {
        const step = steps[index];
        const onThisPage = !step?.page || step.page === pageClass;

        if (!onThisPage && entryPages.includes(String(step?.page))) {
            continue;
        }

        if (index !== activeAbsolute && onThisPage && shouldPreSkipStep(step, isTargetAbsent)) {
            continue;
        }

        total += 1;

        if (index <= activeAbsolute) {
            current += 1;
        }
    }

    return { current, total };
}

export function ensureDelay(name: string|null|undefined) {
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
    ) {
        return 100;
    }

    return 0;
}
