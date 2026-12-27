import { beforeEach, describe, expect, it } from 'vitest';
import { initTabBar, restoreTabs, setInboxUnread, syncInboxUnread } from './tab-bar.js';

describe('tab bar', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <nav data-mobile-tab-bar>
                <a href="#home" data-mobile-tab data-selected="true" aria-current="page" id="home">Home</a>
                <a href="#bookings" data-mobile-tab data-selected="false" id="bookings"><span id="label">Bookings</span></a>
                <a href="#inbox" data-mobile-tab data-mobile-inbox-tab data-selected="false" id="inbox">
                    Inbox
                    <span data-mobile-inbox-badge data-count="0" hidden></span>
                </a>
            </nav>`;
        initTabBar(document);
    });

    const selected = () => [...(document.querySelectorAll('[data-selected="true"]') as any)].map((tab) => tab.id);

    it('selects the tapped tab before the next page loads', () => {
        (document.getElementById('label') as any).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        expect(selected()).toEqual(['bookings']);
    });

    it('leaves the selection alone for modified clicks', () => {
        (document.getElementById('bookings') as any).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, metaKey: true }));

        expect(selected()).toEqual(['home']);
    });

    it('restores the current page tab', () => {
        (document.getElementById('bookings') as any).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        restoreTabs((document.querySelector('[data-mobile-tab-bar]') as any));

        expect(selected()).toEqual(['home']);
    });

    it('shows the unread count on the inbox tab', () => {
        const bar = (document.querySelector('[data-mobile-tab-bar]') as any);

        setInboxUnread(bar!, 2, 'Inbox (2 unread notifications)');

        expect((document.querySelector('[data-mobile-inbox-badge]') as any)?.hidden).toBe(false);
        expect((document.querySelector('[data-mobile-inbox-badge]') as any)?.textContent).toBe('2');
        expect((document.getElementById('inbox') as any)?.getAttribute('aria-label')).toBe('Inbox (2 unread notifications)');
    });

    it('copies the unread badge from the next screen', () => {
        const bar = (document.querySelector('[data-mobile-tab-bar]') as any);
        const next = document.createElement('nav');
        next.innerHTML = `
            <a data-mobile-inbox-tab aria-label="Inbox (1 unread notification)">
                <span data-mobile-inbox-badge data-count="1">1</span>
            </a>`;

        syncInboxUnread(bar!, next);

        expect((document.querySelector('[data-mobile-inbox-badge]') as any)?.dataset.count).toBe('1');
        expect((document.getElementById('inbox') as any)?.getAttribute('aria-label')).toBe('Inbox (1 unread notification)');
    });
});
