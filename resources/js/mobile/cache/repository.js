import { PRIVATE_STORES } from './schema.js';
import { bookingInHorizon, grantActive, snapshotExpired, withoutClosedSections } from './rules.js';

/**
 * @typedef {import('./schema.js').Store} Store
 */

export const personKey = (bookingId, personId) => `${bookingId}:${personId}`;
export const grantKey = (viewer, subjectId, section) => `${viewer}:${subjectId}:${section}`;

/**
 * @param {Store} store
 * @param {string} key
 */
export async function metaValue(store, key) {
    return (await store.get('meta', key))?.value ?? null;
}

/**
 * @param {Store} store
 */
export async function currentGeneration(store) {
    return (await metaValue(store, 'generation')) ?? 0;
}

/**
 * Start a new write generation. Writes still in flight from an older warm (or from before
 * an invalidation) are refused, so a late response cannot restore evicted data.
 *
 * @param {Store} store
 */
export async function nextGeneration(store) {
    for (;;) {
        const generation = await currentGeneration(store);
        const next = generation + 1;

        if (await store.batch([{ type: 'put', store: 'meta', value: { key: 'generation', value: next } }], { generation })) {
            return next;
        }
    }
}

/**
 * @param {Store} store
 */
export async function owner(store) {
    return metaValue(store, 'owner');
}

/**
 * Remove every private snapshot and grant. Unsent audit events stay, still tagged with
 * the viewer who made them.
 *
 * @param {Store} store
 * @param {string | null} newOwner
 */
export async function invalidate(store, newOwner = null) {
    const generation = await currentGeneration(store);

    await store.batch([
        ...PRIVATE_STORES.map((name) => ({ type: 'clear', store: name })),
        { type: 'put', store: 'meta', value: { key: 'generation', value: generation + 1 } },
        { type: 'put', store: 'meta', value: { key: 'owner', value: newOwner } },
    ]);
}

/**
 * Make `viewer` the owner of offline data, clearing anything that belonged to someone else.
 *
 * @param {Store} store
 * @param {string} viewer
 * @returns {Promise<boolean>} whether the owner changed
 */
export async function claimOwner(store, viewer) {
    if ((await owner(store)) === viewer) {
        return false;
    }

    await invalidate(store, viewer);

    return true;
}

/**
 * @param {Store} store
 * @param {number} now
 */
export async function savedAgenda(store, now) {
    const rows = (await store.getAll('agenda')).filter((row) => bookingInHorizon(row, now));

    return rows.sort((a, b) => String(a.start_at).localeCompare(String(b.start_at)) || String(a.end_at).localeCompare(String(b.end_at)));
}

/**
 * @param {Store} store
 * @param {string} bookingId
 * @param {number} now
 */
export async function savedBooking(store, bookingId, now) {
    const row = await store.get('agenda', bookingId);
    const detail = await store.get('bookings', bookingId);

    if (!row || !detail || !bookingInHorizon(row, now)) {
        return null;
    }

    return detail;
}

/**
 * @param {Store} store
 * @param {string} bookingId
 * @param {number} now
 * @returns {Promise<Map<string, Record<string, any>>>}
 */
export async function savedPeople(store, bookingId, now) {
    const people = (await store.getAll('people'))
        .filter((person) => person.booking_id === bookingId && !snapshotExpired(person, now))
        .map((person) => withoutClosedSections(person, now).person);

    return new Map(people.map((person) => [String(person.id), person]));
}

/**
 * @param {Store} store
 * @param {string} bookingId
 * @param {string} personId
 * @param {number} now
 */
export async function savedPerson(store, bookingId, personId, now) {
    if (!(await savedBooking(store, bookingId, now))) {
        return null;
    }

    const person = await store.get('people', personKey(bookingId, personId));

    if (!person || snapshotExpired(person, now)) {
        return null;
    }

    return withoutClosedSections(person, now).person;
}

/**
 * Delete a booking and everything stored under it.
 *
 * @param {Store} store
 * @param {string} bookingId
 * @param {import('./schema.js').StoreGuard | null} guard
 */
export async function evictBooking(store, bookingId, guard = null) {
    const people = (await store.getAll('people')).filter((person) => person.booking_id === bookingId);
    const tasks = await store.getAll('tasks');

    return store.batch([
        { type: 'delete', store: 'agenda', key: bookingId },
        { type: 'delete', store: 'bookings', key: bookingId },
        ...people.map((person) => ({ type: 'delete', store: 'people', key: person.key })),
        ...taskOpsAfterDroppingParent(tasks, bookingId),
    ], guard);
}

/**
 * @param {Store} store
 * @param {string} taskId
 * @param {number} now
 */
export async function savedTask(store, taskId, now) {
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

/**
 * @param {Array<Record<string, any>>} tasks
 * @param {string} bookingId
 * @returns {import('./schema.js').StoreOp[]}
 */
export function taskOpsAfterDroppingParent(tasks, bookingId) {
    const ops = [];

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
 *
 * @param {Store} store
 * @param {number} now
 */
export async function prune(store, now) {
    const [agenda, bookings, people, tasks, grants] = await Promise.all([
        store.getAll('agenda'),
        store.getAll('bookings'),
        store.getAll('people'),
        store.getAll('tasks'),
        store.getAll('grants'),
    ]);

    const keep = new Set(agenda.filter((row) => bookingInHorizon(row, now)).map((row) => String(row.id)));
    const ops = [];
    const rewrites = [];
    const taskRewrites = [];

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
