import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    applyMobileScreen,
    initMobileNavigation,
    isMobileAppUrl,
    navTypeFor,
    shouldHandleClick,
} from './navigate.js';

function screenHtml({ title, tab, body, back = '', ptr = 'reload' }) {
    const selected = (key) => (tab === key ? 'true' : 'false');
    const current = (key) => (tab === key ? ' aria-current="page"' : '');

    return `<!DOCTYPE html>
        <html>
            <head><title>${title} — App</title></head>
            <body data-mobile-ptr-mode="${ptr}" data-mobile-viewer="7">
                <div data-mobile-nav-progress hidden></div>
                <template data-mobile-nav-loading><p id="loading">Loading…</p></template>
                <header class="mobile-header"><h1 data-mobile-title>${title}</h1>${back}</header>
                <nav data-mobile-tab-bar>
                    <a href="/m" data-mobile-tab data-mobile-nav="tab" data-selected="${selected('home')}"${current('home')}>Home</a>
                    <a href="/m/bookings" data-mobile-tab data-mobile-nav="tab" data-selected="${selected('bookings')}"${current('bookings')}>Bookings</a>
                </nav>
                <main class="mobile-main">${body}</main>
            </body>
        </html>`;
}

describe('mobile app urls', () => {
    it('accepts in-app screens and rejects exits, data and other origins', () => {
        const origin = 'http://localhost:3000';

        expect(isMobileAppUrl('http://localhost:3000/m', origin)).toBe(true);
        expect(isMobileAppUrl('http://localhost:3000/m/bookings/12', origin)).toBe(true);
        expect(isMobileAppUrl('http://localhost:3000/m/full-site?to=/home', origin)).toBe(false);
        expect(isMobileAppUrl('http://localhost:3000/m/data/bookings', origin)).toBe(false);
        expect(isMobileAppUrl('http://localhost:3000/member', origin)).toBe(false);
        expect(isMobileAppUrl('https://example.test/m', origin)).toBe(false);
    });
});

describe('in-place navigation', () => {
    beforeEach(() => {
        document.documentElement.innerHTML = screenHtml({
            title: 'Home',
            tab: 'home',
            body: '<p id="home-body">Home body</p>',
        });
        window.history.replaceState({}, '', '/m');
    });

    it('reads tab, push and back from the link', () => {
        document.body.insertAdjacentHTML('beforeend', '<a id="push" href="/m/bookings/1" data-mobile-nav="push">Booking</a>');

        expect(navTypeFor(document.querySelector('[data-mobile-tab]'))).toBe('tab');
        expect(navTypeFor(document.getElementById('push'))).toBe('push');
    });

    it('ignores modified clicks and full-site exits', () => {
        const tab = document.querySelector('[data-mobile-tab]');
        const exit = document.createElement('a');
        exit.href = '/m/full-site';

        expect(shouldHandleClick(new MouseEvent('click', { button: 0 }), tab)).toBe(true);
        expect(shouldHandleClick(new MouseEvent('click', { button: 0, metaKey: true }), tab)).toBe(false);
        expect(shouldHandleClick(new MouseEvent('click', { button: 0 }), exit)).toBe(false);
    });

    it('shows loading, then swaps the header and main without replacing the tab bar', async () => {
        const bookings = screenHtml({
            title: 'Bookings',
            tab: 'bookings',
            ptr: 'bookings',
            body: '<p id="bookings-body">Bookings body</p>',
        });
        let release;
        const fetchImpl = vi.fn(() => new Promise((resolve) => {
            release = () => resolve(new Response(bookings, {
                status: 200,
                headers: { 'Content-Type': 'text/html' },
            }));
        }));
        const assign = vi.fn();

        initMobileNavigation({ fetchImpl, assign });

        const tabBar = document.querySelector('[data-mobile-tab-bar]');
        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        expect(document.getElementById('loading')?.textContent).toBe('Loading…');
        expect(document.querySelector('[data-mobile-nav-progress]')?.hidden).toBe(false);
        expect(document.querySelector('[data-mobile-tab][data-selected="true"]')?.textContent).toBe('Bookings');

        release();
        await vi.waitFor(() => {
            expect(document.getElementById('bookings-body')?.textContent).toBe('Bookings body');
        });

        expect(document.querySelector('[data-mobile-title]')?.textContent).toBe('Bookings');
        expect(document.body.dataset.mobilePtrMode).toBe('bookings');
        expect(document.querySelector('[data-mobile-tab-bar]')).toBe(tabBar);
        expect(document.querySelector('[data-mobile-nav-progress]')?.hidden).toBe(true);
        expect(assign).not.toHaveBeenCalled();
        expect(window.location.pathname).toBe('/m/bookings');
    });

    it('falls back to a full load when the network request fails', async () => {
        const assign = vi.fn();
        const fetchImpl = vi.fn(() => Promise.reject(new TypeError('Failed to fetch')));

        initMobileNavigation({ fetchImpl, assign });

        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(assign).toHaveBeenCalledWith(`${window.location.origin}/m/bookings`);
        });
    });

    it('falls back when the response leaves the mobile app', async () => {
        const assign = vi.fn();
        const fetchImpl = vi.fn(() => Promise.resolve(new Response('<html><body>Sign in</body></html>', {
            status: 200,
            headers: { 'Content-Type': 'text/html' },
        })));

        Object.defineProperty(fetchImpl.mock.results, '0', { value: undefined });

        const redirected = new Response('<html><body>Sign in</body></html>', { status: 200 });
        Object.defineProperty(redirected, 'url', { value: `${window.location.origin}/member/login` });

        initMobileNavigation({
            fetchImpl: vi.fn(() => Promise.resolve(redirected)),
            assign,
        });

        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(assign).toHaveBeenCalledWith(`${window.location.origin}/member/login`);
        });
    });

    it('copies the fetched screen into the live shell', () => {
        const next = new DOMParser().parseFromString(screenHtml({
            title: 'Bookings',
            tab: 'bookings',
            body: '<p id="bookings-body">Bookings body</p>',
            back: '<a data-mobile-back href="/m/bookings">Back</a>',
        }), 'text/html');

        expect(applyMobileScreen(document, next)).toBe(true);
        expect(document.getElementById('bookings-body')?.textContent).toBe('Bookings body');
        expect(document.querySelector('[data-mobile-back]')).not.toBeNull();
        expect(document.querySelector('[data-selected="true"]')?.textContent).toBe('Bookings');
    });
});
