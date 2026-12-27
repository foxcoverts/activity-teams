import { beforeEach, describe, expect, it } from 'vitest';
import { initRelatedBookings } from './related-bookings.js';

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
        const past = (document.querySelector('[data-mobile-past-booking]') as any);
        expect((past as any)!.hidden).toBe(true);

        (document.querySelector('[data-mobile-show-past]') as any).click();

        expect((past as any)!.hidden).toBe(false);
        expect((document.querySelector('[data-mobile-hide-past-label]') as any).hidden).toBe(false);
    });
});
