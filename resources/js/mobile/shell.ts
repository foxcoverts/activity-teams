import { initAppearance } from './appearance.js';
import { initComments } from './comments.js';
import { initConnectivity } from './connectivity.js';
import { syncDebriefFormState } from './debrief-form.js';
import { initDirections } from './directions.js';
import { initRelatedBookings } from './related-bookings.js';
import { initMobileNavigation } from './navigate.js';
import { bootOffline } from './offline/app.js';
import { initPullToRefresh } from './pull-to-refresh.js';
import { initShare } from './share.js';
import { initSelect } from './select.js';
import { initSheets } from './sheet.js';
import { initTabBar } from './tab-bar.js';
import { initToasts } from './toast.js';

const NAV_KEY = 'mobile.nav';

initAppearance();
initComments();
initDirections();
initRelatedBookings();
initShare();
initSheets();
initSelect();
syncDebriefFormState();
initPullToRefresh();
initTabBar();
initMobileNavigation();
initToasts();

if (document.body.hasAttribute('data-mobile-offline-shell')) {
    void bootOffline();
} else {
    void initConnectivity();
}

/**
 * Record whether the next /m navigation is a tab change, push, or back
 * so cross-document view transitions can pick a direction when supported.
 */
document.addEventListener(
    'click',
    (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target instanceof Element ? event.target.closest('a[data-mobile-nav]') : null;

        if (!(link instanceof HTMLAnchorElement) || link.target === '_blank' || link.hasAttribute('download')) {
            return;
        }

        try {
            sessionStorage.setItem(NAV_KEY, link.dataset.mobileNav ?? 'tab');
        } catch {
            // Private mode / blocked storage — transitions still crossfade.
        }
    },
    true,
);

function applyNavType(viewTransition: ViewTransition) {
    if (!('types' in viewTransition)) {
        return;
    }

    let type = 'tab';

    try {
        type = sessionStorage.getItem(NAV_KEY) ?? 'tab';
    } catch {
        // ignore
    }

    viewTransition.types.add(type);
}

window.addEventListener('pageswap', (event) => {
    if (event.viewTransition) {
        applyNavType(event.viewTransition);
    }
});

window.addEventListener('pagereveal', (event) => {
    if (!event.viewTransition) {
        return;
    }

    applyNavType(event.viewTransition);

    try {
        sessionStorage.removeItem(NAV_KEY);
    } catch {
        // ignore
    }
});
