import { parseAgendaPayload } from './cache/payloads.js';
import type { AgendaRow, ChipTone } from './cache/payloads.js';

const CHIP =
    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs';
const CHIP_NEUTRAL = `${CHIP} bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-300`;
const CHIP_TONE = `${CHIP} mobile-chip mobile-chip--tone`;

function htmlText(value: unknown): string {
    if (value === null || value === undefined) {
        return '';
    }

    if (typeof value === 'string') {
        return value;
    }

    if (typeof value === 'number' || typeof value === 'boolean' || typeof value === 'bigint') {
        return value.toString();
    }

    return '';
}

export function escapeHtml(value: unknown) {
    return htmlText(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function chipStyle(tone: ChipTone | null | undefined) {
    if (!tone?.bg || !tone.fg || !tone.fg_dark || !tone.accent) {
        return '';
    }

    return ` style="--mobile-chip-bg:${escapeHtml(tone.bg)};--mobile-chip-fg:${escapeHtml(tone.fg)};--mobile-chip-fg-dark:${escapeHtml(tone.fg_dark)};--mobile-chip-accent:${escapeHtml(tone.accent)}"`;
}

export function chip(iconSvg: string, text: unknown, tone: ChipTone | null | undefined = null) {
    const styled = chipStyle(tone);

    if (styled === '') {
        return `<span class="${CHIP_NEUTRAL}">${iconSvg}<span>${escapeHtml(text)}</span></span>`;
    }

    return `<span class="${CHIP_TONE}"${styled}>${iconSvg}<span>${escapeHtml(text)}</span></span>`;
}

export const ICONS = {
    clock: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
    map: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/></svg>',
    team: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.547 3.199a3.001 3.001 0 0 1-.547-1.999m0 0a3 3 0 1 0-5.196-2.24M12 15.75a3 3 0 1 1-5.196-2.24m5.196 2.24a3.001 3.001 0 0 1-.547 1.999m0 0a9.094 9.094 0 0 1-3.742.479 3 3 0 0 1-4.682-2.72m10.97-3.718a3 3 0 1 0-5.196-2.24"/></svg>',
    star: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z"/></svg>',
    question: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z"/></svg>',
    check: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
    chevron: '<svg class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>',
    chevronUp: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 15.75 7.5-7.5 7.5 7.5"/></svg>',
    chevronDown: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>',
    minus: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14"/></svg>',
    arrowPath: '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>',
};

export function taskStatusIcon(status: string | null | undefined, overdue = false) {
    if (overdue) {
        return ICONS.clock;
    }

    if (status === 'in-process') {
        return ICONS.arrowPath;
    }

    if (status === 'completed') {
        return ICONS.check;
    }

    if (status === 'cancelled') {
        return DECLINED_ICON;
    }

    return ICONS.clock;
}

export function taskPriorityIcon(priority: number | string | null | undefined) {
    if (Number(priority) === 1) {
        return ICONS.chevronUp;
    }

    if (Number(priority) === 9) {
        return ICONS.chevronDown;
    }

    return ICONS.minus;
}

export function taskResponseIcon(status: string | null | undefined) {
    if (status === 'in-process') {
        return ICONS.arrowPath;
    }

    if (status === 'accepted' || status === 'completed') {
        return ICONS.check;
    }

    if (status === 'declined') {
        return DECLINED_ICON;
    }

    if (status === 'tentative') {
        return ICONS.question;
    }

    return ICONS.clock;
}

export const DECLINED_ICON =
    '<svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>';

export function attendanceIcon(attendance: string | null | undefined) {
    if (attendance === 'accepted' || attendance === 'tentative') {
        return ICONS.check;
    }

    if (attendance === 'declined') {
        return DECLINED_ICON;
    }

    return ICONS.question;
}

function renderRow(booking: AgendaRow & { is_lead_label?: string }) {
    const bar = booking.attendance_bar ? ` ${escapeHtml(booking.attendance_bar)}` : '';
    const context = booking.context
        ? ` <span class="font-normal text-zinc-500 dark:text-zinc-400">· ${escapeHtml(booking.context)}</span>`
        : '';

    const chips = [
        chip(ICONS.clock, booking.time_label),
        booking.venue_name ? chip(ICONS.map, booking.venue_name) : '',
        booking.team_name ? chip(ICONS.team, booking.team_name, booking.team_chip) : '',
        booking.is_tentative ? chip(ICONS.question, booking.status_label, booking.status_chip) : '',
        booking.is_lead ? chip(ICONS.star, booking.is_lead_label ?? '', booking.lead_chip) : '',
        booking.attendance_label
            ? chip(attendanceIcon(booking.attendance), booking.attendance_label, booking.attendance_chip)
            : '',
    ]
        .filter(Boolean)
        .join('');

    return `<li>
        <a href="${escapeHtml(booking.url)}" data-mobile-nav="push" class="mobile-booking-row relative block rounded-r-xl border border-zinc-950/5 border-s-0 bg-white px-3 py-3 transition-colors hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:hover:bg-zinc-800${bar}">
            <div class="flex items-start gap-2">
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-sm font-semibold text-zinc-950 dark:text-white">${escapeHtml(booking.title)}${context}</p>
                    <div class="flex flex-wrap items-center gap-2">${chips}</div>
                </div>
                ${ICONS.chevron}
            </div>
        </a>
    </li>`;
}

export function renderBookingsList(root: HTMLElement, payload: { bookings: AgendaRow[] }, copy: { emptyHtml: string, leadLabel: string }) {
    const bookings = Array.isArray(payload.bookings) ? payload.bookings : [];

    if (bookings.length === 0) {
        root.innerHTML = copy.emptyHtml;

        return;
    }

    const days = new Map<string, { label: string, items: (AgendaRow & { is_lead_label?: string })[] }>();

    for (const booking of bookings) {
        const key = booking.day_key ?? '';
        let day = days.get(key);

        if (!day) {
            day = { label: booking.day_label ?? key, items: [] };
            days.set(key, day);
        }

        day.items.push({ ...booking, is_lead_label: copy.leadLabel });
    }

    const sections = [...days.values()]
        .map((day) => {
            const rows = day.items.map((booking) => renderRow(booking)).join('');

            return `<section class="space-y-2">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">${escapeHtml(day.label)}</h2>
                <ul class="space-y-2">${rows}</ul>
            </section>`;
        })
        .join('');

    root.innerHTML = `<div class="space-y-6">${sections}</div>`;
}

export async function refreshBookingsList(root: HTMLElement) {
    const url = root.dataset.mobileBookingsUrl;

    if (!url) {
        throw new Error('Missing data-mobile-bookings-url');
    }

    const emptyTemplate = root.querySelector('template[data-mobile-bookings-empty]');
    const emptyHtml = emptyTemplate instanceof HTMLTemplateElement ? emptyTemplate.innerHTML : '';

    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error(`Bookings refresh failed (${String(response.status)})`);
    }

    const payload: unknown = await response.json();
    const parsed = parseAgendaPayload(payload);

    if (parsed === null) {
        throw new Error('Bookings refresh returned an unreadable payload');
    }

    const emptyNode = emptyTemplate instanceof HTMLTemplateElement ? emptyTemplate.cloneNode(true) : null;

    renderBookingsList(root, parsed, {
        emptyHtml,
        leadLabel: root.dataset.mobileBookingsLeadLabel ?? '',
    });

    if (emptyNode instanceof HTMLTemplateElement) {
        root.prepend(emptyNode);
    }

    document.dispatchEvent(new CustomEvent('mobile:warm'));
}
