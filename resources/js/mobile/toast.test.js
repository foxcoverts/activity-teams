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

    const toasts = () => [...document.querySelectorAll('[data-mobile-toasts] .mobile-toast')];
    const box = (top, bottom) => ({ top, bottom, left: 0, right: 0, width: 0, height: bottom - top, x: 0, y: top, toJSON: () => ({}) });
    const layout = (errorTop, errorBottom) => {
        vi.spyOn(document.querySelector('header'), 'getBoundingClientRect').mockReturnValue(box(0, 56));
        vi.spyOn(document.querySelector('nav'), 'getBoundingClientRect').mockReturnValue(box(600, 667));
        vi.spyOn(document.querySelector('[data-mobile-flash-error]'), 'getBoundingClientRect').mockReturnValue(box(errorTop, errorBottom));
    };

    it('shows a server flash once, then fades it out', async () => {
        document.querySelector('main').innerHTML = '<span hidden data-mobile-flash>Attendance updated</span>';

        showFlashes(document);
        showFlashes(document);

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

    it('leaves an inline error alone when it is on screen', () => {
        document.querySelector('main').innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(300, 340);

        showFlashes(document);

        expect(toasts()).toHaveLength(0);
    });

    it('toasts an inline error that is off screen, keeps it until tapped, and scrolls to it', async () => {
        document.querySelector('main').innerHTML = '<p data-mobile-flash-error>You cannot change attendance on this booking.</p>';
        layout(700, 740);
        const error = document.querySelector('[data-mobile-flash-error]');
        error.scrollIntoView = vi.fn();

        showFlashes(document);
        vi.advanceTimersByTime(TOAST_MS * 3);

        expect(toasts()).toHaveLength(1);
        expect(toasts()[0].getAttribute('role')).toBe('alert');

        toasts()[0].click();
        await vi.runAllTimersAsync();

        expect(error.scrollIntoView).toHaveBeenCalled();
        expect(toasts()).toHaveLength(0);

        showFlashes(document);

        expect(toasts()).toHaveLength(0);
    });
});
