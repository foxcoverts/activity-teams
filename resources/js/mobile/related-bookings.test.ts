import { beforeEach, describe, expect, it } from 'vitest';
import { initRelatedBookings } from './related-bookings.js';
import { html } from './test-dom.js';

beforeEach(() => {
    document.body.innerHTML = `
        <details data-mobile-related-bookings open>
            <button type="button" data-mobile-show-past>
                <span data-mobile-show-past-label>Show past</span>
                <span data-mobile-hide-past-label hidden>Hide past</span>
            </button>
            <ul>
                <li>Upcoming</li>
                <li data-mobile-past-booking hidden>Past camp</li>
            </ul>
        </details>`;
    initRelatedBookings(document);
});

describe('initRelatedBookings', () => {
    it('reveals past rows without a second request', () => {
        const past = html(document.querySelector('[data-mobile-past-booking]'));
        expect(past.hidden).toBe(true);

        html(document.querySelector('[data-mobile-show-past]')).click();

        expect(past.hidden).toBe(false);
        expect(html(document.querySelector('[data-mobile-hide-past-label]')).hidden).toBe(false);
    });
});
