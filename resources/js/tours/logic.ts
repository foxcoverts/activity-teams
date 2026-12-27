/**
 * Pure tour helpers — unit-tested via Vitest; used by the Vite tours entry.
 */

export const PROGRESS_KEY = 'app-tour-progress';

export interface TourStep {
    element?: string | null;
    title?: string;
    description?: string;
    side?: string;
    allowPageInteraction?: boolean;
    advanceOn?: string | null;
    ensure?: string | null;
    page?: string | null;
    skipIfMissing?: boolean;
    softModal?: boolean;
}

export interface TourProgress {
    key: string;
    stepIndex: number;
    handoff?: boolean;
    expectedPage?: string | null;
    expectedPages?: string[];
    departurePage?: string | null;
    departureIndex?: number;
    updatedAt?: number;
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export function readProgress(storage: Storage = globalThis.sessionStorage): TourProgress | null {
    try {
        const raw = storage.getItem(PROGRESS_KEY);

        if (!raw) {
            return null;
        }

        const parsed: unknown = JSON.parse(raw);

        if (!isRecord(parsed) || typeof parsed.key !== 'string' || typeof parsed.stepIndex !== 'number') {
            storage.removeItem(PROGRESS_KEY);

            return null;
        }

        return {
            key: parsed.key,
            stepIndex: parsed.stepIndex,
            handoff: parsed.handoff === true,
            expectedPage: typeof parsed.expectedPage === 'string' || parsed.expectedPage === null ? parsed.expectedPage : undefined,
            expectedPages: Array.isArray(parsed.expectedPages)
                ? parsed.expectedPages.filter((page): page is string => typeof page === 'string')
                : undefined,
            departurePage: typeof parsed.departurePage === 'string' || parsed.departurePage === null ? parsed.departurePage : undefined,
            departureIndex: typeof parsed.departureIndex === 'number' ? parsed.departureIndex : undefined,
            updatedAt: typeof parsed.updatedAt === 'number' ? parsed.updatedAt : undefined,
        };
    } catch {
        return null;
    }
}

export function writeProgress(progress: TourProgress, storage: Storage = globalThis.sessionStorage) {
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

export function stepIsSoftModal(step: TourStep | null | undefined) {
    return Boolean(step?.softModal);
}

export function shouldPreSkipStep(step: TourStep | null | undefined, isTargetAbsent: (step: TourStep) => boolean) {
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

export function nextRunnableAbsoluteIndex(fromAbsolute: number, { steps, pageClass, isTargetAbsent }: { steps: (TourStep | null | undefined)[], pageClass: string | null, isTargetAbsent: (step: TourStep) => boolean, }) {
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
}: { steps: (TourStep | null | undefined)[], pageClass: string | null, stepOffset: number, isTargetAbsent: (step: TourStep) => boolean, }) {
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
export function nextHandoffAbsoluteIndex(fromAbsolute: number, { steps, pageClass, entryPages }: { steps: (TourStep | null | undefined)[], pageClass: string | null, entryPages: string[], }) {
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

/** Progress over the steps that will actually run from this page onward. */
export function runnableProgress(localIndex: number, {
    steps,
    pageClass,
    entryPages,
    stepOffset,
    isTargetAbsent,
}: { steps: (TourStep | null | undefined)[], pageClass: string | null, entryPages: string[], stepOffset: number, isTargetAbsent: (step: TourStep) => boolean, }): { current: number, total: number } {
    const activeAbsolute = stepOffset + localIndex;
    let current = 0;
    let total = 0;

    for (let index = stepOffset; index < steps.length; index += 1) {
        const step = steps[index];
        const onThisPage = !step?.page || step.page === pageClass;

        if (!onThisPage && typeof step.page === 'string' && entryPages.includes(step.page)) {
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

export function ensureDelay(name: string | null | undefined) {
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
