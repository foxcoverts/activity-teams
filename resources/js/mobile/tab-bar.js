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
 * @param {Element} bar
 * @returns {number}
 */
export function inboxUnreadCount(bar) {
    const badge = bar.querySelector('[data-mobile-inbox-badge]');

    return badge instanceof HTMLElement ? Number(badge.dataset.count ?? 0) : 0;
}

/**
 * @param {Element} bar
 * @param {number} count
 * @param {string | null} [label]
 */
export function setInboxUnread(bar, count, label = null) {
    const badge = bar.querySelector('[data-mobile-inbox-badge]');
    const tab = bar.querySelector('[data-mobile-inbox-tab]');

    if (!(badge instanceof HTMLElement) || !(tab instanceof HTMLElement)) {
        return;
    }

    const unread = Number.isFinite(count) && count > 0 ? Math.floor(count) : 0;

    badge.dataset.count = String(unread);
    badge.hidden = unread === 0;
    badge.textContent = unread > 0 ? String(unread) : '';

    if (unread > 0 && typeof label === 'string' && label !== '') {
        tab.setAttribute('aria-label', label);
    } else {
        tab.removeAttribute('aria-label');
    }
}

/**
 * @param {Element} bar
 * @param {Element} nextBar
 */
export function syncInboxUnread(bar, nextBar) {
    const nextTab = nextBar.querySelector('[data-mobile-inbox-tab]');
    const label = nextTab instanceof HTMLElement ? nextTab.getAttribute('aria-label') : null;

    setInboxUnread(bar, inboxUnreadCount(nextBar), label);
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
