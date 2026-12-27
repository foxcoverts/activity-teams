/**
 * Pure offline decisions for the `/m` cache. Every bound is a server-computed instant
 * (booking timezone already applied), so these only compare milliseconds and never depend
 * on the device timezone.
 */

export const GRANT_MS = 30 * 60 * 1000;

export const SECTIONS = ({
    phone: 'contact_details',
    emergency: 'emergency_contact',
}) as const;

export function instant(value: unknown): number {
    if (typeof value !== 'string' || value === '') {
        return Number.NaN;
    }

    return Date.parse(value);
}

/** Today-and-tomorrow horizon: `warm_from` ≤ now < `retain_until`. Fails closed. */
export function bookingInHorizon(row: { warm_from?: unknown, retain_until?: unknown }, now: number) {
    const from = instant(row?.warm_from);
    const until = instant(row?.retain_until);

    return Number.isFinite(from) && Number.isFinite(until) && from < until && from <= now && now < until;
}

export function filterAgenda<T extends { warm_from?: unknown, retain_until?: unknown }>(rows: T[], now: number): T[] {
    return (Array.isArray(rows) ? rows : []).filter((row) => bookingInHorizon(row, now));
}

export function sectionWindow(section: { visible_from?: unknown, visible_until?: unknown } | null | undefined, now: number): 'before' | 'open' | 'after' | 'invalid' {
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

/** A local US-58 grant: 0 ≤ age < 30 minutes, and before its recorded expiry. */
export function grantActive(grant: { granted_at?: number, expires_at?: number } | null | undefined, now: number) {
    if (!grant || !Number.isFinite(grant.granted_at) || !Number.isFinite(grant.expires_at)) {
        return false;
    }

    const age = now - grant.granted_at!;

    return age >= 0 && age < GRANT_MS && now < grant.expires_at!;
}

/**
 * What a contact section may show right now. The booking window is checked before the
 * grant, so an acknowledgement (from this or another booking) never opens a closed window.
 */
export function contactState(section: { visible_from?: unknown, visible_until?: unknown } | null | undefined, grant: { granted_at?: number, expires_at?: number } | null | undefined, now: number): { state: 'unavailable' } | { state: 'locked', opensAt: number } | { state: 'gate' } | { state: 'reveal' } {
    const window = sectionWindow(section, now);

    if (window === 'before') {
        return { state: 'locked', opensAt: instant(section?.visible_from) };
    }

    if (window !== 'open') {
        return { state: 'unavailable' };
    }

    return grantActive(grant, now) ? { state: 'reveal' } : { state: 'gate' };
}

export function snapshotExpired(record: { retain_until?: unknown } | null | undefined, now: number) {
    const until = instant(record?.retain_until);

    return !Number.isFinite(until) || now >= until;
}

/** Offline openability comes from what is available now, not last night's `can_open`. */
export function personOpenable(person: Record<string, any> | null | undefined, now: number) {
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
 */
export function withoutClosedSections<T extends Record<string, any>>(person: T, now: number): { person: T, changed: boolean } {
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
 */
export function nextBoundary(instants: Array<unknown>, now: number): number | null {
    let next = null;

    for (const value of instants) {
        const at = typeof value === 'number' ? value : instant(value);

        if (Number.isFinite(at) && at > now && (next === null || at < next)) {
            next = at;
        }
    }

    return next;
}

export function personBoundaries(person: Record<string, any>, grants: Array<{ granted_at: number, expires_at: number } | null | undefined>) {
    const sections = [person?.contact?.phone, person?.contact?.emergency].filter(Boolean);

    return [
        person?.retain_until,
        ...sections.flatMap((section) => [section.visible_from, section.visible_until]),
        ...grants.filter((grant): grant is { granted_at: number, expires_at: number } => Boolean(grant)).flatMap((grant) => [grant.granted_at + GRANT_MS, grant.expires_at]),
    ];
}
