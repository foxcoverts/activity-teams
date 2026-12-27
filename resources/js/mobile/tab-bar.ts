/**
 * Move the tab bar selection to the tapped tab straight away, so a slow navigation
 * still feels like the switch has happened.
 */
export function selectTab(bar: Element, selected: Element) {
    bar.querySelectorAll('[data-mobile-tab]').forEach((tab) => {
        tab.setAttribute('data-selected', tab === selected ? 'true' : 'false');
    });
}

/** Put the selection back on the server's current tab (after Back restores a cached page). */
export function restoreTabs(bar: Element) {
    bar.querySelectorAll('[data-mobile-tab]').forEach((tab) => {
        tab.setAttribute('data-selected', tab.getAttribute('aria-current') === 'page' ? 'true' : 'false');
    });
}

export function inboxUnreadCount(bar: Element): number {
    const badge = bar.querySelector('[data-mobile-inbox-badge]');

    return badge instanceof HTMLElement ? Number(badge.dataset.count ?? 0) : 0;
}

export function setInboxUnread(bar: Element, count: number, label: string | null = null) {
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

export function syncInboxUnread(bar: Element, nextBar: Element) {
    const nextTab = nextBar.querySelector('[data-mobile-inbox-tab]');
    const label = nextTab instanceof HTMLElement ? nextTab.getAttribute('aria-label') : null;

    setInboxUnread(bar, inboxUnreadCount(nextBar), label);
}

export function initTabBar(doc: Document = document) {
    const bar = doc.querySelector('[data-mobile-tab-bar]');

    if (!bar) {
        return;
    }

    bar.addEventListener('click', (event) => {
        if (!(event instanceof MouseEvent) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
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
