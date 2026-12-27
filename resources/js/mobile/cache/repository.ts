import { PRIVATE_STORES } from './schema.js';
import type { Store, StoreGuard, StoreOp } from './schema.js';
import type { AgendaRow, BookingDetail, StoredPerson, TaskSnapshot } from './payloads.js';
import { bookingInHorizon, grantActive, snapshotExpired, withoutClosedSections } from './rules.js';

export type { Store };

export const personKey = (bookingId: string, personId: string) => `${bookingId}:${personId}`;
export const grantKey = (viewer: string, subjectId: string, section: string) => `${viewer}:${subjectId}:${section}`;

export async function metaValue(store: Store, key: string): Promise<unknown> {
    return (await store.get('meta', key))?.value ?? null;
}

export async function currentGeneration(store: Store): Promise<number> {
    const value = await metaValue(store, 'generation');

    return typeof value === 'number' ? value : 0;
}

/**
 * Start a new write generation. Writes still in flight from an older warm (or from before
 * an invalidation) are refused, so a late response cannot restore evicted data.
 */
export async function nextGeneration(store: Store): Promise<number> {
    for (;;) {
        const generation = await currentGeneration(store);
        const next = generation + 1;

        if (await store.batch([{ type: 'put', store: 'meta', value: { key: 'generation', value: next } }], { generation })) {
            return next;
        }
    }
}

export async function owner(store: Store): Promise<string | null> {
    const value = await metaValue(store, 'owner');

    return typeof value === 'string' ? value : null;
}

/**
 * Remove every private snapshot and grant. Unsent audit events stay, still tagged with
 * the viewer who made them.
 */
export async function invalidate(store: Store, newOwner: string | null = null) {
    const generation = await currentGeneration(store);

    await store.batch([
        ...PRIVATE_STORES.map((name): StoreOp => ({ type: 'clear', store: name })),
        { type: 'put', store: 'meta', value: { key: 'generation', value: generation + 1 } },
        { type: 'put', store: 'meta', value: { key: 'owner', value: newOwner } },
    ]);
}

/** Make `viewer` the owner of offline data, clearing anything that belonged to someone else. */
export async function claimOwner(store: Store, viewer: string): Promise<boolean> {
    if ((await owner(store)) === viewer) {
        return false;
    }

    await invalidate(store, viewer);

    return true;
}

export async function savedAgenda(store: Store, now: number): Promise<AgendaRow[]> {
    const rows = (await store.getAll('agenda')).filter((row) => bookingInHorizon(row, now));

    return rows.sort((a, b) => String(a.start_at).localeCompare(String(b.start_at)) || String(a.end_at).localeCompare(String(b.end_at)));
}

export async function savedBooking(store: Store, bookingId: string, now: number): Promise<BookingDetail | null> {
    const row = await store.get('agenda', bookingId);
    const detail = await store.get('bookings', bookingId);

    if (!row || !detail || !bookingInHorizon(row, now)) {
        return null;
    }

    return detail;
}

export async function savedPeople(store: Store, bookingId: string, now: number): Promise<Map<string, StoredPerson>> {
    const people = (await store.getAll('people'))
        .filter((person) => person.booking_id === bookingId && !snapshotExpired(person, now))
        .map((person) => withoutClosedSections(person, now).person);

    return new Map(people.map((person) => [String(person.id), person]));
}

export async function savedPerson(store: Store, bookingId: string, personId: string, now: number): Promise<StoredPerson | null> {
    if (!(await savedBooking(store, bookingId, now))) {
        return null;
    }

    const person = await store.get('people', personKey(bookingId, personId));

    if (!person || snapshotExpired(person, now)) {
        return null;
    }

    return withoutClosedSections(person, now).person;
}

/** Delete a booking and everything stored under it. */
export async function evictBooking(store: Store, bookingId: string, guard: StoreGuard | null = null) {
    const people = (await store.getAll('people')).filter((person) => person.booking_id === bookingId);
    const tasks = await store.getAll('tasks');

    return store.batch([
        { type: 'delete', store: 'agenda', key: bookingId },
        { type: 'delete', store: 'bookings', key: bookingId },
        ...people.map((person): StoreOp => ({ type: 'delete', store: 'people', key: person.key })),
        ...taskOpsAfterDroppingParent(tasks, bookingId),
    ], guard);
}

export async function savedTask(store: Store, taskId: string, now: number): Promise<TaskSnapshot | null> {
    const task = await store.get('tasks', taskId);

    if (!task) {
        return null;
    }

    const parents = Array.isArray(task.parent_booking_ids) ? task.parent_booking_ids : [];

    for (const bookingId of parents) {
        if (await savedBooking(store, String(bookingId), now)) {
            return task;
        }
    }

    return null;
}

export function taskOpsAfterDroppingParent(tasks: TaskSnapshot[], bookingId: string): StoreOp[] {
    const ops: StoreOp[] = [];

    for (const task of tasks) {
        const parents = (Array.isArray(task.parent_booking_ids) ? task.parent_booking_ids : [])
            .map(String)
            .filter((id) => id !== String(bookingId));

        if (parents.length === 0 && (task.parent_booking_ids ?? []).map(String).includes(String(bookingId))) {
            ops.push({ type: 'delete', store: 'tasks', key: task.id });
        } else if (parents.length !== (task.parent_booking_ids ?? []).length) {
            ops.push({ type: 'put', store: 'tasks', value: { ...task, parent_booking_ids: parents } });
        }
    }

    return ops;
}

/**
 * Drop whatever is past its bounds: bookings outside the horizon (and their people),
 * expired people, closed contact sections (values purged even under a valid grant) and
 * spent grants. Never touches unsent audit events.
 */
export async function prune(store: Store, now: number) {
    const [agenda, bookings, people, tasks, grants] = await Promise.all([
        store.getAll('agenda'),
        store.getAll('bookings'),
        store.getAll('people'),
        store.getAll('tasks'),
        store.getAll('grants'),
    ]);

    const keep = new Set(agenda.filter((row) => bookingInHorizon(row, now)).map((row) => String(row.id)));
    const ops: StoreOp[] = [];
    const rewrites: StoredPerson[] = [];
    const taskRewrites: TaskSnapshot[] = [];

    for (const row of agenda) {
        if (!keep.has(String(row.id))) {
            ops.push({ type: 'delete', store: 'agenda', key: row.id });
        }
    }

    for (const detail of bookings) {
        if (!keep.has(String(detail.id))) {
            ops.push({ type: 'delete', store: 'bookings', key: detail.id });
        }
    }

    for (const person of people) {
        if (!keep.has(person.booking_id) || snapshotExpired(person, now)) {
            ops.push({ type: 'delete', store: 'people', key: person.key });

            continue;
        }

        const stripped = withoutClosedSections(person, now);

        if (stripped.changed) {
            rewrites.push(stripped.person);
        }
    }

    for (const task of tasks) {
        const parents = (Array.isArray(task.parent_booking_ids) ? task.parent_booking_ids : []).map(String);
        const kept = parents.filter((id) => keep.has(id));

        if (kept.length === 0) {
            ops.push({ type: 'delete', store: 'tasks', key: task.id });
        } else if (kept.length !== parents.length) {
            taskRewrites.push({ ...task, parent_booking_ids: kept });
        }
    }

    for (const grant of grants) {
        if (!grantActive(grant, now)) {
            ops.push({ type: 'delete', store: 'grants', key: grant.key });
        }
    }

    if (ops.length > 0) {
        await store.batch(ops);
    }

    // Only rewrite a person who is still stored, so pruning never restores an eviction.
    for (const person of rewrites) {
        await store.batch(
            [{ type: 'put', store: 'people', value: person }],
            { requires: [{ store: 'people', key: person.key }] },
        );
    }

    for (const task of taskRewrites) {
        await store.batch(
            [{ type: 'put', store: 'tasks', value: task }],
            { requires: [{ store: 'tasks', key: task.id }] },
        );
    }
}
