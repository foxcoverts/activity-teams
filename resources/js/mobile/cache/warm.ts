import { HttpError } from './http.js';
import type { HttpClient } from './http.js';
import type { Store, StoreOp } from './schema.js';
import type { BookingDetail } from './payloads.js';
import {
    parseAgendaPayload,
    parseBookingPayload,
    parsePersonPayload,
    parseTaskPayload,
    viewerIdOf,
} from './payloads.js';
import { bookingInHorizon, filterAgenda } from './rules.js';
import { currentGeneration, evictBooking, invalidate, nextGeneration, personKey, taskOpsAfterDroppingParent } from './repository.js';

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

async function eachLimited<T>(items: T[], limit: number, task: (item: T) => Promise<void>) {
    let next = 0;
    const workers = Array.from({ length: Math.min(limit, items.length) }, async () => {
        while (next < items.length) {
            const item = items[next];
            next += 1;

            if (item !== undefined) {
                await task(item);
            }
        }
    });

    await Promise.all(workers);
}

/** Serialise task snapshot writes so two bookings warming the same task keep both parents. */
let taskWrites = Promise.resolve();

function enqueueTaskWrite<T>(work: () => Promise<T>): Promise<T> {
    const run = taskWrites.then(work, work);
    taskWrites = run.then(() => undefined, () => undefined);

    return run;
}

async function checkViewer(store: Store, payload: unknown, viewer: string) {
    if (viewerIdOf(payload) !== viewer) {
        await invalidate(store, null);

        throw new ViewerChanged();
    }
}

async function onSessionLoss(store: Store, error: unknown) {
    if (error instanceof HttpError && error.sessionLost) {
        await invalidate(store, null);

        throw new SessionLost();
    }
}

function warmableGuests(detail: BookingDetail): Array<{ id: string, snapshot_url: string }> {
    const seen = new Map<string, { id: string, snapshot_url: string }>();

    for (const group of detail.guest_list?.groups ?? []) {
        for (const person of group.people ?? []) {
            if (person.can_warm === true && typeof person.snapshot_url === 'string' && person.snapshot_url !== '') {
                seen.set(String(person.id), { id: String(person.id), snapshot_url: person.snapshot_url });
            }
        }
    }

    return [...seen.values()];
}

function warmableTasks(detail: BookingDetail): Array<{ id: string, data_url: string }> {
    return (detail.tasks?.items ?? [])
        .filter((task) => task.can_warm === true && typeof task.data_url === 'string' && task.data_url !== '')
        .map((task) => ({ id: String(task.id), data_url: task.data_url }));
}

/**
 * Refresh one booking and its warmable people. Replaces the stored branch: people who are
 * no longer warmable (or whose snapshot is now denied) are removed, never merged.
 */
export async function warmBooking({ store, http, viewer, bookingId, dataUrl, generation, now = Date.now, concurrency = 2 }: { store: Store, http: HttpClient, viewer: string, bookingId: string, dataUrl: string, generation?: number, now?: () => number, concurrency?: number, }): Promise<{ saved: boolean, partial: boolean, people: number, tasks: number }> {
    const gen = generation ?? (await currentGeneration(store));
    const guard = { generation: gen };
    let raw: unknown;

    try {
        raw = await http.getJson(dataUrl);
    } catch (error) {
        await onSessionLoss(store, error);

        if (error instanceof HttpError && error.denied) {
            await evictBooking(store, bookingId, guard);

            return { saved: false, partial: false, people: 0, tasks: 0 };
        }

        return { saved: false, partial: true, people: 0, tasks: 0 };
    }

    await checkViewer(store, raw, viewer);

    const payload = parseBookingPayload(raw);

    if (payload === null) {
        return { saved: false, partial: true, people: 0, tasks: 0 };
    }

    const detail = { ...payload.booking, id: String(payload.booking.id) };

    if (detail.id !== bookingId || !bookingInHorizon(detail, now())) {
        await evictBooking(store, bookingId, guard);

        return { saved: false, partial: false, people: 0, tasks: 0 };
    }

    const guests = warmableGuests(detail);
    const keepIds = new Set(guests.map((guest) => guest.id));
    const stale = (await store.getAll('people'))
        .filter((person) => person.booking_id === bookingId && !keepIds.has(String(person.id)));
    const tasks = warmableTasks(detail);
    const keepTaskIds = new Set(tasks.map((task) => task.id));
    const saved = await store.batch([
        { type: 'put', store: 'bookings', value: { ...detail, saved_at: now() } },
        ...stale.map((person): StoreOp => ({ type: 'delete', store: 'people', key: person.key })),
    ], { ...guard, requires: [{ store: 'agenda', key: bookingId }] });

    if (!saved) {
        return { saved: false, partial: false, people: 0, tasks: 0 };
    }

    await enqueueTaskWrite(async () => {
        const staleTasks = taskOpsAfterDroppingParent(
            (await store.getAll('tasks')).filter((task) => (task.parent_booking_ids ?? []).map(String).includes(bookingId) && !keepTaskIds.has(String(task.id))),
            bookingId,
        );

        if (staleTasks.length > 0) {
            await store.batch(staleTasks, guard);
        }
    });

    let partial = false;
    let people = 0;
    let savedTasks = 0;

    await eachLimited(guests, concurrency, async (guest) => {
        const key = personKey(bookingId, guest.id);
        let snapshot: unknown;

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

        const parsed = parsePersonPayload(snapshot);

        if (parsed === null) {
            partial = true;

            return;
        }

        const person = parsed.person;

        if (String(person.booking_id) !== bookingId || String(person.id) !== guest.id) {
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

    await eachLimited(tasks, concurrency, async (row) => {
        let snapshot: unknown;

        try {
            snapshot = await http.getJson(row.data_url);
        } catch (error) {
            await onSessionLoss(store, error);

            if (error instanceof HttpError && error.denied) {
                await enqueueTaskWrite(async () => {
                    const existing = await store.get('tasks', row.id);
                    await store.batch(taskOpsAfterDroppingParent(existing ? [existing] : [], bookingId), guard);
                });
            } else {
                partial = true;
            }

            return;
        }

        await checkViewer(store, snapshot, viewer);

        const parsed = parseTaskPayload(snapshot);

        if (parsed === null) {
            partial = true;

            return;
        }

        const task = parsed.task;

        if (String(task.id) !== row.id) {
            partial = true;

            return;
        }

        const stored = await enqueueTaskWrite(async () => {
            const existing = await store.get('tasks', row.id);
            const parents = [...new Set([...(existing?.parent_booking_ids ?? []).map(String), bookingId])];

            return store.batch(
                [{ type: 'put', store: 'tasks', value: { ...task, id: row.id, parent_booking_ids: parents, saved_at: now() } }],
                { ...guard, requires: [{ store: 'bookings', key: bookingId }] },
            );
        });

        if (stored) {
            savedTasks += 1;
        }
    });

    return { saved: true, partial, people, tasks: savedTasks };
}

/**
 * Warm the today-and-tomorrow rota: agenda rows, each booking's details and every guest
 * the server marks `can_warm`, independent of whether they can be opened right now.
 * Starts a new generation so slower, older runs cannot overwrite it.
 */
export async function warmAgenda({ store, http, viewer, agendaUrl, now = Date.now, concurrency = 3, shellReady = async () => true }: { store: Store, http: HttpClient, viewer: string, agendaUrl: string, now?: () => number, concurrency?: number, shellReady?: () => Promise<boolean>, }): Promise<{ status: 'complete' | 'partial' | 'offline' | 'superseded', bookings: number, people: number }> {
    const generation = await nextGeneration(store);
    let raw: unknown;

    try {
        raw = await http.getJson(agendaUrl);
    } catch (error) {
        await onSessionLoss(store, error);

        // A transport failure is not an empty agenda: keep what is stored.
        return { status: 'offline', bookings: 0, people: 0 };
    }

    await checkViewer(store, raw, viewer);

    const payload = parseAgendaPayload(raw);

    if (payload === null) {
        return { status: 'partial', bookings: 0, people: 0 };
    }

    const rows = [...new Map(filterAgenda(payload.bookings, now()).map((row) => [String(row.id), { ...row, id: String(row.id) }])).values()];
    const ids = new Set(rows.map((row) => row.id));
    const [bookings, people, storedTasks] = await Promise.all([
        store.getAll('bookings'),
        store.getAll('people'),
        store.getAll('tasks'),
    ]);
    const taskOps = storedTasks.flatMap((task): StoreOp[] => {
        const parents = (task.parent_booking_ids ?? []).map(String);
        const kept = parents.filter((id) => ids.has(id));

        if (kept.length === 0) {
            return [{ type: 'delete', store: 'tasks', key: task.id }];
        }

        if (kept.length !== parents.length) {
            return [{ type: 'put', store: 'tasks', value: { ...task, parent_booking_ids: kept } }];
        }

        return [];
    });

    const replaced = await store.batch([
        { type: 'clear', store: 'agenda' },
        ...rows.map((row): StoreOp => ({ type: 'put', store: 'agenda', value: row })),
        ...bookings.filter((detail) => !ids.has(String(detail.id))).map((detail): StoreOp => ({ type: 'delete', store: 'bookings', key: detail.id })),
        ...people.filter((person) => !ids.has(person.booking_id)).map((person): StoreOp => ({ type: 'delete', store: 'people', key: person.key })),
        ...taskOps,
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
