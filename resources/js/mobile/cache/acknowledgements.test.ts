import { describe, expect, it } from 'vitest';
import { acknowledgeOffline, activeGrant, flushAudit, mirrorOnlineGrant, newEventId } from './acknowledgements.js';
import { createMemoryStore } from './memory-store.js';
import type { Store } from './schema.js';
import type { HttpClient } from './http.js';
import { claimOwner } from './repository.js';
import { GRANT_MS, contactState } from './rules.js';
import { BOOKING, LEAD, VIEWER, at, fakeHttp, personSnapshot } from './test-fixtures.js';

const SECTION = 'emergency_contact';
const NOW = at('2026-11-10T08:00:00Z');
const PROBE = { ok: true, viewer: { id: VIEWER }, csrf_token: 'token-1' };

function eventIdOf(event: unknown): string {
    return event && typeof event === 'object' && 'id' in event && typeof event.id === 'string' ? event.id : '';
}

async function ownedStore() {
    const store = createMemoryStore();
    await claimOwner(store, VIEWER);

    return store;
}

function acknowledge(store: Store, overrides: Partial<Parameters<typeof acknowledgeOffline>[0]> = {}) {
    return acknowledgeOffline({ store, viewer: VIEWER, bookingId: BOOKING, subjectId: LEAD, section: SECTION, now: NOW, ...overrides });
}

describe('acknowledgeOffline', () => {
    it('grants for exactly 30 minutes and queues one audit event', async () => {
        const store = await ownedStore();

        await acknowledge(store, { eventId: '11111111-1111-4111-8111-111111111111' });

        expect(await activeGrant(store, VIEWER, LEAD, SECTION, NOW + GRANT_MS - 1)).not.toBeNull();
        expect(await activeGrant(store, VIEWER, LEAD, SECTION, NOW + GRANT_MS)).toBeNull();
        expect(store.dump('audit')).toEqual([{
            id: '11111111-1111-4111-8111-111111111111',
            viewer: VIEWER,
            booking_id: BOOKING,
            subject_id: LEAD,
            section: SECTION,
            acknowledged_at: '2026-11-10T08:00:00.000Z',
        }]);
    });

    it('reveals nothing when the write fails', async () => {
        const store = await ownedStore();
        store.failBatches = true;

        expect(await acknowledge(store)).toBeNull();
        store.failBatches = false;
        expect(await activeGrant(store, VIEWER, LEAD, SECTION, NOW)).toBeNull();
    });

    it('refuses for the viewer themselves or a device owned by someone else', async () => {
        const store = await ownedStore();

        expect(await acknowledge(store, { subjectId: VIEWER })).toBeNull();
        expect(await acknowledge(store, { viewer: 'viewer-2' })).toBeNull();
        expect(store.dump('grants')).toEqual([]);
    });

    it('is per viewer and section', async () => {
        const store = await ownedStore();
        await acknowledge(store);

        expect(await activeGrant(store, VIEWER, LEAD, 'contact_details', NOW)).toBeNull();
        expect(await activeGrant(store, 'viewer-2', LEAD, SECTION, NOW)).toBeNull();
    });

    it('cannot open a section before its window, even with a grant from another booking', async () => {
        const store = await ownedStore();
        const tonight = at('2026-11-09T20:00:00Z');
        const grant = await acknowledge(store, { bookingId: 'another-booking', now: tonight });

        expect(contactState(personSnapshot().contact?.emergency, grant, tonight)).toEqual({
            state: 'locked',
            opensAt: at('2026-11-10T00:00:00Z'),
        });
    });
});

describe('mirrorOnlineGrant', () => {
    const mirror = {
        viewer: VIEWER,
        subject: LEAD,
        section: SECTION,
        acknowledged_at: '2026-11-10T08:00:00+00:00',
        expires_at: '2026-11-10T08:30:00+00:00',
        server_now: '2026-11-10T08:00:00+00:00',
    };

    it('shifts server instants onto a phone clock that runs five minutes fast', async () => {
        const store = await ownedStore();
        const deviceNow = NOW + 5 * 60 * 1000;
        const grant = await mirrorOnlineGrant({ store, viewer: VIEWER, mirror, deviceNow });

        expect(grant?.expires_at).toBe(deviceNow + GRANT_MS);
    });

    it('never stores a grant longer than the server gave', async () => {
        const store = await ownedStore();
        const grant = await mirrorOnlineGrant({
            store,
            viewer: VIEWER,
            mirror: { ...mirror, acknowledged_at: '2026-11-10T07:50:00+00:00', expires_at: '2026-11-10T08:20:00+00:00' },
            deviceNow: NOW,
        });

        expect(grant?.expires_at).toBe(at('2026-11-10T08:20:00Z'));
    });

    it('ignores a mirror for another viewer', async () => {
        const store = await ownedStore();

        expect(await mirrorOnlineGrant({ store, viewer: VIEWER, mirror: { ...mirror, viewer: 'viewer-2' }, deviceNow: NOW })).toBeNull();
    });
});

describe('flushAudit', () => {
    const routes = (sync: unknown) => ({ '/m/api/ok': PROBE, '/m/data/acknowledgements': sync });
    const flush = (store: Store, http: HttpClient) => flushAudit({ store, http, probeUrl: '/m/api/ok', syncUrl: '/m/data/acknowledgements', now: () => NOW });

    it('removes events the server answered for, sending the same id on retry', async () => {
        const store = await ownedStore();
        await acknowledge(store, { eventId: '11111111-1111-4111-8111-111111111111' });

        const offline = fakeHttp(routes('offline'));
        expect((await flush(store, offline)).status).toBe('offline');
        expect(store.dump('audit')).toHaveLength(1);

        const online = fakeHttp(routes((body: unknown) => {
            const events = body && typeof body === 'object' && 'events' in body && Array.isArray(body.events) ? body.events : [];

            return { viewer: { id: VIEWER }, results: events.map((event) => ({ id: eventIdOf(event), status: 'duplicate' })) };
        }));
        expect(await flush(store, online)).toEqual({ status: 'synced', sent: 1 });
        const offlineBody = offline.calls[1]?.body as { events?: { id?: string }[] } | undefined;
        const onlineBody = online.calls[1]?.body as { events?: { id?: string }[] } | undefined;
        expect(offlineBody?.events?.[0]?.id).toBe(onlineBody?.events?.[0]?.id);
        expect(online.calls[1]?.csrf).toBe('token-1');
        expect(store.dump('audit')).toEqual([]);
    });

    it('keeps events on a server error', async () => {
        const store = await ownedStore();
        await acknowledge(store);

        expect((await flush(store, fakeHttp(routes(500)))).status).toBe('retry');
        expect(store.dump('audit')).toHaveLength(1);
    });

    it('only sends events made by the signed-in viewer', async () => {
        const store = await ownedStore();
        await acknowledge(store);
        await store.batch([{ type: 'put', store: 'audit', value: { id: newEventId(), viewer: 'viewer-2', booking_id: BOOKING, subject_id: LEAD, section: SECTION, acknowledged_at: '2026-11-10T07:00:00.000Z' } }]);

        const http = fakeHttp(routes((body: unknown) => {
            const events = body && typeof body === 'object' && 'events' in body && Array.isArray(body.events) ? body.events : [];

            return { results: events.map((event) => ({ id: eventIdOf(event), status: 'stored' })) };
        }));
        await flush(store, http);

        const posted = http.calls[1]?.body as { viewer_id?: string, events?: unknown[] } | undefined;
        expect(posted?.viewer_id).toBe(VIEWER);
        expect(posted?.events).toHaveLength(1);
        expect(store.dump('audit').map((event) => event.viewer)).toEqual(['viewer-2']);
    });

    it('does nothing after the session has ended', async () => {
        const store = await ownedStore();
        await acknowledge(store);

        expect((await flush(store, fakeHttp({ '/m/api/ok': 401 }))).status).toBe('signed-out');
        expect(store.dump('audit')).toHaveLength(1);
    });
});
