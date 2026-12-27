import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    applyMobileScreen,
    initMobileNavigation,
    isMobileAppUrl,
    navTypeFor,
    shouldHandleClick,
} from './navigate.js';

function screenHtml({ title, tab, body, back = '', ptr = 'reload', unread = 0 }) {
    const selected = (key) => (tab === key ? 'true' : 'false');
    const current = (key) => (tab === key ? ' aria-current="page"' : '');
    const inboxLabel = unread > 0 ? ` aria-label="Inbox (${unread} unread notification${unread === 1 ? '' : 's'})"` : '';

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
                    <a href="/m/inbox" data-mobile-tab data-mobile-inbox-tab data-mobile-nav="tab" data-selected="${selected('inbox')}"${current('inbox')}${inboxLabel}>
                        Inbox
                        <span data-mobile-inbox-badge data-count="${unread}"${unread === 0 ? ' hidden' : ''}>${unread > 0 ? unread : ''}</span>
                    </a>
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

        expect(document.querySelector('[data-mobile-tab][data-selected="true"]')?.textContent).toBe('Bookings');

        await vi.waitFor(() => {
            expect(document.getElementById('loading')?.textContent).toBe('Loading…');
        });
        expect(document.querySelector('[data-mobile-nav-progress]')?.hidden).toBe(false);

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

    it('copies the inbox unread badge from the next screen onto the mounted tab bar', async () => {
        document.documentElement.innerHTML = screenHtml({
            title: 'Home',
            tab: 'home',
            unread: 2,
            body: '<p id="home-body">Home body</p>',
        });
        const bookings = screenHtml({
            title: 'Bookings',
            tab: 'bookings',
            unread: 1,
            body: '<p id="bookings-body">Bookings body</p>',
        });
        const fetchImpl = vi.fn(() => Promise.resolve(new Response(bookings, {
            status: 200,
            headers: { 'Content-Type': 'text/html' },
        })));

        initMobileNavigation({ fetchImpl, assign: vi.fn() });

        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(document.getElementById('bookings-body')?.textContent).toBe('Bookings body');
        });

        expect(document.querySelector('[data-mobile-inbox-badge]')?.dataset.count).toBe('1');
        expect(document.querySelector('[data-mobile-inbox-badge]')?.textContent).toBe('1');
        expect(document.querySelector('[data-mobile-inbox-tab]')?.getAttribute('aria-label')).toBe('Inbox (1 unread notification)');
    });

    it('updates the inbox unread badge after an inbox refresh', () => {
        document.documentElement.innerHTML = screenHtml({
            title: 'Inbox',
            tab: 'inbox',
            unread: 2,
            body: '<p id="inbox-body">Inbox body</p>',
        });

        initMobileNavigation({ fetchImpl: vi.fn(), assign: vi.fn() });

        document.dispatchEvent(new CustomEvent('mobile:inbox-unread', {
            bubbles: true,
            detail: { count: 0, label: null },
        }));

        expect(document.querySelector('[data-mobile-inbox-badge]')?.hidden).toBe(true);
        expect(document.querySelector('[data-mobile-inbox-badge]')?.dataset.count).toBe('0');
        expect(document.querySelector('[data-mobile-inbox-tab]')?.hasAttribute('aria-label')).toBe(false);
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

    it('remembers the scroll position of the screen it leaves and restores it on back', async () => {
        const bookings = screenHtml({ title: 'Bookings', tab: 'bookings', body: '<p id="bookings-body">Bookings body</p>' });
        const home = screenHtml({ title: 'Home', tab: 'home', body: '<p id="home-again">Home body</p>' });
        const fetchImpl = vi.fn()
            .mockResolvedValueOnce(new Response(bookings, { status: 200 }))
            .mockResolvedValueOnce(new Response(home, { status: 200 }));
        const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        const replaceState = vi.spyOn(window.history, 'replaceState');

        initMobileNavigation({ fetchImpl, assign: vi.fn() });
        Object.defineProperty(window, 'scrollY', { value: 441, configurable: true });

        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(window.location.pathname).toBe('/m/bookings');
        });

        expect(replaceState).toHaveBeenCalledWith(expect.objectContaining({ scroll: 441 }), '', `${window.location.origin}/m`);
        expect(scrollTo).toHaveBeenLastCalledWith(0, 0);

        window.history.replaceState({ mobileNav: true, scroll: 441 }, '', '/m');
        window.dispatchEvent(new PopStateEvent('popstate', { state: { mobileNav: true, scroll: 441 } }));

        await vi.waitFor(() => {
            expect(document.getElementById('home-again')).not.toBeNull();
        });

        expect(scrollTo).toHaveBeenLastCalledWith(0, 441);

        delete window.scrollY;
        scrollTo.mockRestore();
        replaceState.mockRestore();
    });

    it('keeps the current scroll when a link only changes the query on the same screen', async () => {
        document.documentElement.innerHTML = screenHtml({
            title: 'Climbing',
            tab: 'bookings',
            body: '<a id="show-older" href="/m/bookings/1?comment=comment-1&amp;older=1">Show older comments</a><div data-mobile-comment-focus id="comment-comment-1"></div>',
        });
        window.history.replaceState({}, '', '/m/bookings/1');

        const edited = screenHtml({
            title: 'Climbing',
            tab: 'bookings',
            body: '<div data-mobile-comment-focus id="comment-comment-1">Older comments</div>',
        });
        const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        const scrollIntoView = vi.fn();
        HTMLElement.prototype.scrollIntoView = scrollIntoView;

        initMobileNavigation({
            fetchImpl: vi.fn(() => Promise.resolve(new Response(edited, { status: 200 }))),
            assign: vi.fn(),
        });
        Object.defineProperty(window, 'scrollY', { value: 512, configurable: true });

        document.getElementById('show-older').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(window.location.search).toBe('?comment=comment-1&older=1');
        });

        expect(scrollTo).toHaveBeenLastCalledWith(0, 512);
        expect(scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        delete window.scrollY;
        scrollTo.mockRestore();
    });

    it('skips a view transition that never gets a frame so loading cannot stick', async () => {
        const bookings = screenHtml({ title: 'Bookings', tab: 'bookings', body: '<p id="bookings-body">Bookings body</p>' });
        const skipTransition = vi.fn();

        document.startViewTransition = (update) => {
            let finish;
            const finished = new Promise((resolve) => {
                finish = resolve;
            });
            skipTransition.mockImplementation(() => {
                update();
                finish();
            });

            return { types: new Set(), finished, skipTransition };
        };

        initMobileNavigation({
            fetchImpl: vi.fn(() => Promise.resolve(new Response(bookings, { status: 200 }))),
            assign: vi.fn(),
        });

        document.querySelector('[href="/m/bookings"]').dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }),
        );

        await vi.waitFor(() => {
            expect(document.getElementById('bookings-body')).not.toBeNull();
        }, { timeout: 2000 });

        expect(skipTransition).toHaveBeenCalledOnce();
        expect(document.querySelector('[data-mobile-nav-progress]')?.hidden).toBe(true);

        delete document.startViewTransition;
    });

    describe('prefetch', () => {
        const bookingsResponse = () => new Response(
            screenHtml({ title: 'Bookings', tab: 'bookings', body: '<p id="bookings-body">Bookings body</p>' }),
            { status: 200 },
        );
        const click = (link) => link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
        const pointer = (link, type) => link.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0 }));

        it('fetches menu screens while idle and opens them without another request', async () => {
            document.querySelector('[data-mobile-tab-bar]').insertAdjacentHTML(
                'beforeend',
                '<a id="more" href="/m/bookings" data-mobile-nav="tab" data-mobile-prefetch="menu">More</a>',
            );
            const fetchImpl = vi.fn(() => Promise.resolve(bookingsResponse()));

            initMobileNavigation({ fetchImpl, assign: vi.fn() });

            await vi.waitFor(() => {
                expect(fetchImpl).toHaveBeenCalledOnce();
            });

            click(document.getElementById('more'));

            await vi.waitFor(() => {
                expect(document.getElementById('bookings-body')).not.toBeNull();
            });
            expect(fetchImpl).toHaveBeenCalledOnce();
        });

        it('swaps a screen that is already in hand without flashing loading', async () => {
            const fetchImpl = vi.fn(() => Promise.resolve(bookingsResponse()));
            const link = document.querySelector('[href="/m/bookings"]');
            let loadingShown = false;
            const observer = new MutationObserver(() => {
                loadingShown ||= document.getElementById('loading') !== null;
            });
            observer.observe(document.querySelector('main'), { childList: true });

            initMobileNavigation({ fetchImpl, assign: vi.fn() });

            pointer(link, 'pointerdown');
            await Promise.resolve();
            click(link);

            await vi.waitFor(() => {
                expect(document.getElementById('bookings-body')).not.toBeNull();
            });
            await new Promise((resolve) => setTimeout(resolve, 200));
            observer.disconnect();

            expect(loadingShown).toBe(false);
            expect(document.getElementById('bookings-body')).not.toBeNull();
        });

        it('starts fetching on touch and uses that response for the tap', async () => {
            const fetchImpl = vi.fn(() => Promise.resolve(bookingsResponse()));
            const link = document.querySelector('[href="/m/bookings"]');

            initMobileNavigation({ fetchImpl, assign: vi.fn() });

            pointer(link, 'pointerdown');
            expect(fetchImpl).toHaveBeenCalledOnce();

            click(link);

            await vi.waitFor(() => {
                expect(document.getElementById('bookings-body')).not.toBeNull();
            });
            expect(fetchImpl).toHaveBeenCalledOnce();
        });

        it('never fetches opted-out links on touch', () => {
            const fetchImpl = vi.fn(() => Promise.resolve(bookingsResponse()));
            const link = document.querySelector('[href="/m/bookings"]');
            link.dataset.mobilePrefetch = 'never';

            initMobileNavigation({ fetchImpl, assign: vi.fn() });
            pointer(link, 'pointerdown');

            expect(fetchImpl).not.toHaveBeenCalled();
        });

        it('drops a touch fetch when the gesture turns into a scroll', async () => {
            const fetchImpl = vi.fn(() => Promise.resolve(bookingsResponse()));
            const link = document.querySelector('[href="/m/bookings"]');

            initMobileNavigation({ fetchImpl, assign: vi.fn() });

            pointer(link, 'pointerdown');
            pointer(link, 'pointercancel');
            click(link);

            await vi.waitFor(() => {
                expect(document.getElementById('bookings-body')).not.toBeNull();
            });
            expect(fetchImpl).toHaveBeenCalledTimes(2);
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

    it('closes an open sheet when the screen swaps', () => {
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
            this.dispatchEvent(new Event('close'));
        };

        const dialog = document.createElement('dialog');
        dialog.setAttribute('data-mobile-sheet', 'task-filters');
        dialog.open = true;
        document.body.append(dialog);

        const next = new DOMParser().parseFromString(screenHtml({
            title: 'Tasks',
            tab: 'more',
            body: '<p id="tasks-body">All tasks</p>',
        }), 'text/html');

        expect(applyMobileScreen(document, next)).toBe(true);
        expect(document.querySelector('dialog[open]')).toBeNull();
    });
});
