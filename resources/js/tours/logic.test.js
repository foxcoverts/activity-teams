import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    PROGRESS_KEY,
    clearProgress,
    ensureDelay,
    nextHandoffAbsoluteIndex,
    nextRunnableAbsoluteIndex,
    previousRunnableAbsoluteIndex,
    readProgress,
    runnableProgress,
    shouldPreSkipStep,
    writeProgress,
} from './logic.js';

describe('tour progress storage', () => {
    beforeEach(() => {
        sessionStorage.clear();
        vi.useRealTimers();
    });

    it('round-trips a valid progress payload', () => {
        writeProgress({ key: 'member.demo', stepIndex: 2, handoff: false });

        const progress = readProgress();

        expect(progress).toMatchObject({
            key: 'member.demo',
            stepIndex: 2,
            handoff: false,
        });
        expect(typeof progress.updatedAt).toBe('number');
    });

    it('clears and returns null for invalid or corrupt storage', () => {
        sessionStorage.setItem(PROGRESS_KEY, '{not-json');
        expect(readProgress()).toBeNull();

        sessionStorage.setItem(PROGRESS_KEY, JSON.stringify({ key: 'x' }));
        expect(readProgress()).toBeNull();
        expect(sessionStorage.getItem(PROGRESS_KEY)).toBeNull();

        writeProgress({ key: 'member.demo', stepIndex: 0 });
        clearProgress();
        expect(readProgress()).toBeNull();
    });
});

describe('shouldPreSkipStep', () => {
    const absent = () => true;
    const present = () => false;

    it.each([
        ['shop-remove-all-modal-open', 'teams.shop.remove-all'],
        ['merchandise-send-backorder-modal-open', 'teams.merchandise.backorders.send'],
        ['merchandise-hand-over-modal-open', 'teams.merchandise.picking.hand-over'],
    ])('checks the trigger before waiting for %s', (ensure, key) => {
        const step = { ensure, skipIfMissing: true, element: '#modal' };

        expect(shouldPreSkipStep(step, target => target.element === `[data-tour="${key}"]`)).toBe(true);
        expect(shouldPreSkipStep(step, present)).toBe(false);
    });

    it('pre-skips soft-modal and dismiss-only ensures when the target is absent', () => {
        expect(shouldPreSkipStep({
            skipIfMissing: true,
            element: '[data-tour="soft"]',
            softModal: true,
        }, absent)).toBe(true);

        expect(shouldPreSkipStep({
            skipIfMissing: true,
            element: '[data-tour="modal"]',
            ensure: 'modal-closed',
        }, absent)).toBe(true);

        expect(shouldPreSkipStep({
            skipIfMissing: true,
            element: '[data-tour="respond"]',
            ensure: 'respond-menu-closed',
        }, absent)).toBe(true);
    });

    it('waits for open ensures instead of pre-skipping an absent target', () => {
        expect(shouldPreSkipStep({
            skipIfMissing: true,
            element: '[data-tour="menu"]',
            ensure: 'user-menu-open',
        }, absent)).toBe(false);
    });

    it('does not pre-skip when skipIfMissing is off or the target is present', () => {
        expect(shouldPreSkipStep({
            element: '[data-tour="x"]',
        }, absent)).toBe(false);

        expect(shouldPreSkipStep({
            skipIfMissing: true,
            element: '[data-tour="x"]',
        }, present)).toBe(false);
    });
});

describe('runnable and handoff indices', () => {
    const pageA = 'App\\Filament\\Member\\Pages\\ListA';
    const pageB = 'App\\Filament\\Member\\Pages\\ViewB';
    const pageEntry = 'App\\Filament\\Teams\\Pages\\ListEntry';

    it('skips the Orders filter step in both directions and progress only while the filters hold', () => {
        let filtered = true;
        const ctx = {
            steps: [{ element: '#start' }, { ensure: 'orders-review-filters-needed' }, { element: '#end' }],
            pageClass: pageA,
            pageGates: { 'orders-review-filters-needed': () => filtered },
            entryPages: [],
            stepOffset: 0,
            isTargetAbsent: () => false,
        };

        expect(nextRunnableAbsoluteIndex(1, ctx)).toBe(2);
        expect(previousRunnableAbsoluteIndex(1, ctx)).toBe(0);
        expect(runnableProgress(2, ctx)).toEqual({ current: 2, total: 2 });

        filtered = false;
        expect(nextRunnableAbsoluteIndex(1, ctx)).toBe(1);
        expect(previousRunnableAbsoluteIndex(1, ctx)).toBe(1);
        expect(runnableProgress(2, ctx)).toEqual({ current: 3, total: 3 });
    });

    it('nextRunnableAbsoluteIndex skips pre-skippable steps then stops at another page', () => {
        const steps = [
            { page: pageA, skipIfMissing: true, element: '#missing-a' },
            { page: pageA, skipIfMissing: true, element: '#missing-b' },
            { page: pageA, element: '#keep' },
            { page: pageB, element: '#other' },
        ];
        const isTargetAbsent = (step) => step.element !== '#keep';

        expect(nextRunnableAbsoluteIndex(0, {
            steps,
            pageClass: pageA,
            isTargetAbsent,
        })).toBe(2);

        expect(nextRunnableAbsoluteIndex(2, {
            steps,
            pageClass: pageA,
            isTargetAbsent,
        })).toBe(2);

        expect(nextRunnableAbsoluteIndex(3, {
            steps,
            pageClass: pageA,
            isTargetAbsent,
        })).toBe(3);
    });

    it('nextHandoffAbsoluteIndex skips sibling entry pages', () => {
        const steps = [
            { page: pageA, element: '#start' },
            { page: pageEntry, element: '#sibling-list' },
            { page: pageB, element: '#destination' },
        ];

        expect(nextHandoffAbsoluteIndex(0, {
            steps,
            pageClass: pageA,
            entryPages: [pageA, pageEntry],
        })).toBe(2);
    });

    it('runnableProgress excludes entry siblings and pre-skipped optional steps', () => {
        const steps = [
            { page: pageA, element: '#one' },
            { page: pageA, skipIfMissing: true, element: '#optional-missing' },
            { page: pageA, element: '#two' },
            { page: pageEntry, element: '#entry-sibling' },
            { page: pageB, element: '#later' },
        ];
        const isTargetAbsent = (step) => step.element === '#optional-missing';

        expect(runnableProgress(0, {
            steps,
            pageClass: pageA,
            entryPages: [pageA, pageEntry],
            stepOffset: 0,
            isTargetAbsent,
        })).toEqual({ current: 1, total: 3 });

        expect(runnableProgress(2, {
            steps,
            pageClass: pageA,
            entryPages: [pageA, pageEntry],
            stepOffset: 0,
            isTargetAbsent,
        })).toEqual({ current: 2, total: 3 });
    });
});

describe('ensureDelay', () => {
    it('returns the documented delays for known ensures', () => {
        expect(ensureDelay('help-modal-open')).toBe(400);
        expect(ensureDelay('notification-centre-open')).toBe(400);
        expect(ensureDelay('pass-modal-open')).toBe(100);
        expect(ensureDelay('user-menu-open')).toBe(100);
        expect(ensureDelay('merchandise-item-stock-tab')).toBe(100);
        expect(ensureDelay('unknown-ensure')).toBe(0);
        expect(ensureDelay(null)).toBe(0);
    });
});
