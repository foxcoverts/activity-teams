/**
 * Move the tab bar selection to the tapped tab straight away, so a slow navigation
 * still feels like the switch has happened.
 *
 * @param {Element} bar
 * @param {Element} selected
 */
export function selectTab(bar, selected) {
    bar.querySelectorAll('[data-mobile-tab]').forEach((tab) => {
        tab.setAttribute('data-selected', tab === selected ? 'true' : 'false');
    });
}

/**
 * Put the selection back on the server's current tab (after Back restores a cached page).
 *
 * @param {Element} bar
 */
export function restoreTabs(bar) {
    bar.querySelectorAll('[data-mobile-tab]').forEach((tab) => {
        tab.setAttribute('data-selected', tab.getAttribute('aria-current') === 'page' ? 'true' : 'false');
    });
}

/**
 * @param {Document} doc
 */
export function initTabBar(doc = document) {
    const bar = doc.querySelector('[data-mobile-tab-bar]');

    if (!bar) {
        return;
    }

    bar.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const tab = event.target instanceof Element ? event.target.closest('[data-mobile-tab]') : null;

        if (tab) {
            selectTab(bar, tab);
        }
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            restoreTabs(bar);
        }
    });
}
