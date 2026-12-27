import { refreshBookingsList } from './bookings-list.js';
import { refreshInboxList } from './inbox-list.js';

const THRESHOLD_PX = 72;
const MAX_PULL_PX = 120;

/**
 * Pull-to-refresh for the `/m` shell.
 * Default: full page reload. Bookings/Inbox: soft re-fetch via `/m/data/*`.
 */
export function initPullToRefresh(root = document) {
    const indicator = root.querySelector('[data-mobile-ptr]');
    const label = root.querySelector('[data-mobile-ptr-label]');

    if (!(indicator instanceof HTMLElement)) {
        return;
    }

    let startY = 0;
    let pulling = false;
    let currentPull = 0;
    let refreshing = false;

    const setPull = (distance: number) => {
        currentPull = Math.min(MAX_PULL_PX, Math.max(0, distance));
        const ready = currentPull >= THRESHOLD_PX;

        indicator.style.setProperty('--mobile-ptr-pull', `${String(currentPull)}px`);
        indicator.dataset.ready = ready ? 'true' : 'false';
        indicator.hidden = currentPull <= 0 && !refreshing;

        if (label instanceof HTMLElement) {
            label.textContent = ready ? label.dataset.labelRelease ?? '' : label.dataset.labelPull ?? '';
        }
    };

    const reset = () => {
        pulling = false;
        startY = 0;
        refreshing = false;
        setPull(0);
        indicator.dataset.refreshing = 'false';
    };

    const beginRefreshing = () => {
        refreshing = true;
        indicator.hidden = false;
        indicator.dataset.refreshing = 'true';
        indicator.dataset.ready = 'true';
        indicator.style.setProperty('--mobile-ptr-pull', `${String(THRESHOLD_PX)}px`);

        if (label instanceof HTMLElement) {
            label.textContent = label.dataset.labelRefreshing ?? '';
        }
    };

    /** Keep the spinner up until the reloaded document replaces this one. */
    const reloadPage = (): Promise<never> => {
        window.location.reload();

        return new Promise(() => undefined);
    };

    const softRefresh = async () => {
        const mode = document.body.dataset.mobilePtrMode ?? 'reload';

        if (mode === 'offline') {
            document.dispatchEvent(new CustomEvent('mobile:offline-refresh'));

            return;
        }

        if (mode === 'bookings') {
            const listRoot = root.querySelector('[data-mobile-bookings]');

            if (listRoot instanceof HTMLElement) {
                await refreshBookingsList(listRoot);

                return;
            }
        }

        if (mode === 'inbox') {
            const listRoot = root.querySelector('[data-mobile-inbox]');

            if (listRoot instanceof HTMLElement) {
                await refreshInboxList(listRoot);

                return;
            }
        }

        await reloadPage();
    };

    const refresh = async () => {
        if (refreshing) {
            return;
        }

        beginRefreshing();

        try {
            await softRefresh();
            reset();
        } catch (error) {
            // Offline: reloading would only land on the fallback page; keep what is shown.
            if (!navigator.onLine || error instanceof TypeError) {
                reset();

                return;
            }

            window.location.reload();
        }
    };

    const atTop = () => (window.scrollY || document.documentElement.scrollTop || 0) <= 0;

    window.addEventListener(
        'touchstart',
        (event) => {
            if (refreshing || event.touches.length !== 1 || !atTop()) {
                pulling = false;

                return;
            }

            const touch = event.touches[0];

            if (touch === undefined) {
                pulling = false;

                return;
            }

            startY = touch.clientY;
            pulling = true;
        },
        { passive: true },
    );

    window.addEventListener(
        'touchmove',
        (event) => {
            if (!pulling || refreshing || event.touches.length !== 1) {
                return;
            }

            const touch = event.touches[0];

            if (touch === undefined) {
                return;
            }

            const delta = touch.clientY - startY;

            if (delta <= 0 || !atTop()) {
                setPull(0);

                return;
            }

            setPull(delta * 0.45);

            if (currentPull > 8) {
                event.preventDefault();
            }
        },
        { passive: false },
    );

    window.addEventListener(
        'touchend',
        () => {
            if (!pulling || refreshing) {
                return;
            }

            if (currentPull >= THRESHOLD_PX) {
                void refresh();

                return;
            }

            reset();
        },
        { passive: true },
    );

    window.addEventListener(
        'touchcancel',
        () => {
            if (!refreshing) {
                reset();
            }
        },
        { passive: true },
    );

    reset();
}
