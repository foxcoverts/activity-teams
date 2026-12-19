/**
 * Pure offline decisions for the `/m` cache. Every bound is a server-computed instant
 * (booking timezone already applied), so these only compare milliseconds and never depend
 * on the device timezone.
 */

export const GRANT_MS = 30 * 60 * 1000;

export const SECTIONS = /** @type {const} */ ({
    phone: 'contact_details',
    emergency: 'emergency_contact',
});

/**
 * @param {unknown} value
 * @returns {number} epoch ms, or NaN when missing or unparseable
 */
export function instant(value) {
    if (typeof value !== 'string' || value === '') {
        return Number.NaN;
    }

    return Date.parse(value);
}

/**
 * Today-and-tomorrow horizon: `warm_from` ≤ now < `retain_until`. Fails closed.
 *
 * @param {{ warm_from?: unknown, retain_until?: unknown }} row
 * @param {number} now
 */
export function bookingInHorizon(row, now) {
    const from = instant(row?.warm_from);
    const until = instant(row?.retain_until);

    return Number.isFinite(from) && Number.isFinite(until) && from < until && from <= now && now < until;
}

/**
 * @template {{ warm_from?: unknown, retain_until?: unknown }} T
 * @param {T[]} rows
 * @param {number} now
 * @returns {T[]}
 */
export function filterAgenda(rows, now) {
    return (Array.isArray(rows) ? rows : []).filter((row) => bookingInHorizon(row, now));
}

/**
 * @param {{ visible_from?: unknown, visible_until?: unknown } | null | undefined} section
 * @param {number} now
 * @returns {'before' | 'open' | 'after' | 'invalid'}
 */
export function sectionWindow(section, now) {
    if (!section || typeof section !== 'object') {
        return 'invalid';
    }

    const until = instant(section.visible_until);
    const from = section.visible_from === null || section.visible_from === undefined
        ? Number.NEGATIVE_INFINITY
        : instant(section.visible_from);

    if (!Number.isFinite(until) || Number.isNaN(from) || from >= until) {
        return 'invalid';
    }

    if (now < from) {
        return 'before';
    }

    return now < until ? 'open' : 'after';
}

/**
 * A local US-58 grant: 0 ≤ age < 30 minutes, and before its recorded expiry.
 *
 * @param {{ granted_at?: number, expires_at?: number } | null | undefined} grant
 * @param {number} now
 */
export function grantActive(grant, now) {
    if (!grant || !Number.isFinite(grant.granted_at) || !Number.isFinite(grant.expires_at)) {
        return false;
    }

    const age = now - grant.granted_at;

    return age >= 0 && age < GRANT_MS && now < grant.expires_at;
}

/**
 * What a contact section may show right now. The booking window is checked before the
 * grant, so an acknowledgement (from this or another booking) never opens a closed window.
 *
 * @param {{ visible_from?: unknown, visible_until?: unknown } | null | undefined} section
 * @param {{ granted_at?: number, expires_at?: number } | null | undefined} grant
 * @param {number} now
 * @returns {{ state: 'unavailable' } | { state: 'locked', opensAt: number } | { state: 'gate' } | { state: 'reveal' }}
 */
export function contactState(section, grant, now) {
    const window = sectionWindow(section, now);

    if (window === 'before') {
        return { state: 'locked', opensAt: instant(section?.visible_from) };
    }

    if (window !== 'open') {
        return { state: 'unavailable' };
    }

    return grantActive(grant, now) ? { state: 'reveal' } : { state: 'gate' };
}

/**
 * @param {{ retain_until?: unknown } | null | undefined} record
 * @param {number} now
 */
export function snapshotExpired(record, now) {
    const until = instant(record?.retain_until);

    return !Number.isFinite(until) || now >= until;
}

/**
 * Offline openability comes from what is available now, not last night's `can_open`.
 *
 * @param {Record<string, any> | null | undefined} person
 * @param {number} now
 */
export function personOpenable(person, now) {
    if (!person || snapshotExpired(person, now)) {
        return false;
    }

    if (person.qualifications || person.keys) {
        return true;
    }

    return [person.contact?.phone, person.contact?.emergency].some((section) => section && sectionWindow(section, now) === 'open');
}

/**
 * Remove contact sections whose window has closed (or is malformed), so expired values
 * leave storage even while an acknowledgement is still valid.
 *
 * @template {Record<string, any>} T
 * @param {T} person
 * @param {number} now
 * @returns {{ person: T, changed: boolean }}
 */
export function withoutClosedSections(person, now) {
    const contact = person?.contact;

    if (!contact) {
        return { person, changed: false };
    }

    let changed = false;
    const next = { ...contact };

    for (const name of ['phone', 'emergency']) {
        const window = next[name] ? sectionWindow(next[name], now) : null;

        if (window === 'after' || window === 'invalid') {
            next[name] = null;
            changed = true;
        }
    }

    return { person: changed ? { ...person, contact: next } : person, changed };
}

/**
 * The next instant after `now` at which something rendered may change: a section opening
 * or closing, a snapshot expiring, or a grant running out.
 *
 * @param {Array<unknown>} instants ISO strings or epoch ms
 * @param {number} now
 * @returns {number | null}
 */
export function nextBoundary(instants, now) {
    let next = null;

    for (const value of instants) {
        const at = typeof value === 'number' ? value : instant(value);

        if (Number.isFinite(at) && at > now && (next === null || at < next)) {
            next = at;
        }
    }

    return next;
}

/**
 * @param {Record<string, any>} person
 * @param {Array<{ granted_at: number, expires_at: number } | null | undefined>} grants
 */
export function personBoundaries(person, grants) {
    const sections = [person?.contact?.phone, person?.contact?.emergency].filter(Boolean);

    return [
        person?.retain_until,
        ...sections.flatMap((section) => [section.visible_from, section.visible_until]),
        ...grants.filter(Boolean).flatMap((grant) => [grant.granted_at + GRANT_MS, grant.expires_at]),
    ];
}
