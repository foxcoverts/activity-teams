import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TOAST_MS, showFlashes, showToast } from './toast.js';

describe('toasts', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        document.body.innerHTML = `
            <header class="mobile-header"></header>
            <main class="mobile-main"></main>
            <nav data-mobile-tab-bar></nav>`;
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    const flash = async () => {
        const shown = showFlashes(document);
        await vi.advanceTimersByTimeAsync(20);
        await shown;
    };
    const toasts = () => [...(document.querySelectorAll('[data-mobile-toasts] .mobile-toast') as any)];
    const box = (top: any, bottom: any) => ({ top, bottom, left: 0, right: 0, width: 0, height: bottom - top, x: 0, y: top, toJSON: () => ({}) });
    const layout = (errorTop: any, errorBottom: any) => {
        vi.spyOn((document.querySelector('header') as any), 'getBoundingClientRect').mockReturnValue(box(0, 56));
        vi.spyOn((document.querySelector('nav') as any), 'getBoundingClientRect').mockReturnValue(box(600, 667));
        vi.spyOn((document.querySelector('[data-mobile-flash-error]') as any), 'getBoundingClientRect').mockReturnValue(box(errorTop, errorBottom));
    };

    it('shows a server flash once, then fades it out', async () => {
        (document.querySelector('main') as any).innerHTML = '<span hidden data-mobile-flash>Attendance updated</span>';

        await flash();
        await flash();

        expect(toasts().map((toast) => toast.textContent)).toEqual(['Attendance updated']);
        expect((document.querySelector('[data-mobile-flash]') as any)).toBeNull();

        vi.advanceTimersByTime(TOAST_MS);
        await vi.runAllTimersAsync();

        expect(toasts()).toHaveLength(0);
    });

    it('dismisses a toast when tapped', async () => {
        const toast = showToast(document, 'Attendance updated');

        toast.click();
        await vi.runAllTimersAsync();

        expect(toasts()).toHaveLength(0);
    });

    it('leaves an inline error alone when it is on screen', async () => {
        (document.querySelector('main') as any).innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(300, 340);

        await flash();

        expect(toasts()).toHaveLength(0);
    });

    it('toasts an inline error that is off screen, keeps it until tapped, and scrolls to it', async () => {
        (document.querySelector('main') as any).innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(700, 740);
        const error = (document.querySelector('[data-mobile-flash-error]') as any);
        error!.scrollIntoView = vi.fn();

        await flash();
        vi.advanceTimersByTime(TOAST_MS * 3);

        expect(toasts()).toHaveLength(1);
        expect(toasts!()[0].getAttribute('role')).toBe('alert');

        toasts!()[0].click();
        await vi.runAllTimersAsync();

        expect(error!.scrollIntoView).toHaveBeenCalled();
        expect(toasts()).toHaveLength(0);

        await flash();

        expect(toasts()).toHaveLength(0);
    });

    it('waits for the screen to stop moving before showing a toast', async () => {
        let finish: any;
        const sliding = { effect: { getComputedTiming: () => ({ endTime: 220 }) }, finished: new Promise((resolve) => { finish = resolve; }) };
        const spinning = { effect: { getComputedTiming: () => ({ endTime: Infinity }) }, finished: new Promise(() => {}) };
        (document as any).getAnimations = () => [sliding, spinning];
        (document.querySelector('main') as any).innerHTML = '<span hidden data-mobile-flash>Attendance updated</span>';

        const shown = showFlashes(document);
        await vi.advanceTimersByTimeAsync(50);

        expect(toasts()).toHaveLength(0);

        (finish as any)();
        await vi.advanceTimersByTimeAsync(20);
        await shown;

        expect(toasts()).toHaveLength(1);
        delete (document as any).getAnimations;
    });
});
