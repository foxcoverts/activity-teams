import { getAppearance, syncAppearanceControls } from './appearance.js';
import { refreshConnectivityChrome, setOfflineState } from './connectivity.js';
import { selectTab } from './tab-bar.js';

const NAV_KEY = 'mobile.nav';
const STATE_KEY = 'mobileNav';
const TRANSITION_TIMEOUT_MS = 1000;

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
    }

    syncAppearanceControls(getAppearance());
    setOfflineState(from, from.defaultView?.navigator.onLine === false);
    openHashedPersonPanels(from);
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

    const fallback = (url) => {
        inflight = null;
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
        inflight?.abort();
        inflight = new AbortController();

        if (history === 'push' && !pending) {
            win.history.replaceState({ ...win.history.state, [STATE_KEY]: true, scroll: win.scrollY }, '', currentHref());
        }

        rememberNavType(doc, type);
        showPending(doc);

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

        let response;

        try {
            response = await fetchImpl(destination.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'follow',
                signal: inflight.signal,
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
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

        const finalUrl = response.url || destination.href;

        if (!response.ok || !isMobileAppUrl(finalUrl, win.location.origin)) {
            fallback(finalUrl);

            return;
        }

        const html = await response.text();

        if (id !== visitId) {
            return;
        }

        const next = new DOMParser().parseFromString(html, 'text/html');

        if (next.body?.hasAttribute('data-mobile-offline-shell') || !next.querySelector('main.mobile-main')) {
            fallback(finalUrl);

            return;
        }

        const apply = () => {
            if (!applyMobileScreen(doc, next)) {
                fallback(finalUrl);

                return false;
            }

            if (history === 'push') {
                win.history.pushState({ [STATE_KEY]: true, scroll: 0 }, '', finalUrl);
            } else if (history === 'replace') {
                win.history.replaceState({ [STATE_KEY]: true, scroll: 0 }, '', finalUrl);
            }

            win.scrollTo(0, scrollTo);
            inflight = null;
            hideProgress(doc);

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

    win.addEventListener('popstate', (event) => {
        if (!isMobileAppUrl(win.location.href, win.location.origin)) {
            return;
        }

        const scroll = Number(event.state?.scroll);
        void visit(win.location.href, { type: 'back', history: 'none', scrollTo: Number.isFinite(scroll) ? scroll : 0 });
    }, { signal: listeners.signal });

    openHashedPersonPanels(doc);
}
