import { beforeEach, describe, expect, it } from 'vitest';
import { initTabBar, restoreTabs } from './tab-bar.js';

describe('tab bar', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <nav data-mobile-tab-bar>
                <a href="#home" data-mobile-tab data-selected="true" aria-current="page" id="home">Home</a>
                <a href="#bookings" data-mobile-tab data-selected="false" id="bookings"><span id="label">Bookings</span></a>
            </nav>`;
        initTabBar(document);
    });

    const selected = () => [...document.querySelectorAll('[data-selected="true"]')].map((tab) => tab.id);

    it('selects the tapped tab before the next page loads', () => {
        document.getElementById('label').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        expect(selected()).toEqual(['bookings']);
    });

    it('leaves the selection alone for modified clicks', () => {
        document.getElementById('bookings').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, metaKey: true }));

        expect(selected()).toEqual(['home']);
    });

    it('restores the current page tab', () => {
        document.getElementById('bookings').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        restoreTabs(document.querySelector('[data-mobile-tab-bar]'));

        expect(selected()).toEqual(['home']);
    });
});
