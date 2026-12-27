import { HttpError, TransportError } from './http.js';
import type { HttpClient } from './http.js';
import type { AgendaRow, BookingDetail, GuestRow, PersonSnapshot, TaskSnapshot } from './payloads.js';

export const VIEWER = 'viewer-1';
export const BOOKING = 'booking-1';
export const LEAD = 'lead-1';
export const TASK = 'task-1';

export const at = (iso: string): number => Date.parse(iso);

export function agendaRow(id = BOOKING, overrides: Partial<AgendaRow> = {}): AgendaRow {
    return {
        id,
        title: 'Climbing',
        start_at: '2026-11-10T14:00:00+00:00',
        end_at: '2026-11-10T18:00:00+00:00',
        warm_from: '2026-11-09T00:00:00+00:00',
        retain_until: '2026-11-11T00:00:00+00:00',
        data_url: `/m/data/bookings/${id}`,
        url: `/m/bookings/${id}`,
        day_key: '2026-11-10',
        day_label: 'Tue 10 Nov',
        time_label: '14:00 – 18:00',
        ...overrides,
    };
}

export function bookingDetail(id = BOOKING, people: GuestRow[] = [], overrides: Partial<BookingDetail> = {}): BookingDetail {
    return {
        ...agendaRow(id),
        when_label: 'Tue 10 Nov 2026, 14:00 – 18:00',
        timezone: 'Europe/London',
        status_label: 'Confirmed',
        can_see_guest_list: true,
        guest_list: {
            groups: [{ key: 'accepted', label: 'Going', open: true, people }],
            show_qualified: false,
            show_keys: false,
        },
        ...overrides,
    };
}

export function guestRow(id: string, overrides: Partial<GuestRow> = {}): GuestRow {
    return {
        id,
        name: `Person ${id}`,
        avatar_url: 'https://example.test/avatar.png',
        status: 'accepted',
        status_label: 'Going',
        guest: false,
        under_18: false,
        is_parent: false,
        qualified: false,
        key_badge: null,
        can_open: false,
        can_warm: true,
        url: `/m/bookings/${BOOKING}/people/${id}`,
        snapshot_url: `/m/data/bookings/${BOOKING}/people/${id}`,
        ...overrides,
    };
}

export function taskRow(id = TASK, overrides: Record<string, unknown> = {}) {
    return {
        id,
        summary: 'Check ropes',
        overdue: false,
        url: `/m/tasks/${id}?from=${BOOKING}`,
        data_url: `/m/data/tasks/${id}`,
        can_warm: true,
        can_complete: true,
        assigned_to_viewer: false,
        complete_url: `/m/tasks/${id}/complete`,
        ...overrides,
    };
}

export function taskSnapshot(id = TASK, overrides: Partial<TaskSnapshot> = {}): TaskSnapshot {
    return {
        id,
        url: `/m/tasks/${id}`,
        data_url: `/m/data/tasks/${id}`,
        summary: 'Check ropes',
        notes_html: null,
        status_label: 'Not started',
        overdue: false,
        can_respond: false,
        can_complete: true,
        comments: null,
        related_bookings: {
            summary: 'Related bookings (1)',
            hidden_past_count: 0,
            items: [{ id: BOOKING, label: 'Climbing', url: `/m/bookings/${BOOKING}`, past: false }],
        },
        share: { title: 'Check ropes', url: 'https://example.test/tasks/1' },
        ...overrides,
    };
}

export function personSnapshot(id = LEAD, overrides: Partial<PersonSnapshot> = {}): PersonSnapshot {
    return {
        booking_id: BOOKING,
        id,
        name: 'Lee Lead',
        avatar_url: 'https://example.test/avatar.png',
        status: 'accepted',
        status_label: 'Going',
        is_lead: true,
        guest: false,
        under_18: false,
        is_parent: false,
        retain_until: '2026-11-11T00:00:00+00:00',
        qualifications: null,
        keys: null,
        contact: {
            phone: { visible_from: null, visible_until: '2026-11-11T00:00:00+00:00', value: '07000111222' },
            emergency: {
                visible_from: '2026-11-10T00:00:00+00:00',
                visible_until: '2026-11-11T00:00:00+00:00',
                on_file: true,
                name: 'Lee Contact',
                phone: '07111111222',
            },
            is_manager: false,
            leaders_url: null,
        },
        ...overrides,
    };
}

export type FakeCall = {
    url: string;
    body: unknown;
    csrf: string | undefined;
};

/**
 * Fake `createHttp()` driven by a route table. A route value may be a payload, an
 * HttpError status (number), 'offline', or a function returning either.
 */
export function fakeHttp(routes: Record<string, unknown>): HttpClient & { calls: FakeCall[] } {
    const calls: FakeCall[] = [];

    const respond = async (url: string, body: unknown = undefined, csrf: string | undefined = undefined) => {
        calls.push({ url, body, csrf });
        let route = routes[url];

        if (typeof route === 'function') {
            route = await (route as (body: unknown) => unknown)(body);
        }

        if (route === undefined || route === 'offline') {
            throw new TransportError(new Error(url));
        }

        if (typeof route === 'number') {
            throw new HttpError(route);
        }

        return structuredClone(route);
    };

    return {
        calls,
        getJson: (url: string) => respond(url),
        postJson: (url: string, body: unknown, csrf: string) => respond(url, body, csrf),
    };
}
