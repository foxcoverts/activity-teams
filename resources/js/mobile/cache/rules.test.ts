import { describe, expect, it } from 'vitest';
import {
    GRANT_MS,
    bookingInHorizon,
    contactState,
    grantActive,
    nextBoundary,
    personBoundaries,
    personOpenable,
    sectionWindow,
    withoutClosedSections,
} from './rules.js';

const at = (iso: string) => Date.parse(iso);

// Booking on Tue 10 Nov 2026 (Europe/London, GMT). Bounds as the server sends them.
const booking = { warm_from: '2026-11-09T00:00:00+00:00', retain_until: '2026-11-11T00:00:00+00:00' };
const phone = { visible_from: null, visible_until: '2026-11-11T00:00:00+00:00', value: '07000111222' };
const emergency = {
    visible_from: '2026-11-10T00:00:00+00:00',
    visible_until: '2026-11-11T00:00:00+00:00',
    on_file: true,
    name: 'Lee Contact',
    phone: '07111111222',
};

describe('bookingInHorizon', () => {
    it.each([
        ['2026-11-08T23:59:59Z', false],
        ['2026-11-09T00:00:00Z', true],
        ['2026-11-10T23:59:59Z', true],
        ['2026-11-11T00:00:00Z', false],
    ])('at %s is %s', (now, expected) => {
        expect(bookingInHorizon(booking, at(now))).toBe(expected);
    });

    it('compares instants, so the device timezone does not matter', () => {
        // 23:30 on the 10th in London is already the 11th on an Auckland phone: still in horizon.
        expect(bookingInHorizon(booking, at('2026-11-11T12:30:00+13:00'))).toBe(true);
        expect(bookingInHorizon(booking, at('2026-11-11T13:00:00+13:00'))).toBe(false);
    });

    it('fails closed on missing or inverted bounds', () => {
        expect(bookingInHorizon({}, at('2026-11-10T12:00:00Z'))).toBe(false);
        expect(bookingInHorizon({ warm_from: booking.retain_until, retain_until: booking.warm_from }, at('2026-11-10T12:00:00Z'))).toBe(false);
    });

    it('handles a clock change inside the horizon', () => {
        // BST ends 25 Oct 2026; the server sends offsets for each midnight.
        const dst = { warm_from: '2026-10-24T00:00:00+01:00', retain_until: '2026-10-26T00:00:00+00:00' };

        expect(bookingInHorizon(dst, at('2026-10-25T23:59:59Z'))).toBe(true);
        expect(bookingInHorizon(dst, at('2026-10-26T00:00:00Z'))).toBe(false);
        expect(bookingInHorizon(dst, at('2026-10-23T22:59:59Z'))).toBe(false);
        expect(bookingInHorizon(dst, at('2026-10-23T23:00:00Z'))).toBe(true);
    });
});

describe('sectionWindow', () => {
    it.each([
        ['2026-11-09T23:59:59Z', 'before'],
        ['2026-11-10T00:00:00Z', 'open'],
        ['2026-11-10T23:59:59Z', 'open'],
        ['2026-11-11T00:00:00Z', 'after'],
    ])('emergency at %s is %s', (now, expected) => {
        expect(sectionWindow(emergency, at(now))).toBe(expected);
    });

    it('has no lower bound for phone', () => {
        expect(sectionWindow(phone, at('2026-11-09T20:00:00Z'))).toBe('open');
    });

    it('treats malformed metadata as invalid', () => {
        expect(sectionWindow(null, 0)).toBe('invalid');
        expect(sectionWindow({ visible_from: null, visible_until: 'nope' }, 0)).toBe('invalid');
        expect(sectionWindow({ visible_from: 'nope', visible_until: emergency.visible_until }, 0)).toBe('invalid');
    });
});

describe('grantActive', () => {
    const grant = { granted_at: at('2026-11-10T10:00:00Z'), expires_at: at('2026-11-10T10:30:00Z') };

    it('lasts exactly 30 minutes', () => {
        expect(grantActive(grant, grant.granted_at)).toBe(true);
        expect(grantActive(grant, grant.granted_at + GRANT_MS - 1)).toBe(true);
        expect(grantActive(grant, grant.granted_at + GRANT_MS)).toBe(false);
    });

    it('rejects a grant from the future (clock moved back)', () => {
        expect(grantActive(grant, grant.granted_at - 1)).toBe(false);
    });
});

describe('contactState', () => {
    const grant = { granted_at: at('2026-11-10T08:00:00Z'), expires_at: at('2026-11-10T08:30:00Z') };

    it('locks before the window even with a valid grant', () => {
        const earlyGrant = { granted_at: at('2026-11-09T23:50:00Z'), expires_at: at('2026-11-10T00:20:00Z') };

        expect(contactState(emergency, earlyGrant, at('2026-11-09T23:55:00Z'))).toEqual({
            state: 'locked',
            opensAt: at('2026-11-10T00:00:00Z'),
        });
    });

    it('asks for the acknowledgement inside the window without a grant', () => {
        expect(contactState(emergency, null, at('2026-11-10T08:00:00Z'))).toEqual({ state: 'gate' });
    });

    it('reveals inside the window with an active grant, then gates again', () => {
        expect(contactState(emergency, grant, at('2026-11-10T08:29:59Z'))).toEqual({ state: 'reveal' });
        expect(contactState(emergency, grant, at('2026-11-10T08:30:00Z'))).toEqual({ state: 'gate' });
    });

    it('is unavailable once the window ends, whatever the grant', () => {
        const lateGrant = { granted_at: at('2026-11-10T23:50:00Z'), expires_at: at('2026-11-11T00:20:00Z') };

        expect(contactState(emergency, lateGrant, at('2026-11-11T00:00:00Z'))).toEqual({ state: 'unavailable' });
    });
});

describe('personOpenable', () => {
    const base = { retain_until: booking.retain_until, qualifications: null, keys: null };

    it('is closed tonight for an emergency-only person and opens at midnight', () => {
        const person = { ...base, contact: { phone: null, emergency } };

        expect(personOpenable(person, at('2026-11-09T20:00:00Z'))).toBe(false);
        expect(personOpenable(person, at('2026-11-10T00:00:00Z'))).toBe(true);
    });

    it('opens for quals or keys regardless of contact windows', () => {
        expect(personOpenable({ ...base, qualifications: { relevant: [], other: [] }, contact: {} }, at('2026-11-09T20:00:00Z'))).toBe(true);
    });

    it('closes when the snapshot expires', () => {
        expect(personOpenable({ ...base, contact: { phone } }, at('2026-11-11T00:00:00Z'))).toBe(false);
    });
});

describe('withoutClosedSections', () => {
    it('purges values once a section closes', () => {
        const person = { contact: { phone, emergency } };
        const { person: stripped, changed } = withoutClosedSections(person, at('2026-11-11T00:00:00Z'));

        expect(changed).toBe(true);
        expect(stripped.contact.phone).toBeNull();
        expect(stripped.contact.emergency).toBeNull();
    });

    it('keeps sections that have not opened yet', () => {
        const { changed } = withoutClosedSections({ contact: { emergency } }, at('2026-11-09T20:00:00Z'));

        expect(changed).toBe(false);
    });
});

describe('nextBoundary', () => {
    it('finds the next opening, closing or grant expiry', () => {
        const person = { retain_until: booking.retain_until, contact: { phone, emergency } };
        const grant = { granted_at: at('2026-11-10T08:00:00Z'), expires_at: at('2026-11-10T08:30:00Z') };

        expect(nextBoundary(personBoundaries(person, []), at('2026-11-09T20:00:00Z'))).toBe(at('2026-11-10T00:00:00Z'));
        expect(nextBoundary(personBoundaries(person, [grant]), at('2026-11-10T08:10:00Z'))).toBe(at('2026-11-10T08:30:00Z'));
        expect(nextBoundary(personBoundaries(person, []), at('2026-11-11T00:00:00Z'))).toBeNull();
    });
});
