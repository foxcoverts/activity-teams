import { acknowledgeOffline, activeGrant } from '../cache/acknowledgements.js';
import { TransportError, createHttp } from '../cache/http.js';
import { parseWarmMeta } from '../cache/payloads.js';
import { metaValue, owner, prune, savedAgenda, savedBooking, savedPeople, savedPerson, savedTask } from '../cache/repository.js';
import { SECTIONS, contactState, nextBoundary, personBoundaries, personOpenable } from '../cache/rules.js';
import { openStore } from '../cache/store.js';
import { initDirections } from '../directions.js';
import { initRelatedBookings } from '../related-bookings.js';
import { setShare, type Share } from '../share.js';
import type { SharePayload } from '../cache/payloads.js';
import { renderBookingHtml, renderListHtml, renderMessageHtml, renderPersonHtml, renderTaskHtml } from './render.js';

export const VIEWER_KEY = 'mobile.viewer';
const MAX_TIMER_MS = 2 ** 31 - 1;

function parseCopy(text: string | null): Record<string, string> {
    try {
        const parsed: unknown = JSON.parse(text ?? '{}');

        if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
            return {};
        }

        const copy: Record<string, string> = {};

        for (const [key, value] of Object.entries(parsed)) {
            if (typeof value === 'string') {
                copy[key] = value;
            }
        }

        return copy;
    } catch {
        return {};
    }
}

export function parseRoute(pathname: string, search = ''): { name: 'list' } | { name: 'booking', bookingId: string } | { name: 'person', bookingId: string, personId: string } | { name: 'task', taskId: string, fromBookingId: string | null } {
    const path = pathname.replace(/\/+$/, '');
    const person = /^\/m\/bookings\/([^/]+)\/people\/([^/]+)$/.exec(path);

    if (person) {
        const bookingId = person[1];
        const personId = person[2];

        if (bookingId !== undefined && personId !== undefined) {
            return { name: 'person', bookingId: decodeURIComponent(bookingId), personId: decodeURIComponent(personId) };
        }
    }

    const booking = /^\/m\/bookings\/([^/]+)$/.exec(path);

    if (booking) {
        const bookingId = booking[1];

        if (bookingId !== undefined) {
            return { name: 'booking', bookingId: decodeURIComponent(bookingId) };
        }
    }

    const task = /^\/m\/tasks\/([^/]+)$/.exec(path);

    if (task) {
        const from = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search).get('from');

        const taskId = task[1];

        if (taskId !== undefined) {
            return { name: 'task', taskId: decodeURIComponent(taskId), fromBookingId: from };
        }
    }

    return { name: 'list' };
}

export function storedViewer(storage = globalThis.localStorage) {
    try {
        return storage.getItem(VIEWER_KEY) ?? null;
    } catch {
        return null;
    }
}

/**
 * Offline renderer for the precached `/m/offline` shell. Reads only from IndexedDB, and
 * only when the stored owner matches the viewer this browser last saw signed in.
 */
export function createOfflineApp({ root, store, copy, route, bookingsUrl, viewer, now = Date.now, doc = document, openSection = null }: { root: HTMLElement, store: import('../cache/schema.js').Store, copy: Record<string, string>, route: ReturnType<typeof parseRoute>, bookingsUrl: string, viewer: () => string | null, now?: () => number, doc?: Document, openSection?: string | null, }) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let error: string | null = null;
    let open = openSection;

    const shareOf = (share: SharePayload | null | undefined): Share | null => (
        share && typeof share.title === 'string' && typeof share.url === 'string'
            ? { title: share.title, url: share.url, calendar_url: share.calendar_url, email_invite_url: share.email_invite_url }
            : null
    );

    const chrome = (title: string, backUrl: string | null, share: SharePayload | null = null) => {
        const heading = doc.querySelector('[data-mobile-title]');
        const back = doc.querySelector('[data-mobile-back]');

        setShare(doc, shareOf(share));

        if (heading) {
            heading.textContent = title;
        }

        doc.title = `${title} · ${copy.app_name ?? ''}`;

        if (back instanceof HTMLAnchorElement) {
            back.hidden = !backUrl;

            if (backUrl) {
                back.href = backUrl;
            }
        }
    };

    const schedule = (instants: unknown[], at: number) => {
        if (timer !== undefined) {
            clearTimeout(timer);
        }

        const next = nextBoundary(instants, at);

        if (next !== null) {
            timer = setTimeout(() => void render(), Math.min(next - at + 50, MAX_TIMER_MS));
        }
    };

    const hideBrokenAvatars = () => {
        root.querySelectorAll('img[data-mobile-avatar]').forEach((img) => {
            if (!(img instanceof HTMLImageElement)) {
                return;
            }

            if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
                img.remove();

                return;
            }

            img.addEventListener('error', () => { img.remove(); }, { once: true });
        });
    };

    const message = (text: string, action: { href: string, label: string } | null = null) => {
        root.innerHTML = renderMessageHtml(text, action);
    };

    async function grantsFor(currentViewer: string, personId: string, at: number) {
        return {
            phone: await activeGrant(store, currentViewer, personId, SECTIONS.phone, at),
            emergency: await activeGrant(store, currentViewer, personId, SECTIONS.emergency, at),
        };
    }

    async function render() {
        const at = now();
        const currentViewer = viewer();

        if (timer !== undefined) {
            clearTimeout(timer);
        }

        if (!currentViewer || (await owner(store)) !== currentViewer) {
            chrome(copy.bookings ?? '', null);
            message(copy.signed_out ?? '');

            return;
        }

        await prune(store, at);

        if (route.name === 'list') {
            const agenda = await savedAgenda(store, at);

            chrome(copy.bookings ?? '', null);
            root.innerHTML = renderListHtml({ agenda, warm: parseWarmMeta(await metaValue(store, 'warm')), copy });
            schedule(agenda.map((row) => row.retain_until), at);

            return;
        }

        if (route.name === 'task') {
            const task = await savedTask(store, route.taskId, at);
            const fromBooking = route.fromBookingId ? await savedBooking(store, route.fromBookingId, at) : null;
            const parentId = (task?.parent_booking_ids ?? []).map(String).find(Boolean) ?? null;
            const parent = fromBooking ?? (parentId ? await savedBooking(store, parentId, at) : null);
            const backUrl = parent?.url ?? bookingsUrl;

            if (!task) {
                chrome(parent?.title ?? copy.bookings ?? '', backUrl);
                message(copy.missing_task ?? '', { href: backUrl, label: parent ? (parent.title ?? '') : (copy.back_to_bookings ?? '') });

                return;
            }

            chrome(task.summary ?? '', backUrl, task.share ?? null);
            root.innerHTML = renderTaskHtml({ task, copy });
            hideBrokenAvatars();
            initDirections(doc);
            initRelatedBookings(doc);

            return;
        }

        const booking = await savedBooking(store, route.bookingId, at);

        if (route.name === 'booking') {
            if (!booking) {
                chrome(copy.bookings ?? '', bookingsUrl);
                message(copy.missing_booking ?? '', { href: bookingsUrl, label: copy.back_to_bookings ?? '' });

                return;
            }

            const people = await savedPeople(store, route.bookingId, at);

            chrome(booking.title ?? '', bookingsUrl, booking.share ?? null);
            root.innerHTML = renderBookingHtml({ booking, people, now: at, copy });
            hideBrokenAvatars();
            initDirections(doc);
            initRelatedBookings(doc);
            schedule([booking.retain_until, ...[...people.values()].flatMap((person) => personBoundaries(person, []))], at);

            return;
        }

        const person = booking ? await savedPerson(store, route.bookingId, route.personId, at) : null;

        if (!booking || !person || !personOpenable(person, at)) {
            const backUrl = booking?.url ?? bookingsUrl;

            chrome(booking?.title ?? copy.bookings ?? '', backUrl);
            message(copy.missing_person ?? '', { href: backUrl, label: booking ? (booking.title ?? '') : (copy.back_to_bookings ?? '') });

            if (booking && person) {
                schedule(personBoundaries(person, []), at);
            }

            return;
        }

        const grants = await grantsFor(currentViewer, person.id, at);

        chrome(person.name ?? '', booking.url ?? bookingsUrl);
        root.innerHTML = renderPersonHtml({
            person,
            grants: { phone: grants.phone ?? null, emergency: grants.emergency ?? null },
            timezone: booking.timezone ?? undefined,
            now: at,
            copy,
            error,
            openSection: open,
        });
        hideBrokenAvatars();
        schedule(personBoundaries(person, [grants.phone, grants.emergency]), at);
    }

    async function acknowledge(form: HTMLFormElement) {
        const section = form.dataset.mobileOfflineAck;
        const checkbox = form.querySelector('input[name="confirm"]');

        if (route.name !== 'person' || !(checkbox instanceof HTMLInputElement) || !checkbox.checked) {
            return;
        }

        const at = now();
        const currentViewer = viewer();
        const person = await savedPerson(store, route.bookingId, route.personId, at);
        const key = section === SECTIONS.phone ? 'phone' : 'emergency';

        if (section !== SECTIONS.phone && section !== SECTIONS.emergency) {
            return;
        }
        const contact = person?.contact?.[key];

        open = key;
        error = null;

        // The window may have closed while the form was showing; never grant outside it.
        if (currentViewer && contact && contactState(contact, null, at).state === 'gate') {
            const grant = await acknowledgeOffline({
                store,
                viewer: currentViewer,
                bookingId: route.bookingId,
                subjectId: route.personId,
                section,
                now: at,
            });

            error = grant ? null : (copy.ack_failed ?? '');
        }

        await render();
    }

    root.addEventListener('submit', (event) => {
        const form = event.target;

        if (form instanceof HTMLFormElement && form.dataset.mobileOfflineAck) {
            event.preventDefault();
            void acknowledge(form);
        }
    });

    return {
        render,
        stop: () => {
            if (timer !== undefined) {
                clearTimeout(timer);
            }
        },
    };
}

/**
 * Start the offline shell. When the connection returns, reload so the network-first
 * worker serves the real page (or sign-in).
 */
export async function bootOffline(doc = document) {
    const root = doc.querySelector('[data-mobile-offline-root]');
    const copyNode = doc.querySelector('[data-mobile-offline-copy]');

    if (!(root instanceof HTMLElement) || !copyNode) {
        return;
    }

    const copy = parseCopy(copyNode.textContent);
    const bookingsUrl = root.dataset.mobileBookingsUrl ?? '/m/bookings';
    let store;

    try {
        store = await openStore();
    } catch {
        root.innerHTML = renderMessageHtml(copy.storage_unavailable ?? '');

        return;
    }

    const hash = window.location.hash.slice(1);
    const app = createOfflineApp({
        root,
        store,
        copy,
        route: parseRoute(window.location.pathname, window.location.search),
        bookingsUrl,
        viewer: () => storedViewer(),
        openSection: hash === 'phone' || hash === 'emergency' ? hash : null,
    });

    await app.render();

    const http = createHttp();
    const reconnect = async () => {
        try {
            await http.getJson('/m/api/ok');
        } catch (error) {
            if (error instanceof TransportError) {
                return;
            }
        }

        window.location.reload();
    };

    window.addEventListener('online', () => void reconnect());
    doc.addEventListener('mobile:offline-refresh', () => void app.render().then(reconnect));
    doc.addEventListener('visibilitychange', () => {
        if (doc.visibilityState === 'visible') {
            void app.render();
        }
    });
    window.addEventListener('pageshow', () => void app.render());

    try {
        const channel = new BroadcastChannel('mobile-viewer');
        channel.onmessage = () => void app.render();
    } catch {
        // BroadcastChannel unsupported: the owner check on each render still applies.
    }
}
