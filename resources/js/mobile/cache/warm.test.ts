import { describe, expect, it } from 'vitest';
import { createMemoryStore } from './memory-store.js';
import { claimOwner, nextGeneration, personKey, prune, savedAgenda, savedPerson } from './repository.js';
import { SessionLost, ViewerChanged, warmAgenda, warmBooking } from './warm.js';
import {
    BOOKING,
    LEAD,
    TASK,
    VIEWER,
    agendaRow,
    at,
    bookingDetail,
    fakeHttp,
    guestRow,
    personSnapshot,
    taskRow,
    taskSnapshot,
} from './test-fixtures.js';

const EVENING_BEFORE = at('2026-11-09T20:00:00Z');
const viewer = { id: VIEWER };

function routes(overrides = {}) {
    return {
        '/m/data/bookings': { viewer, bookings: [agendaRow()] },
        [`/m/data/bookings/${BOOKING}`]: { viewer, booking: bookingDetail(BOOKING, [guestRow(LEAD)]) },
        [`/m/data/bookings/${BOOKING}/people/${LEAD}`]: { viewer, person: personSnapshot() },
        ...overrides,
    };
}

async function warmed(http: ReturnType<typeof fakeHttp>, now = EVENING_BEFORE, store = createMemoryStore()) {
    await claimOwner(store, VIEWER);
    const result = await warmAgenda({ store, http, viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => now });

    return { store, result };
}

describe('warmAgenda', () => {
    it('stores tomorrow\'s emergency-only person tonight, without opening them yet', async () => {
        const { store, result } = await warmed(fakeHttp(routes()));

        expect(result).toEqual({ status: 'complete', bookings: 1, people: 1 });
        expect(store.dump('people')[0]?.contact?.emergency?.phone).toBe('07111111222');
        expect(await savedPerson(store, BOOKING, LEAD, EVENING_BEFORE)).not.toBeNull();
    });

    it('keeps stored data when the agenda request fails in transit', async () => {
        const { store } = await warmed(fakeHttp(routes()));
        const result = await warmAgenda({ store, http: fakeHttp({}), viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => EVENING_BEFORE });

        expect(result.status).toBe('offline');
        expect(store.dump('agenda')).toHaveLength(1);
        expect(store.dump('people')).toHaveLength(1);
    });

    it('replaces the agenda, removing bookings and people that left it', async () => {
        const { store } = await warmed(fakeHttp(routes()));

        await warmed(fakeHttp(routes({ '/m/data/bookings': { viewer, bookings: [] } })), EVENING_BEFORE, store);

        expect(store.dump('agenda')).toEqual([]);
        expect(store.dump('bookings')).toEqual([]);
        expect(store.dump('people')).toEqual([]);
        expect(store.dump('tasks')).toEqual([]);
    });

    it('drops rows outside the horizon even if the server sent them', async () => {
        const later = agendaRow('later', { warm_from: '2026-11-11T00:00:00+00:00', retain_until: '2026-11-12T00:00:00+00:00' });
        const { store } = await warmed(fakeHttp(routes({ '/m/data/bookings': { viewer, bookings: [agendaRow(), later] } })));

        expect(store.dump('agenda').map((row) => row.id)).toEqual([BOOKING]);
    });

    it('evicts a booking whose detail is now denied', async () => {
        const { store } = await warmed(fakeHttp(routes()));

        await warmed(fakeHttp(routes({ [`/m/data/bookings/${BOOKING}`]: 403 })), EVENING_BEFORE, store);

        expect(store.dump('bookings')).toEqual([]);
        expect(store.dump('people')).toEqual([]);
    });

    it('removes a person who is no longer warmable, and one whose snapshot is denied', async () => {
        const second = 'second';
        const { store } = await warmed(fakeHttp(routes({
            [`/m/data/bookings/${BOOKING}`]: { viewer, booking: bookingDetail(BOOKING, [guestRow(LEAD), guestRow(second)]) },
            [`/m/data/bookings/${BOOKING}/people/${second}`]: { viewer, person: personSnapshot(second) },
        })));

        expect(store.dump('people')).toHaveLength(2);

        await warmed(fakeHttp(routes({
            [`/m/data/bookings/${BOOKING}`]: { viewer, booking: bookingDetail(BOOKING, [guestRow(LEAD, { can_warm: false }), guestRow(second)]) },
            [`/m/data/bookings/${BOOKING}/people/${second}`]: 404,
        })), EVENING_BEFORE, store);

        expect(store.dump('people')).toEqual([]);
    });

    it('reports partial and keeps the previous person when a snapshot fails in transit', async () => {
        const { store } = await warmed(fakeHttp(routes()));
        const { result } = await warmed(fakeHttp(routes({ [`/m/data/bookings/${BOOKING}/people/${LEAD}`]: 'offline' })), EVENING_BEFORE, store);

        expect(result.status).toBe('partial');
        expect(store.dump('people')).toHaveLength(1);
        expect((store.dump('meta').find((row) => row.key === 'warm')?.value as { status?: string } | undefined)?.status).toBe('partial');
    });

    it('reports partial when the offline shell is not cached', async () => {
        const store = createMemoryStore();
        await claimOwner(store, VIEWER);
        const result = await warmAgenda({
            store,
            http: fakeHttp(routes()),
            viewer: VIEWER,
            agendaUrl: '/m/data/bookings',
            now: () => EVENING_BEFORE,
            shellReady: () => Promise.resolve(false),
        });

        expect(result.status).toBe('partial');
    });

    it('clears private data and stops when the session has ended', async () => {
        const { store } = await warmed(fakeHttp(routes()));

        await expect(warmAgenda({ store, http: fakeHttp(routes({ '/m/data/bookings': 419 })), viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => EVENING_BEFORE }))
            .rejects.toBeInstanceOf(SessionLost);
        expect(store.dump('agenda')).toEqual([]);
        expect(store.dump('people')).toEqual([]);
    });

    it('clears private data when the response belongs to a different viewer', async () => {
        const { store } = await warmed(fakeHttp(routes()));

        await expect(warmAgenda({ store, http: fakeHttp(routes({ '/m/data/bookings': { viewer: { id: 'someone-else' }, bookings: [agendaRow()] } })), viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => EVENING_BEFORE }))
            .rejects.toBeInstanceOf(ViewerChanged);
        expect(store.dump('people')).toEqual([]);
    });

    it('ignores a slow response from a superseded warm', async () => {
        const store = createMemoryStore();
        await claimOwner(store, VIEWER);
        let release: (() => void) | undefined;
        const gate = new Promise<void>((resolve) => {
            release = resolve;
        });
        const slow = fakeHttp(routes({
            [`/m/data/bookings/${BOOKING}/people/${LEAD}`]: async () => {
                await gate;

                return { viewer, person: personSnapshot(LEAD, { name: 'Stale name' }) };
            },
        }));

        const first = warmAgenda({ store, http: slow, viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => EVENING_BEFORE });
        await new Promise((resolve) => setTimeout(resolve, 0));
        await warmAgenda({ store, http: fakeHttp(routes()), viewer: VIEWER, agendaUrl: '/m/data/bookings', now: () => EVENING_BEFORE });
        release?.();

        expect((await first).status).toBe('superseded');
        expect(store.dump('people')[0]?.name).toBe('Lee Lead');
    });
});

describe('warmBooking', () => {
    it('does not store a booking that is no longer in the agenda', async () => {
        const store = createMemoryStore();
        await claimOwner(store, VIEWER);
        const result = await warmBooking({ store, http: fakeHttp(routes()), viewer: VIEWER, bookingId: BOOKING, dataUrl: `/m/data/bookings/${BOOKING}`, now: () => EVENING_BEFORE });

        expect(result.saved).toBe(false);
        expect(store.dump('bookings')).toEqual([]);
    });

    it('cannot restore a booking evicted after the generation moved on', async () => {
        const { store } = await warmed(fakeHttp(routes()));
        const generation = await nextGeneration(store);
        await nextGeneration(store);

        const result = await warmBooking({ store, http: fakeHttp(routes()), viewer: VIEWER, bookingId: BOOKING, dataUrl: `/m/data/bookings/${BOOKING}`, generation, now: () => EVENING_BEFORE });

        expect(result.saved).toBe(false);
    });
});

describe('claimOwner', () => {
    it('clears private data but keeps unsent audit when the viewer changes', async () => {
        const { store } = await warmed(fakeHttp(routes()));
        await store.batch([{
            type: 'put',
            store: 'audit',
            value: {
                id: 'event-1',
                viewer: VIEWER,
                booking_id: BOOKING,
                subject_id: LEAD,
                section: 'emergency_contact',
                acknowledged_at: '2026-11-09T20:00:00.000Z',
            },
        }]);

        expect(await claimOwner(store, 'viewer-2')).toBe(true);
        expect(store.dump('agenda')).toEqual([]);
        expect(store.dump('people')).toEqual([]);
        expect(store.dump('tasks')).toEqual([]);
        expect(store.dump('audit')).toHaveLength(1);
    });
});

describe('prune', () => {
    it('removes everything once the booking leaves the horizon', async () => {
        const { store } = await warmed(fakeHttp(routes()));

        await prune(store, at('2026-11-11T00:00:00Z'));

        expect(store.dump('agenda')).toEqual([]);
        expect(store.dump('bookings')).toEqual([]);
        expect(store.dump('people')).toEqual([]);
        expect(store.dump('tasks')).toEqual([]);
        expect(await savedAgenda(store, at('2026-11-11T00:00:00Z'))).toEqual([]);
    });

    it('purges a closed section even under an active grant', async () => {
        const { store } = await warmed(fakeHttp(routes()));
        const person = store.dump('people')[0];
        expect(person).toBeDefined();

        if (!person) {
            throw new Error('Expected a stored person');
        }

        await store.batch([{
            type: 'put',
            store: 'people',
            value: { ...person, retain_until: '2026-11-12T00:00:00+00:00', contact: { ...person.contact, emergency: { ...person.contact?.emergency, visible_until: '2026-11-10T12:00:00+00:00' } } },
        }, {
            type: 'put',
            store: 'grants',
            value: {
                key: `${VIEWER}:${LEAD}:emergency_contact`,
                viewer: VIEWER,
                subject_id: LEAD,
                section: 'emergency_contact',
                granted_at: at('2026-11-10T11:50:00Z'),
                expires_at: at('2026-11-10T12:20:00Z'),
            },
        }]);

        await prune(store, at('2026-11-10T12:00:00Z'));

        expect((await store.get('people', personKey(BOOKING, LEAD)))?.contact?.emergency).toBeNull();
        expect(store.dump('grants')).toHaveLength(1);
    });

    it('deletes spent grants and never touches audit', async () => {
        const store = createMemoryStore();
        await store.batch([
            {
                type: 'put',
                store: 'grants',
                value: {
                    key: 'g',
                    viewer: VIEWER,
                    subject_id: LEAD,
                    section: 'emergency_contact',
                    granted_at: at('2026-11-10T08:00:00Z'),
                    expires_at: at('2026-11-10T08:30:00Z'),
                },
            },
            {
                type: 'put',
                store: 'audit',
                value: {
                    id: 'event-1',
                    viewer: VIEWER,
                    booking_id: BOOKING,
                    subject_id: LEAD,
                    section: 'emergency_contact',
                    acknowledged_at: '2026-11-10T08:00:00.000Z',
                },
            },
        ]);

        await prune(store, at('2026-11-10T08:30:00Z'));

        expect(store.dump('grants')).toEqual([]);
        expect(store.dump('audit')).toHaveLength(1);
    });
});

describe('warming booking tasks', () => {
    const BOOKING_TWO = 'booking-2';

    function taskRoutes(overrides = {}) {
        return {
            ...routes({
                [`/m/data/bookings/${BOOKING}`]: {
                    viewer,
                    booking: bookingDetail(BOOKING, [guestRow(LEAD)], {
                        tasks: { summary: 'Tasks (1)', open: false, items: [taskRow()] },
                    }),
                },
                [`/m/data/tasks/${TASK}`]: { viewer, task: taskSnapshot() },
            }),
            ...overrides,
        };
    }

    it('stores a warmable task from the booking snapshot', async () => {
        const { store, result } = await warmed(fakeHttp(taskRoutes()));

        expect(result.status).toBe('complete');
        expect(store.dump('tasks')).toHaveLength(1);
        expect(store.dump('tasks')[0]?.id).toBe(TASK);
        expect(store.dump('tasks')[0]?.parent_booking_ids).toEqual([BOOKING]);
        expect(store.dump('tasks')[0]?.summary).toBe('Check ropes');
    });

    it('stores a task once when two warmed bookings share it', async () => {
        const http = fakeHttp({
            '/m/data/bookings': { viewer, bookings: [agendaRow(), agendaRow(BOOKING_TWO)] },
            [`/m/data/bookings/${BOOKING}`]: {
                viewer,
                booking: bookingDetail(BOOKING, [], { tasks: { items: [taskRow()] } }),
            },
            [`/m/data/bookings/${BOOKING_TWO}`]: {
                viewer,
                booking: bookingDetail(BOOKING_TWO, [], {
                    tasks: { items: [taskRow(TASK, { url: `/m/tasks/${TASK}?from=${BOOKING_TWO}` })] },
                }),
            },
            [`/m/data/tasks/${TASK}`]: { viewer, task: taskSnapshot() },
        });
        const { store } = await warmed(http);

        expect(store.dump('tasks')).toHaveLength(1);
        expect([...(store.dump('tasks')[0]?.parent_booking_ids ?? [])].sort()).toEqual([BOOKING, BOOKING_TWO].sort());
    });

    it('prunes a task when its last parent booking leaves the horizon', async () => {
        const { store } = await warmed(fakeHttp(taskRoutes()));

        await prune(store, at('2026-11-11T00:00:00Z'));

        expect(store.dump('tasks')).toEqual([]);
    });

    it('keeps a shared task while one parent booking remains', async () => {
        const http = fakeHttp({
            '/m/data/bookings': {
                viewer,
                bookings: [
                    agendaRow(),
                    agendaRow(BOOKING_TWO, { retain_until: '2026-11-13T00:00:00+00:00' }),
                ],
            },
            [`/m/data/bookings/${BOOKING}`]: {
                viewer,
                booking: bookingDetail(BOOKING, [], { tasks: { items: [taskRow()] } }),
            },
            [`/m/data/bookings/${BOOKING_TWO}`]: {
                viewer,
                booking: bookingDetail(BOOKING_TWO, [], {
                    retain_until: '2026-11-13T00:00:00+00:00',
                    tasks: { items: [taskRow()] },
                }),
            },
            [`/m/data/tasks/${TASK}`]: { viewer, task: taskSnapshot() },
        });
        const { store } = await warmed(http);

        await prune(store, at('2026-11-11T00:00:00Z'));

        expect(store.dump('bookings').map((row) => row.id)).toEqual([BOOKING_TWO]);
        expect(store.dump('tasks')).toHaveLength(1);
        expect(store.dump('tasks')[0]?.parent_booking_ids).toEqual([BOOKING_TWO]);
    });
});
