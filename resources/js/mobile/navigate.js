import { getAppearance, syncAppearanceControls } from './appearance.js';
import { syncComments } from './comments.js';
import { initRelatedBookings } from './related-bookings.js';
import { syncSelects } from './select.js';
import { closeOpenSheets } from './sheet.js';
import { refreshConnectivityChrome, setOfflineState } from './connectivity.js';
import { syncDirectionsControls } from './directions.js';
import { inboxUnreadCount, selectTab, setInboxUnread, syncInboxUnread } from './tab-bar.js';
import { showFlashes } from './toast.js';

const NAV_KEY = 'mobile.nav';
const STATE_KEY = 'mobileNav';
const TRANSITION_TIMEOUT_MS = 1000;
const PENDING_DELAY_MS = 150;
const MENU_PREFETCH_TTL_MS = 5 * 60 * 1000;
const INTENT_PREFETCH_TTL_MS = 10 * 1000;

/**
 * @typedef {{ ok: boolean, url: string, html: string }} FetchedScreen
 * @typedef {{ screen: Promise<FetchedScreen>, expires: number, kind: 'menu' | 'intent', controller: AbortController }} PrefetchEntry
 */

/** @type {AbortController | null} */
let activeNavigation = null;

/**
 * @param {string} url
 * @param {string} [origin]
 */
export function isMobileAppUrl(url, origin = globalThis.location?.origin ?? 'http://localhost') {
    let parsed;

    try {
        parsed = new URL(url, origin);
    } catch {
        return false;
    }

    if (parsed.origin !== origin) {
        return false;
    }

    const path = parsed.pathname.replace(/\/+$/, '') || '/';

    if (path !== '/m' && !path.startsWith('/m/')) {
        return false;
    }

    return path !== '/m/full-site'
        && path !== '/m/offline'
        && !path.startsWith('/m/data')
        && !path.startsWith('/m/api');
}

/**
 * @param {HTMLAnchorElement} link
 * @returns {'tab' | 'push' | 'back'}
 */
export function navTypeFor(link) {
    const explicit = link.dataset.mobileNav;

    if (explicit === 'tab' || explicit === 'push' || explicit === 'back') {
        return explicit;
    }

    if (link.hasAttribute('data-mobile-back')) {
        return 'back';
    }

    if (link.hasAttribute('data-mobile-tab')) {
        return 'tab';
    }

    return 'push';
}

/**
 * @param {MouseEvent} event
 * @param {Element} link
 */
export function shouldHandleClick(event, link) {
    if (!(link instanceof HTMLAnchorElement)) {
        return false;
    }

    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return false;
    }

    if (link.target === '_blank' || link.hasAttribute('download')) {
        return false;
    }

    const href = link.getAttribute('href');

    if (!href || href.startsWith('#') || href.startsWith('tel:') || href.startsWith('mailto:')) {
        return false;
    }

    return isMobileAppUrl(link.href);
}

/**
 * @param {Document} doc
 */
export function openHashedPersonPanels(doc = document) {
    const id = (doc.defaultView ?? window).location.hash.slice(1);

    if (id !== 'phone' && id !== 'emergency') {
        return;
    }

    const panel = doc.getElementById(id);

    if (panel instanceof HTMLDetailsElement) {
        panel.open = true;
    }
}

/**
 * @param {Document} from
 * @param {Document} to
 */
export function applyMobileScreen(from, to) {
    const header = from.querySelector('header.mobile-header');
    const nextHeader = to.querySelector('header.mobile-header');
    const main = from.querySelector('main.mobile-main');
    const nextMain = to.querySelector('main.mobile-main');
    const bar = from.querySelector('[data-mobile-tab-bar]');
    const nextBar = to.querySelector('[data-mobile-tab-bar]');

    if (!(header instanceof HTMLElement) || !(nextHeader instanceof HTMLElement) || !(main instanceof HTMLElement) || !(nextMain instanceof HTMLElement)) {
        return false;
    }

    closeOpenSheets(from);
    from.title = to.title;
    header.innerHTML = nextHeader.innerHTML;
    main.innerHTML = nextMain.innerHTML;
    from.body.dataset.mobilePtrMode = to.body.dataset.mobilePtrMode ?? 'reload';

    if (to.body.dataset.mobileViewer) {
        from.body.dataset.mobileViewer = to.body.dataset.mobileViewer;
    } else {
        delete from.body.dataset.mobileViewer;
    }

    if (bar && nextBar) {
        const current = [...nextBar.querySelectorAll('[data-mobile-tab]')];

        bar.querySelectorAll('[data-mobile-tab]').forEach((tab, index) => {
            const source = current[index];

            if (!(tab instanceof HTMLElement) || !(source instanceof HTMLElement)) {
                return;
            }

            tab.setAttribute('data-selected', source.getAttribute('data-selected') ?? 'false');

            if (source.getAttribute('aria-current') === 'page') {
                tab.setAttribute('aria-current', 'page');
            } else {
                tab.removeAttribute('aria-current');
            }
        });

        syncInboxUnread(bar, nextBar);
    }

    syncAppearanceControls(getAppearance());
    syncDirectionsControls(from);
    setOfflineState(from, from.defaultView?.navigator.onLine === false);
    openHashedPersonPanels(from);
    syncComments(from);
    initRelatedBookings(from);
    syncSelects(from);
    void refreshConnectivityChrome();

    return true;
}

/**
 * @param {Document} doc
 */
function showPending(doc) {
    const progress = doc.querySelector('[data-mobile-nav-progress]');
    const main = doc.querySelector('main.mobile-main');
    const template = doc.querySelector('template[data-mobile-nav-loading]');

    if (progress instanceof HTMLElement) {
        progress.hidden = false;
    }

    if (main instanceof HTMLElement) {
        main.setAttribute('aria-busy', 'true');

        if (template instanceof HTMLTemplateElement) {
            main.replaceChildren(template.content.cloneNode(true));
        }
    }
}

/**
 * @param {Document} doc
 */
function hideProgress(doc) {
    const progress = doc.querySelector('[data-mobile-nav-progress]');
    const main = doc.querySelector('main.mobile-main');

    if (progress instanceof HTMLElement) {
        progress.hidden = true;
    }

    if (main instanceof HTMLElement) {
        main.removeAttribute('aria-busy');
    }
}

/**
 * @param {Document} doc
 * @param {'tab' | 'push' | 'back'} type
 */
function rememberNavType(doc, type) {
    try {
        doc.defaultView?.sessionStorage.setItem(NAV_KEY, type);
    } catch {
        // Private mode / blocked storage — transitions still crossfade.
    }
}

/**
 * In-place `/m` navigation: keep the shell mounted, swap header and main, and
 * fall back to a full document load when the response cannot be shown in place.
 *
 * @param {{
 *   doc?: Document,
 *   win?: Window,
 *   fetchImpl?: typeof fetch,
 *   assign?: (url: string) => void,
 * }} [options]
 */
export function initMobileNavigation({
    doc = document,
    win = window,
    fetchImpl = (...args) => globalThis.fetch(...args),
    assign = (url) => {
        win.location.assign(url);
    },
} = {}) {
    if (doc.body.hasAttribute('data-mobile-offline-shell')) {
        return;
    }

    if (!doc.querySelector('main.mobile-main') || !doc.querySelector('header.mobile-header')) {
        return;
    }

    activeNavigation?.abort();
    const listeners = new AbortController();
    activeNavigation = listeners;
    let visitId = 0;
    /** @type {AbortController | null} */
    let inflight = null;

    const currentHref = () => win.location.href;

    /** @type {Map<string, PrefetchEntry>} */
    const prefetched = new Map();
    let prefetchViewer = doc.body.dataset.mobileViewer ?? '';

    const prefetchKey = (url) => {
        const parsed = new URL(url, win.location.origin);

        return parsed.pathname + parsed.search;
    };

    /**
     * @param {string} href
     * @param {AbortSignal} signal
     * @returns {Promise<FetchedScreen>}
     */
    const requestScreen = async (href, signal) => {
        const response = await fetchImpl(href, {
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'follow',
            signal,
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        return {
            ok: response.ok,
            url: response.url || href,
            html: response.ok ? await response.text() : '',
        };
    };

    /**
     * @param {string} href
     * @returns {PrefetchEntry | null}
     */
    const freshPrefetch = (href) => {
        const key = prefetchKey(href);
        const entry = prefetched.get(key);

        if (entry && entry.expires <= Date.now()) {
            prefetched.delete(key);

            return null;
        }

        return entry ?? null;
    };

    /**
     * Fetch a screen ahead of the tap. Authenticated HTML only ever lives in this page's memory.
     *
     * @param {string} href
     * @param {'menu' | 'intent'} kind
     */
    const prefetch = (href, kind) => {
        if (!isMobileAppUrl(href, win.location.origin) || freshPrefetch(href)) {
            return;
        }

        const key = prefetchKey(href);
        const controller = new AbortController();
        /** @type {PrefetchEntry} */
        const entry = {
            screen: requestScreen(href, controller.signal),
            expires: Date.now() + (kind === 'menu' ? MENU_PREFETCH_TTL_MS : INTENT_PREFETCH_TTL_MS),
            kind,
            controller,
        };
        const forget = () => {
            if (prefetched.get(key) === entry) {
                prefetched.delete(key);
            }
        };

        prefetched.set(key, entry);
        entry.screen.then((screen) => {
            if (!screen.ok) {
                forget();
            }
        }, forget);
    };

    const forgetPrefetchesForOtherViewer = () => {
        const viewer = doc.body.dataset.mobileViewer ?? '';

        if (viewer === prefetchViewer) {
            return;
        }

        prefetched.forEach((entry) => entry.controller.abort());
        prefetched.clear();
        prefetchViewer = viewer;
    };

    const forgetMenuPrefetches = () => {
        prefetched.forEach((entry, key) => {
            if (entry.kind === 'menu') {
                entry.controller.abort();
                prefetched.delete(key);
            }
        });
    };

    const prefetchMenus = () => {
        const connection = /** @type {{ saveData?: boolean } | undefined} */ (win.navigator.connection);

        if (win.navigator.onLine === false || connection?.saveData) {
            return;
        }

        const run = () => {
            doc.querySelectorAll('a[href][data-mobile-prefetch="menu"]').forEach((link) => {
                if (link instanceof HTMLAnchorElement) {
                    prefetch(link.href, 'menu');
                }
            });
        };

        if (typeof win.requestIdleCallback === 'function') {
            win.requestIdleCallback(run, { timeout: 2000 });
        } else {
            win.setTimeout(run, 200);
        }
    };

    /** @type {number | undefined} */
    let pendingTimer;

    const clearPending = () => {
        win.clearTimeout(pendingTimer);
        pendingTimer = undefined;
    };

    const fallback = (url) => {
        inflight = null;
        clearPending();
        hideProgress(doc);
        assign(url);
    };

    /**
     * @param {string} url
     * @param {{ type?: 'tab' | 'push' | 'back', history?: 'push' | 'replace' | 'none', scrollTo?: number }} [visit]
     */
    const visit = async (url, { type = 'push', history = 'push', scrollTo = 0 } = {}) => {
        const id = ++visitId;
        const pending = inflight !== null;
        const fromPath = new URL(currentHref()).pathname;
        const previousScroll = win.scrollY;
        inflight?.abort();
        inflight = new AbortController();

        if (history === 'push' && !pending) {
            win.history.replaceState({ ...win.history.state, [STATE_KEY]: true, scroll: previousScroll }, '', currentHref());
        }

        rememberNavType(doc, type);
        clearPending();
        pendingTimer = win.setTimeout(() => {
            if (id === visitId) {
                showPending(doc);
            }
        }, PENDING_DELAY_MS);

        const bar = doc.querySelector('[data-mobile-tab-bar]');
        const destination = new URL(url, win.location.origin);

        if (bar && type === 'tab') {
            const tab = [...bar.querySelectorAll('[data-mobile-tab]')].find((node) => {
                return node instanceof HTMLAnchorElement && new URL(node.href).pathname === destination.pathname;
            });

            if (tab) {
                selectTab(bar, tab);
            }
        }

        const early = freshPrefetch(destination.href);
        const signal = inflight.signal;

        if (early?.kind === 'intent') {
            prefetched.delete(prefetchKey(destination.href));
        }

        const load = async () => {
            if (early) {
                try {
                    return await early.screen;
                } catch {
                    // A cancelled or failed prefetch falls through to a live request.
                }
            }

            return requestScreen(destination.href, signal);
        };

        let screen;

        try {
            screen = await load();
        } catch (error) {
            if (id !== visitId || (error instanceof DOMException && error.name === 'AbortError')) {
                return;
            }

            fallback(destination.href);

            return;
        }

        if (id !== visitId) {
            return;
        }

        const finalUrl = screen.url;

        if (!screen.ok || !isMobileAppUrl(finalUrl, win.location.origin)) {
            fallback(finalUrl);

            return;
        }

        const next = new DOMParser().parseFromString(screen.html, 'text/html');

        if (next.body?.hasAttribute('data-mobile-offline-shell') || !next.querySelector('main.mobile-main')) {
            fallback(finalUrl);

            return;
        }

        clearPending();

        const apply = () => {
            const previousUnread = bar ? inboxUnreadCount(bar) : 0;

            if (!applyMobileScreen(doc, next)) {
                fallback(finalUrl);

                return false;
            }

            if (bar && inboxUnreadCount(bar) !== previousUnread) {
                forgetMenuPrefetches();
            }

            if (history === 'push') {
                win.history.pushState({ [STATE_KEY]: true, scroll: 0 }, '', finalUrl);
            } else if (history === 'replace') {
                win.history.replaceState({ [STATE_KEY]: true, scroll: 0 }, '', finalUrl);
            }

            const sameScreen = new URL(finalUrl, win.location.origin).pathname === fromPath;
            const nextScroll = history === 'none'
                ? scrollTo
                : (sameScreen ? previousScroll : scrollTo);

            win.scrollTo(0, nextScroll);
            syncComments(doc);
            initRelatedBookings(doc);
            syncSelects(doc);
            inflight = null;
            clearPending();
            hideProgress(doc);
            forgetPrefetchesForOtherViewer();
            prefetchMenus();

            return true;
        };

        const reduceMotion = win.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        const start = doc.startViewTransition?.bind(doc);

        if (typeof start === 'function' && !reduceMotion) {
            let applied = false;
            const transition = start(() => {
                applied = true;
                apply();
            });

            try {
                transition.types?.add(type);
            } catch {
                // Older view-transition implementations ignore types.
            }

            // The update callback waits for a rendered frame, so a paused renderer would leave Loading up forever.
            const watchdog = win.setTimeout(() => {
                if (!applied) {
                    transition.skipTransition?.();
                }
            }, TRANSITION_TIMEOUT_MS);

            try {
                await transition.finished;
            } catch {
                // A skipped transition still leaves the swapped screen in place.
            } finally {
                win.clearTimeout(watchdog);
            }
        } else {
            apply();
        }

        if (id === visitId) {
            void showFlashes(doc);
        }
    };

    if (!win.history.state?.[STATE_KEY]) {
        win.history.replaceState({ [STATE_KEY]: true, scroll: win.scrollY }, '', currentHref());
    }

    doc.addEventListener(
        'click',
        (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

            if (!(link instanceof HTMLAnchorElement) || !shouldHandleClick(event, link)) {
                return;
            }

            event.preventDefault();
            void visit(link.href, { type: navTypeFor(link), history: 'push' });
        },
        { capture: true, signal: listeners.signal },
    );

    doc.addEventListener(
        'pointerdown',
        (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

            if (!(link instanceof HTMLAnchorElement) || link.dataset.mobilePrefetch === 'never' || !shouldHandleClick(event, link)) {
                return;
            }

            prefetch(link.href, 'intent');
        },
        { capture: true, passive: true, signal: listeners.signal },
    );

    doc.addEventListener(
        'pointercancel',
        () => {
            prefetched.forEach((entry, key) => {
                if (entry.kind === 'intent') {
                    entry.controller.abort();
                    prefetched.delete(key);
                }
            });
        },
        { capture: true, passive: true, signal: listeners.signal },
    );

    doc.addEventListener('mobile:inbox-unread', (event) => {
        const bar = doc.querySelector('[data-mobile-tab-bar]');
        const detail = event instanceof CustomEvent ? event.detail : null;
        const count = Number(detail?.count ?? 0);
        const previous = bar ? inboxUnreadCount(bar) : 0;

        if (bar) {
            const label = typeof detail?.label === 'string' ? detail.label : null;
            setInboxUnread(bar, count, label);
        }

        if (count !== previous) {
            forgetMenuPrefetches();
            prefetchMenus();
        }
    }, { signal: listeners.signal });

    win.addEventListener('popstate', (event) => {
        if (!isMobileAppUrl(win.location.href, win.location.origin)) {
            return;
        }

        const scroll = Number(event.state?.scroll);
        void visit(win.location.href, { type: 'back', history: 'none', scrollTo: Number.isFinite(scroll) ? scroll : 0 });
    }, { signal: listeners.signal });

    openHashedPersonPanels(doc);
    syncComments(doc);
    initRelatedBookings(doc);
    syncSelects(doc);
    prefetchMenus();
}
