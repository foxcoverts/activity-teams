import { HttpError } from './http.js';
import { bookingInHorizon, filterAgenda } from './rules.js';
import { currentGeneration, evictBooking, invalidate, nextGeneration, personKey } from './repository.js';

/** The data belongs to a different signed-in person than the one this device holds. */
export class ViewerChanged extends Error {
    constructor() {
        super('Signed-in viewer changed');
        this.name = 'ViewerChanged';
    }
}

/** The session ended (401 / 419). Private data has been cleared. */
export class SessionLost extends Error {
    constructor() {
        super('Session ended');
        this.name = 'SessionLost';
    }
}

/**
 * @param {unknown[]} items
 * @param {number} limit
 * @param {(item: any) => Promise<void>} task
 */
async function eachLimited(items, limit, task) {
    let next = 0;
    const workers = Array.from({ length: Math.min(limit, items.length) }, async () => {
        while (next < items.length) {
            const item = items[next];
            next += 1;
            await task(item);
        }
    });

    await Promise.all(workers);
}

async function checkViewer(store, payload, viewer) {
    if (String(payload?.viewer?.id ?? '') !== viewer) {
        await invalidate(store, null);

        throw new ViewerChanged();
    }
}

async function onSessionLoss(store, error) {
    if (error instanceof HttpError && error.sessionLost) {
        await invalidate(store, null);

        throw new SessionLost();
    }
}

/**
 * @param {Record<string, any>} detail
 * @returns {Array<{ id: string, snapshot_url: string }>}
 */
function warmableGuests(detail) {
    const seen = new Map();

    for (const group of detail?.guest_list?.groups ?? []) {
        for (const person of group?.people ?? []) {
            if (person?.can_warm === true && typeof person.snapshot_url === 'string' && person.snapshot_url !== '') {
                seen.set(String(person.id), { id: String(person.id), snapshot_url: person.snapshot_url });
            }
        }
    }

    return [...seen.values()];
}

/**
 * Refresh one booking and its warmable people. Replaces the stored branch: people who are
 * no longer warmable (or whose snapshot is now denied) are removed, never merged.
 *
 * @param {{
 *   store: import('./schema.js').Store,
 *   http: ReturnType<import('./http.js').createHttp>,
 *   viewer: string,
 *   bookingId: string,
 *   dataUrl: string,
 *   generation?: number,
 *   now?: () => number,
 *   concurrency?: number,
 * }} options
 * @returns {Promise<{ saved: boolean, partial: boolean, people: number }>}
 */
export async function warmBooking({ store, http, viewer, bookingId, dataUrl, generation, now = Date.now, concurrency = 2 }) {
    const gen = generation ?? (await currentGeneration(store));
    const guard = { generation: gen };
    let payload;

    try {
        payload = await http.getJson(dataUrl);
    } catch (error) {
        await onSessionLoss(store, error);

        if (error instanceof HttpError && error.denied) {
            await evictBooking(store, bookingId, guard);

            return { saved: false, partial: false, people: 0 };
        }

        return { saved: false, partial: true, people: 0 };
    }

    await checkViewer(store, payload, viewer);

    const detail = { ...payload.booking, id: String(payload.booking?.id ?? '') };

    if (detail.id !== bookingId || !bookingInHorizon(detail, now())) {
        await evictBooking(store, bookingId, guard);

        return { saved: false, partial: false, people: 0 };
    }

    const guests = warmableGuests(detail);
    const keepIds = new Set(guests.map((guest) => guest.id));
    const stale = (await store.getAll('people'))
        .filter((person) => person.booking_id === bookingId && !keepIds.has(String(person.id)));

    const saved = await store.batch([
        { type: 'put', store: 'bookings', value: { ...detail, saved_at: now() } },
        ...stale.map((person) => ({ type: 'delete', store: 'people', key: person.key })),
    ], { ...guard, requires: [{ store: 'agenda', key: bookingId }] });

    if (!saved) {
        return { saved: false, partial: false, people: 0 };
    }

    let partial = false;
    let people = 0;

    await eachLimited(guests, concurrency, async (guest) => {
        const key = personKey(bookingId, guest.id);
        let snapshot;

        try {
            snapshot = await http.getJson(guest.snapshot_url);
        } catch (error) {
            await onSessionLoss(store, error);

            if (error instanceof HttpError && error.denied) {
                await store.batch([{ type: 'delete', store: 'people', key }], guard);
            } else {
                partial = true;
            }

            return;
        }

        await checkViewer(store, snapshot, viewer);

        const person = snapshot.person;

        if (String(person?.booking_id ?? '') !== bookingId || String(person?.id ?? '') !== guest.id) {
            partial = true;

            return;
        }

        const stored = await store.batch(
            [{ type: 'put', store: 'people', value: { ...person, id: guest.id, booking_id: bookingId, key, saved_at: now() } }],
            { ...guard, requires: [{ store: 'bookings', key: bookingId }] },
        );

        if (stored) {
            people += 1;
        }
    });

    return { saved: true, partial, people };
}

/**
 * Warm the today-and-tomorrow rota: agenda rows, each booking's details and every guest
 * the server marks `can_warm`, independent of whether they can be opened right now.
 * Starts a new generation so slower, older runs cannot overwrite it.
 *
 * @param {{
 *   store: import('./schema.js').Store,
 *   http: ReturnType<import('./http.js').createHttp>,
 *   viewer: string,
 *   agendaUrl: string,
 *   now?: () => number,
 *   concurrency?: number,
 *   shellReady?: () => Promise<boolean>,
 * }} options
 * @returns {Promise<{ status: 'complete' | 'partial' | 'offline' | 'superseded', bookings: number, people: number }>}
 */
export async function warmAgenda({ store, http, viewer, agendaUrl, now = Date.now, concurrency = 3, shellReady = async () => true }) {
    const generation = await nextGeneration(store);
    let payload;

    try {
        payload = await http.getJson(agendaUrl);
    } catch (error) {
        await onSessionLoss(store, error);

        // A transport failure is not an empty agenda: keep what is stored.
        return { status: 'offline', bookings: 0, people: 0 };
    }

    await checkViewer(store, payload, viewer);

    const rows = [...new Map(filterAgenda(payload.bookings, now()).map((row) => [String(row.id), { ...row, id: String(row.id) }])).values()];
    const ids = new Set(rows.map((row) => row.id));
    const [bookings, people] = await Promise.all([store.getAll('bookings'), store.getAll('people')]);

    const replaced = await store.batch([
        { type: 'clear', store: 'agenda' },
        ...rows.map((row) => ({ type: 'put', store: 'agenda', value: row })),
        ...bookings.filter((detail) => !ids.has(String(detail.id))).map((detail) => ({ type: 'delete', store: 'bookings', key: detail.id })),
        ...people.filter((person) => !ids.has(person.booking_id)).map((person) => ({ type: 'delete', store: 'people', key: person.key })),
    ], { generation });

    if (!replaced) {
        return { status: 'superseded', bookings: 0, people: 0 };
    }

    let partial = false;
    let savedBookings = 0;
    let savedPeople = 0;

    await eachLimited(rows, concurrency, async (row) => {
        const result = await warmBooking({
            store,
            http,
            viewer,
            bookingId: row.id,
            dataUrl: row.data_url,
            generation,
            now,
        });

        partial = partial || result.partial;
        savedBookings += result.saved ? 1 : 0;
        savedPeople += result.people;
    });

    if (!(await shellReady())) {
        partial = true;
    }

    const status = partial ? 'partial' : 'complete';
    const recorded = await store.batch(
        [{ type: 'put', store: 'meta', value: { key: 'warm', value: { status, at: now(), bookings: savedBookings, people: savedPeople } } }],
        { generation },
    );

    return { status: recorded ? status : 'superseded', bookings: savedBookings, people: savedPeople };
}
