import { HttpError, TransportError } from './http.js';
import type { HttpClient } from './http.js';
import type { GrantRecord } from './payloads.js';
import { parseProbePayload, parseSyncPayload } from './payloads.js';
import type { Store } from './schema.js';
import { GRANT_MS, grantActive } from './rules.js';
import { grantKey, owner } from './repository.js';

export const SYNC_BATCH = 100;

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export function newEventId(cryptoImpl: Crypto | null | undefined = globalThis.crypto) {
    if (cryptoImpl != null && typeof cryptoImpl.randomUUID === 'function') {
        return cryptoImpl.randomUUID();
    }

    if (cryptoImpl == null) {
        throw new Error('Crypto unavailable');
    }

    const bytes = cryptoImpl.getRandomValues(new Uint8Array(16));
    const version = bytes[6];
    const variant = bytes[8];

    if (version === undefined || variant === undefined) {
        throw new Error('Could not generate an event id');
    }

    bytes[6] = (version & 0x0f) | 0x40;
    bytes[8] = (variant & 0x3f) | 0x80;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export async function activeGrant(store: Store, viewer: string, subjectId: string, section: string, now: number) {
    const grant = await store.get('grants', grantKey(viewer, subjectId, section));

    return grant && grantActive(grant, now) ? grant : null;
}

/**
 * Record a US-58 acknowledgement made offline: a 30-minute grant for this viewer, subject
 * and section, plus an audit event, in one write. When the write fails nothing is granted.
 * The caller must already have checked the section's booking window.
 */
export async function acknowledgeOffline({ store, viewer, bookingId, subjectId, section, now, eventId = newEventId() }: { store: Store, viewer: string, bookingId: string, subjectId: string, section: string, now: number, eventId?: string, }): Promise<GrantRecord | null> {
    if (!viewer || viewer === subjectId || (await owner(store)) !== viewer) {
        return null;
    }

    const grant = {
        key: grantKey(viewer, subjectId, section),
        viewer,
        subject_id: subjectId,
        section,
        granted_at: now,
        expires_at: now + GRANT_MS,
    };

    const event = {
        id: eventId,
        viewer,
        booking_id: bookingId,
        subject_id: subjectId,
        section,
        acknowledged_at: new Date(now).toISOString(),
    };

    try {
        const saved = await store.batch([
            { type: 'put', store: 'grants', value: grant },
            { type: 'put', store: 'audit', value: event },
        ]);

        return saved ? grant : null;
    } catch {
        return null;
    }
}

/**
 * Copy an acknowledgement just made online into the local grant store, so going offline
 * straight after does not ask again. Server instants are shifted onto the device clock,
 * and the grant never outlasts the server's own expiry or 30 minutes.
 */
export async function mirrorOnlineGrant({ store, viewer, mirror, deviceNow }: { store: Store, viewer: string, mirror: { viewer: string, subject: string, section: string, acknowledged_at: string, expires_at: string, server_now: string }, deviceNow: number, }) {
    if (!viewer || mirror.viewer !== viewer || (await owner(store)) !== viewer) {
        return null;
    }

    const offset = deviceNow - Date.parse(mirror.server_now);
    const grantedAt = Date.parse(mirror.acknowledged_at) + offset;
    const expiresAt = Math.min(Date.parse(mirror.expires_at) + offset, grantedAt + GRANT_MS);

    if (![offset, grantedAt, expiresAt].every(Number.isFinite) || expiresAt <= deviceNow) {
        return null;
    }

    const grant = {
        key: grantKey(viewer, mirror.subject, mirror.section),
        viewer,
        subject_id: mirror.subject,
        section: mirror.section,
        granted_at: Math.min(grantedAt, deviceNow),
        expires_at: expiresAt,
    };

    try {
        return (await store.batch([{ type: 'put', store: 'grants', value: grant }])) ? grant : null;
    } catch {
        return null;
    }
}

/**
 * Send unsent offline acknowledgements for the signed-in viewer. Audit only: the server
 * stores each event once and grants nothing back. Events are removed only when the server
 * answers for them; transport failures and 5xx keep them for the next attempt.
 */
export async function flushAudit({ store, http, probeUrl, syncUrl, now = Date.now }: { store: Store, http: HttpClient, probeUrl: string, syncUrl: string, now?: () => number, }): Promise<{ status: 'idle' | 'synced' | 'offline' | 'signed-out' | 'retry', sent: number }> {
    const pending = await store.getAll('audit');

    if (pending.length === 0) {
        return { status: 'idle', sent: 0 };
    }

    let raw: unknown;

    try {
        raw = await http.getJson(probeUrl);
    } catch (error) {
        return { status: error instanceof HttpError && error.sessionLost ? 'signed-out' : 'offline', sent: 0 };
    }

    const probe = parseProbePayload(raw);

    if (probe === null) {
        return { status: 'retry', sent: 0 };
    }

    const viewer = probe.viewer.id;
    const malformed = pending.filter((event) => !UUID.test(event.id));

    if (malformed.length > 0) {
        await store.batch(malformed.map((event) => ({ type: 'delete', store: 'audit', key: event.id })));
    }

    const mine = pending
        .filter((event) => event.viewer === viewer && UUID.test(event.id))
        .sort((a, b) => a.acknowledged_at.localeCompare(b.acknowledged_at));
    let sent = 0;

    for (let start = 0; start < mine.length; start += SYNC_BATCH) {
        const chunk = mine.slice(start, start + SYNC_BATCH);
        let response: unknown;

        try {
            response = await http.postJson(syncUrl, {
                viewer_id: viewer,
                device_now: new Date(now()).toISOString(),
                events: chunk.map((event) => ({
                    id: event.id,
                    booking_id: event.booking_id,
                    subject_id: event.subject_id,
                    section: event.section,
                    acknowledged_at: event.acknowledged_at,
                })),
            }, probe.csrf_token);
        } catch (error) {
            if (error instanceof TransportError) {
                return { status: 'offline', sent };
            }

            return { status: error instanceof HttpError && error.sessionLost ? 'signed-out' : 'retry', sent };
        }

        const answered = new Set(parseSyncPayload(response).results.map((result) => result.id));
        const done = chunk.filter((event) => answered.has(event.id));

        if (done.length > 0) {
            await store.batch(done.map((event) => ({ type: 'delete', store: 'audit', key: event.id })));
        }

        sent += done.length;
    }

    return { status: 'synced', sent };
}
