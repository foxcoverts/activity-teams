import { beforeEach, describe, expect, it } from 'vitest';
import { GRANT_MS } from '../cache/rules.js';
import { createMemoryStore } from '../cache/memory-store.js';
import type { Store } from '../cache/schema.js';
import { claimOwner, personKey } from '../cache/repository.js';
import { BOOKING, LEAD, TASK, VIEWER, agendaRow, at, bookingDetail, guestRow, personSnapshot, taskRow, taskSnapshot } from '../cache/test-fixtures.js';
import type { GuestRow, PersonSnapshot } from '../cache/payloads.js';
import { createOfflineApp, parseRoute } from './app.js';
import { formatInstant } from './render.js';
import { details, form, html, input } from '../test-dom.js';

const COPY_BASE = {
    available_from: 'Available from :date.',
    assigned_to: 'Assigned to :name',
    app_name: 'Activity Teams',
};

const COPY: Record<string, string> = new Proxy(COPY_BASE, {
    get: (target, key) => {
        if (typeof key !== 'string') {
            return undefined;
        }

        return (target as Record<string, string>)[key] ?? `[${key}]`;
    },
});

const EVENING_BEFORE = at('2026-11-09T20:00:00Z');
const ON_THE_DAY = at('2026-11-10T08:00:00Z');

let root: HTMLElement;

async function seed(store: Store, { people = [personSnapshot()], guests = [guestRow(LEAD)] }: { people?: PersonSnapshot[], guests?: GuestRow[] } = {}) {
    await claimOwner(store, VIEWER);
    await store.batch([
        { type: 'put', store: 'agenda', value: agendaRow() },
        { type: 'put', store: 'bookings', value: bookingDetail(BOOKING, guests) },
        ...people.map((person) => ({ type: 'put' as const, store: 'people' as const, value: { ...person, key: personKey(BOOKING, person.id) } })),
    ]);
}

function app(
    store: Store,
    route: ReturnType<typeof parseRoute>,
    clock: { now: number },
    overrides: { viewer?: () => string | null } = {},
) {
    return createOfflineApp({
        root,
        store,
        copy: COPY,
        route,
        bookingsUrl: '/m/bookings',
        viewer: () => VIEWER,
        now: () => clock.now,
        ...overrides,
    });
}

const personRoute = { name: 'person' as const, bookingId: BOOKING, personId: LEAD };

async function submitAck(section: string) {
    const ack = form(root.querySelector(`form[data-mobile-offline-ack="${section}"]`));
    input(ack.querySelector('input[name="confirm"]')).checked = true;
    ack.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await new Promise((resolve) => setTimeout(resolve, 0));
    await new Promise((resolve) => setTimeout(resolve, 0));
}

beforeEach(() => {
    document.body.innerHTML = '<a data-mobile-back hidden></a><h1 data-mobile-title></h1><div id="root"></div>';
    root = html(document.getElementById('root'));
});

describe('parseRoute', () => {
    it.each([
        ['/m', { name: 'list' }],
        ['/m/offline', { name: 'list' }],
        ['/m/bookings/', { name: 'list' }],
        [`/m/bookings/${BOOKING}`, { name: 'booking', bookingId: BOOKING }],
        [`/m/bookings/${BOOKING}/people/${LEAD}`, personRoute],
        [`/m/tasks/${TASK}`, { name: 'task', taskId: TASK, fromBookingId: null }],
        ['/m/tasks', { name: 'list' }],
    ])('%s', (path, expected) => {
        expect(parseRoute(path)).toEqual(expected);
    });

    it('reads the parent booking from the task query', () => {
        expect(parseRoute(`/m/tasks/${TASK}`, `?from=${BOOKING}`)).toEqual({
            name: 'task',
            taskId: TASK,
            fromBookingId: BOOKING,
        });
    });
});

describe('offline list and booking', () => {
    it('shows saved bookings and the partial warning', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'meta', value: { key: 'warm', value: { status: 'partial', at: EVENING_BEFORE } } }]);

        await app(store, { name: 'list' }, { now: EVENING_BEFORE }).render();

        expect(root.textContent).toContain('Climbing');
        expect(root.textContent).toContain('[partial]');
    });

    it('shows nothing once the booking has left the horizon', async () => {
        const store = createMemoryStore();
        await seed(store);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: at('2026-11-11T00:00:00Z') }).render();

        expect(root.textContent).toContain('[missing_booking]');
        expect(store.dump('people')).toEqual([]);
    });

    it('links a guest only once they have something to show', async () => {
        const store = createMemoryStore();
        await seed(store);
        const clock = { now: EVENING_BEFORE };
        const booking = app(store, { name: 'booking', bookingId: BOOKING }, clock);

        await booking.render();
        expect(root.querySelector(`a[href="/m/bookings/${BOOKING}/people/${LEAD}"]`)).not.toBeNull();

        await seed(store, { people: [personSnapshot(LEAD, { contact: { ...personSnapshot().contact, phone: null } })] });
        await booking.render();
        expect(root.querySelector(`a[href="/m/bookings/${BOOKING}/people/${LEAD}"]`)).toBeNull();

        clock.now = ON_THE_DAY;
        await booking.render();
        expect(root.querySelector(`a[href="/m/bookings/${BOOKING}/people/${LEAD}"]`)).not.toBeNull();
    });

    it('shows who has the keys today from the saved booking', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{
            type: 'put',
            store: 'bookings',
            value: bookingDetail(BOOKING, [guestRow(LEAD)], {
                keys_today: {
                    summary: 'Key holders attending: Alice Holder',
                    missing: false,
                    count: 1,
                    people: [{
                        id: LEAD,
                        name: 'Alice Holder',
                        avatar_url: 'https://example.test/avatar.png',
                        url: `/m/bookings/${BOOKING}/people/${LEAD}`,
                        can_open: true,
                        can_warm: true,
                        status: 'accepted',
                        status_label: 'Can help',
                        keys_label: 'Hall key, Spare key',
                    }],
                },
            }),
        }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        const keys = details(root.querySelector('[data-mobile-keys-today]'));
        expect(keys.open).toBe(false);
        expect(keys.textContent).toContain('[key_holders]');
        expect(keys.querySelector('summary')?.textContent).toContain('1');
        expect(keys.textContent).toContain('Can help · Hall key, Spare key');
        expect(keys.querySelector(`a[href="/m/bookings/${BOOKING}/people/${LEAD}"]`)?.textContent).toContain('Alice Holder');
        expect(root.innerHTML.indexOf('[guest_list]')).toBeLessThan(root.innerHTML.indexOf('data-mobile-keys-today'));
    });

    it('warns when nobody attending holds a key', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{
            type: 'put',
            store: 'bookings',
            value: bookingDetail(BOOKING, [guestRow(LEAD)], {
                keys_today: {
                    summary: 'No key holder attending',
                    missing: true,
                    count: 0,
                    people: [],
                },
            }),
        }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        const keys = details(root.querySelector('[data-mobile-keys-today]'));
        expect(keys.open).toBe(false);
        expect(keys.textContent).toContain('No key holder attending');
        expect(keys.querySelector('summary')?.textContent).toContain('0');
        expect(root.textContent).not.toContain('[key_holders_attending]');
    });

    it('does not offer responses offline', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [], { can_respond: true, responses: [{ value: 'yes', label: 'Yes' }] }) }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.querySelector('form')).toBeNull();
        expect(root.textContent).toContain('[respond_offline]');
    });

    it('shows an existing response without offering to change it offline', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [], {
            can_respond: true,
            responses: [{ value: 'no', label: 'No' }],
            own_response: { status: 'accepted', sentence: 'You said you can help.' },
        }) }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.querySelector('[data-mobile-offline-own-response]')?.textContent).toBe('You said you can help.');
        expect(root.textContent).not.toContain('[respond_offline]');
        expect(root.querySelector('form')).toBeNull();
    });

    it('shows guest labels and a closed debrief', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [
            guestRow('youngster', { under_18: true }),
            guestRow('parent', { is_parent: true }),
        ], {
            debrief: {
                summary: 'Debrief: completed by Lee Lead, 10 Nov 2026',
                hours: '2.50',
                participant_count: 12,
                weather_label: null,
                notes: null,
                equipment: ['Ropes A'],
                completed_at_label: '10 Nov 2026, 18:30',
                completed_by_name: 'Lee Lead',
                completed_by_avatar_url: 'https://example.test/lee.png',
                completed_by_role: 'Lead instructor',
            },
        }) }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.textContent).toContain('[under_18]');
        expect(root.textContent).toContain('[parent]');
        const debrief = details(root.querySelector('details[data-mobile-debrief]'));
        expect(debrief.open).toBe(false);
        expect(debrief.querySelector('summary')?.textContent).toContain('Debrief: completed by Lee Lead, 10 Nov 2026');
        expect(debrief.textContent).toContain('Ropes A');
        expect(debrief.textContent).toContain('Lee Lead');
        expect(debrief.textContent).toContain('LL');
    });

    it('shows cached weather and a closed timeline from the snapshot', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [], {
            weather: {
                days: [{
                    date: '2026-11-10',
                    day_label: null,
                    condition: 'light_rain',
                    condition_label: 'Light rain',
                    temperature: '6–15 °C',
                    tone: { bg: '#eff6ff', fg: '#1d4ed8', fg_dark: '#93c5fd', accent: '#60a5fa' },
                }],
                attribution_url: 'https://open-meteo.com/',
                attribution_label: 'Open-Meteo.com',
            },
            timeline: {
                summary: 'Recent activity (1)',
                items: [{
                    id: 'activity-1',
                    when_label: '9 Nov 2026, 18:00',
                    html: '<strong>Casey</strong> said they <strong>can help</strong>.',
                }],
            },
        }) }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.querySelector('[data-mobile-weather]')?.textContent).toContain('6–15 °C');
        expect(root.querySelector('[data-mobile-weather]')?.textContent).toContain('Light rain');
        const timeline = details(root.querySelector('details[data-mobile-timeline]'));
        expect(timeline.open).toBe(false);
        expect(timeline.querySelector('summary')?.textContent).toContain('Recent activity (1)');
        expect(timeline.textContent).toContain('Casey');
        expect(timeline.innerHTML).toContain('<strong>can help</strong>');
    });

    it('shows a closed comments section and no composer offline', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [], {
            comments: {
                summary: 'Comments (1), latest from Ada',
                summary_short: 'Comments (1)',
                can_post: true,
                items: [{
                    id: 'comment-1',
                    author: 'Ada',
                    body_html: '<p>Bring helmets.</p>',
                    when: 'just now',
                    when_full: '10 Nov 2026, 14:00',
                    when_iso: '2026-11-10T14:00:00+00:00',
                    state: '',
                    trashed: false,
                    is_manager: false,
                    is_lead: true,
                    is_assignee: false,
                    avatar_url: '',
                    lead_tone: null,
                }],
            },
        }) }]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();

        const comments = details(root.querySelector('details[data-mobile-comments]'));
        expect(comments.open).toBe(false);
        expect(comments.querySelector('summary')?.textContent).toContain('Comments (1), latest from Ada');
        expect(comments.textContent).toContain('Bring helmets.');
        expect(comments.textContent).toContain('[lead_badge]');
        expect(root.querySelector('[data-mobile-comment-composer]')).toBeNull();
        expect(root.textContent).toContain('[comment_offline]');
    });

    it('refuses to show data owned by a different viewer', async () => {
        const store = createMemoryStore();
        await seed(store);

        await app(store, { name: 'list' }, { now: EVENING_BEFORE }, { viewer: () => 'viewer-2' }).render();

        expect(root.textContent).toContain('[signed_out]');
        expect(root.textContent).not.toContain('Climbing');
    });
});

describe('offline person', () => {
    it('withholds tomorrow\'s emergency contact tonight: no checkbox and no tel link', async () => {
        const store = createMemoryStore();
        await seed(store);

        await app(store, personRoute, { now: EVENING_BEFORE }).render();

        const emergency = details(root.querySelector('#emergency'));
        expect(emergency.textContent).toContain(`Available from ${formatInstant(at('2026-11-10T00:00:00Z'), 'Europe/London')}.`);
        expect(emergency.querySelector('input[type="checkbox"]')).toBeNull();
        expect(root.innerHTML).not.toContain('tel:07111111222');
        expect(root.innerHTML).not.toContain('Lee Contact');
    });

    it('stays locked tonight even with a grant from another booking', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([{ type: 'put', store: 'grants', value: { key: `${VIEWER}:${LEAD}:emergency_contact`, viewer: VIEWER, subject_id: LEAD, section: 'emergency_contact', granted_at: EVENING_BEFORE, expires_at: EVENING_BEFORE + GRANT_MS } }]);

        await app(store, personRoute, { now: EVENING_BEFORE }).render();

        expect(root.querySelector('#emergency input[type="checkbox"]')).toBeNull();
        expect(root.innerHTML).not.toContain('tel:07111111222');
    });

    it('gates each section separately and reveals for exactly 30 minutes after acknowledging', async () => {
        const store = createMemoryStore();
        await seed(store);
        const clock = { now: ON_THE_DAY };
        const person = app(store, personRoute, clock);
        await person.render();

        expect(root.querySelectorAll('form[data-mobile-offline-ack]')).toHaveLength(2);

        await submitAck('emergency_contact');

        expect(root.innerHTML).toContain('tel:07111111222');
        expect(details(root.querySelector('#emergency')).open).toBe(true);
        expect(root.querySelector('form[data-mobile-offline-ack="contact_details"]')).not.toBeNull();
        expect(root.innerHTML).not.toContain('tel:07000111222');
        expect(store.dump('audit')).toHaveLength(1);

        clock.now = ON_THE_DAY + GRANT_MS - 1;
        await person.render();
        expect(root.innerHTML).toContain('tel:07111111222');

        clock.now = ON_THE_DAY + GRANT_MS;
        await person.render();
        expect(root.innerHTML).not.toContain('tel:07111111222');
        expect(root.querySelector('form[data-mobile-offline-ack="emergency_contact"]')).not.toBeNull();
    });

    it('keeps details hidden when the acknowledgement cannot be saved', async () => {
        const store = createMemoryStore();
        await seed(store);
        await app(store, personRoute, { now: ON_THE_DAY }).render();
        store.failBatches = true;

        await submitAck('emergency_contact');

        expect(root.textContent).toContain('[ack_failed]');
        expect(root.innerHTML).not.toContain('tel:07111111222');
    });

    it('ignores an unticked confirmation', async () => {
        const store = createMemoryStore();
        await seed(store);
        await app(store, personRoute, { now: ON_THE_DAY }).render();

        const ack = form(root.querySelector('form[data-mobile-offline-ack="emergency_contact"]'));
        ack.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(store.dump('grants')).toEqual([]);
    });

    it('drops contact values at the end of the last day, even under a grant', async () => {
        const store = createMemoryStore();
        await seed(store, { people: [personSnapshot(LEAD, { retain_until: '2026-11-12T00:00:00+00:00', qualifications: { relevant: [], other: [] } })] });
        await store.batch([{ type: 'put', store: 'grants', value: { key: `${VIEWER}:${LEAD}:emergency_contact`, viewer: VIEWER, subject_id: LEAD, section: 'emergency_contact', granted_at: at('2026-11-10T23:50:00Z'), expires_at: at('2026-11-11T00:20:00Z') } }]);

        const clock = { now: at('2026-11-10T23:59:00Z') };
        const person = app(store, personRoute, clock);
        await person.render();
        expect(root.innerHTML).toContain('tel:07111111222');

        clock.now = at('2026-11-11T00:00:00Z');
        await person.render();
        expect(root.innerHTML).not.toContain('tel:07111111222');
        expect(JSON.stringify(store.dump('people'))).not.toContain('07111111222');
    });

    it('shows the manager message for a missing emergency contact without a gate', async () => {
        const store = createMemoryStore();
        const base = personSnapshot();
        await seed(store, {
            people: [personSnapshot(LEAD, {
                contact: { ...base.contact, phone: null, is_manager: true, emergency: { ...base.contact?.emergency, visible_from: null, on_file: false, name: null, phone: null } },
            })],
        });

        await app(store, personRoute, { now: EVENING_BEFORE }).render();

        expect(root.textContent).toContain('[no_emergency]');
        expect(root.querySelector('form')).toBeNull();
    });
});

describe('offline task from a warmed booking', () => {
    it('opens a warmed task and sends Back to the booking', async () => {
        const store = createMemoryStore();
        await seed(store);
        await store.batch([
            { type: 'put', store: 'bookings', value: bookingDetail(BOOKING, [guestRow(LEAD)], {
                tasks: { summary: 'Tasks (1)', open: false, items: [taskRow(TASK, {
                    can_complete: false,
                    assignee_name: 'Alex Assignee',
                    assignee_avatar_url: 'https://example.test/alex.png',
                })] },
            }) },
            { type: 'put', store: 'tasks', value: { ...taskSnapshot(), parent_booking_ids: [BOOKING], assignee_name: 'Alex Assignee', assignee_avatar_url: 'https://example.test/alex.png' } },
        ]);

        await app(store, { name: 'booking', bookingId: BOOKING }, { now: ON_THE_DAY }).render();
        expect(root.textContent).toContain('Tasks (1)');
        expect(root.querySelector(`a[href="/m/tasks/${TASK}?from=${BOOKING}"]`)).not.toBeNull();
        expect(root.querySelector('[data-mobile-booking-tasks] [title="Assigned to Alex Assignee"]')).not.toBeNull();
        expect(root.querySelector('[data-mobile-booking-tasks]')?.textContent).toContain('AA');
        expect(root.querySelector('form')).toBeNull();

        await app(store, { name: 'task', taskId: TASK, fromBookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.textContent).toContain('Check ropes');
        expect(root.textContent).toContain('Alex Assignee');
        expect(root.querySelector('[data-mobile-offline-task]')?.textContent).toContain('AA');
        expect(root.textContent).toContain('[complete_offline]');
        expect(root.querySelector('form')).toBeNull();
        expect(document.querySelector('[data-mobile-back]')?.getAttribute('href')).toBe(`/m/bookings/${BOOKING}`);
        expect(root.textContent).toContain('Related bookings (1)');
    });

    it('does not open a task that was never warmed', async () => {
        const store = createMemoryStore();
        await seed(store);

        await app(store, { name: 'task', taskId: TASK, fromBookingId: BOOKING }, { now: ON_THE_DAY }).render();

        expect(root.textContent).toContain('[missing_task]');
    });
});

describe('formatInstant', () => {
    it('formats in the booking timezone, not the device timezone', () => {
        expect(formatInstant(at('2026-07-01T23:30:00Z'), 'Europe/London')).toContain('00:30');
        expect(formatInstant(at('2026-07-01T23:30:00Z'), 'America/Los_Angeles')).toContain('16:30');
    });
});
