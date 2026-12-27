import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TOAST_MS, showFlashes, showToast } from './toast.js';
import { html } from './test-dom.js';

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
    const toasts = () => [...document.querySelectorAll('[data-mobile-toasts] .mobile-toast')].map((toast) => html(toast));
    const box = (top: number, bottom: number): DOMRect => ({
        top,
        bottom,
        left: 0,
        right: 0,
        width: 0,
        height: bottom - top,
        x: 0,
        y: top,
        toJSON: () => ({}),
    });
    const layout = (errorTop: number, errorBottom: number) => {
        vi.spyOn(html(document.querySelector('header')), 'getBoundingClientRect').mockReturnValue(box(0, 56));
        vi.spyOn(html(document.querySelector('nav')), 'getBoundingClientRect').mockReturnValue(box(600, 667));
        vi.spyOn(html(document.querySelector('[data-mobile-flash-error]')), 'getBoundingClientRect').mockReturnValue(box(errorTop, errorBottom));
    };

    it('shows a server flash once, then fades it out', async () => {
        html(document.querySelector('main')).innerHTML = '<span hidden data-mobile-flash>Attendance updated</span>';

        await flash();
        await flash();

        expect(toasts().map((toast) => toast.textContent)).toEqual(['Attendance updated']);
        expect(document.querySelector('[data-mobile-flash]')).toBeNull();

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
        html(document.querySelector('main')).innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(300, 340);

        await flash();

        expect(toasts()).toHaveLength(0);
    });

    it('toasts an inline error that is off screen, keeps it until tapped, and scrolls to it', async () => {
        html(document.querySelector('main')).innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(700, 740);
        const error = html(document.querySelector('[data-mobile-flash-error]'));
        const scrollIntoView = vi.fn();
        error.scrollIntoView = scrollIntoView;

        await flash();
        vi.advanceTimersByTime(TOAST_MS * 3);

        expect(toasts()).toHaveLength(1);
        expect(toasts()[0]?.getAttribute('role')).toBe('alert');

        toasts()[0]?.click();
        await vi.runAllTimersAsync();

        expect(scrollIntoView).toHaveBeenCalled();
        expect(toasts()).toHaveLength(0);

        await flash();

        expect(toasts()).toHaveLength(0);
    });

    it('waits for the screen to stop moving before showing a toast', async () => {
        let finish: ((value?: unknown) => void) | undefined;
        const sliding = { effect: { getComputedTiming: () => ({ endTime: 220 }) }, finished: new Promise((resolve) => { finish = resolve; }) };
        const spinning = { effect: { getComputedTiming: () => ({ endTime: Infinity }) }, finished: new Promise(() => undefined) };
        Object.defineProperty(document, 'getAnimations', {
            configurable: true,
            value: () => [sliding, spinning],
        });
        html(document.querySelector('main')).innerHTML = '<span hidden data-mobile-flash>Attendance updated</span>';

        const shown = showFlashes(document);
        await vi.advanceTimersByTimeAsync(50);

        expect(toasts()).toHaveLength(0);

        finish?.();
        await vi.advanceTimersByTimeAsync(20);
        await shown;

        expect(toasts()).toHaveLength(1);
        Reflect.deleteProperty(document, 'getAnimations');
    });
});
