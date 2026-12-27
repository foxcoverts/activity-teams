import { DECLINED_ICON, ICONS, attendanceIcon, chip, escapeHtml, renderBookingsList, taskPriorityIcon, taskResponseIcon, taskStatusIcon } from '../bookings-list.js';
import type {
    AgendaRow,
    BookingDetail,
    BookingTaskRow,
    BookingTasks,
    ChipTone,
    CommentItem,
    CommentThread,
    ContactSection,
    DebriefPayload,
    GuestList,
    GuestRow,
    KeysToday,
    OwnResponse,
    PersonContact,
    PersonSnapshot,
    QualificationCard,
    RelatedBookings,
    StoredPerson,
    TaskSnapshot,
    TimelinePayload,
    WarmMeta,
    WeatherDay,
    WeatherPayload,
} from '../cache/payloads.js';
import { SECTIONS, contactState, instant, personOpenable } from '../cache/rules.js';

const PHONE_ICON = '<svg class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg>';
const MAP_ICON = '<svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z"/></svg>';
const DIRECTIONS_ROW = '-mx-2 select-none rounded-lg px-2 py-1.5 transition-colors [-webkit-touch-callout:none] hover:bg-zinc-50 active:bg-zinc-100 dark:hover:bg-white/5 dark:active:bg-white/10';
const DISCLOSURE = '<svg class="size-4 shrink-0 text-zinc-400 transition-transform group-open:rotate-90 dark:text-zinc-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>';

const CARD = 'rounded-xl border border-zinc-950/5 bg-white dark:border-white/10 dark:bg-zinc-900';
const HEADING = 'text-sm font-semibold text-zinc-950 dark:text-white';
const LABEL = 'text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400';
const LINK = 'inline-flex items-center gap-2 font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300';
const MUTED = 'text-sm text-zinc-600 dark:text-zinc-400';
const MARKDOWN = 'space-y-2 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0 [&_ul]:my-0 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_ol]:my-0 [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_li]:my-0';
const TASK_CHEVRON = ICONS.chevron.replace('mt-0.5 ', '');
const WEATHER_ICONS = {
    clear_sky: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 3v1.5M12 19.5V21M4.93 4.93l1.06 1.06M18.01 18.01l1.06 1.06M3 12h1.5M19.5 12H21M4.93 19.07l1.06-1.06M18.01 5.99l1.06-1.06"/></svg>',
    partly_sunny: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1.5M5.6 5.6l1.1 1.1M3 12h1.5M18.4 6.7A6 6 0 0 0 8.2 10.2 4.5 4.5 0 0 0 8.5 19h8.2A3.8 3.8 0 0 0 20 15.4 3.8 3.8 0 0 0 16.7 12"/></svg>',
    cloudy: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 18h9.2A3.8 3.8 0 0 0 20 14.4 3.8 3.8 0 0 0 16.6 11 5.5 5.5 0 0 0 6.2 12.2 3.4 3.4 0 0 0 7 18Z"/></svg>',
    foggy: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="M4 10h16M5 14h14M7 18h10"/></svg>',
    drizzle: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 15h9.2A3.8 3.8 0 0 0 20 11.4 3.8 3.8 0 0 0 16.6 8 5.5 5.5 0 0 0 6.2 9.2 3.4 3.4 0 0 0 7 15Z"/><path stroke-linecap="round" d="M9 18v1.5M12 18.5V20M15 18v1.5"/></svg>',
    light_rain: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 14h9.2A3.8 3.8 0 0 0 20 10.4 3.8 3.8 0 0 0 16.6 7 5.5 5.5 0 0 0 6.2 8.2 3.4 3.4 0 0 0 7 14Z"/><path stroke-linecap="round" d="M9 17.5 8 20M13 17.5 12 20"/></svg>',
    rain: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 14h9.2A3.8 3.8 0 0 0 20 10.4 3.8 3.8 0 0 0 16.6 7 5.5 5.5 0 0 0 6.2 8.2 3.4 3.4 0 0 0 7 14Z"/><path stroke-linecap="round" d="M8 17.5 7 21M12 17.5 11 21M16 17.5 15 21"/></svg>',
    snow: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 14h9.2A3.8 3.8 0 0 0 20 10.4 3.8 3.8 0 0 0 16.6 7 5.5 5.5 0 0 0 6.2 8.2 3.4 3.4 0 0 0 7 14Z"/><path stroke-linecap="round" d="M12 17v4M10.2 18.2l3.6 1.6M13.8 18.2l-3.6 1.6"/></svg>',
    thunderstorm: '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 13h9.2A3.8 3.8 0 0 0 20 9.4 3.8 3.8 0 0 0 16.6 6 5.5 5.5 0 0 0 6.2 7.2 3.4 3.4 0 0 0 7 13Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m13 13-2 4h3l-2 4"/></svg>',
};

const tel = (number: string | null | undefined) => `tel:${(number ?? '').replace(/[^\d+]/g, '')}`;

const initials = (name: string | null | undefined) => (name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('');

interface AvatarPerson { name?: string | null, avatar_url?: string | null }
type Copy = Record<string, string>;
type GrantTimes = { granted_at: number, expires_at: number } | null;

/**
 * Avatar with an initials fallback; offline the remote image usually fails, and the app
 * removes failed `img[data-mobile-avatar]` so the initials show.
 */
function avatar(person: AvatarPerson, size: 8 | 12) {
    const box = size === 12 ? 'size-12 text-base' : 'size-8 text-xs';

    return `<span class="relative inline-flex ${box} shrink-0 items-center justify-center overflow-hidden rounded-full bg-zinc-100 font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" aria-hidden="true">
        <span>${escapeHtml(initials(person.name))}</span>
        <img data-mobile-avatar src="${escapeHtml(person.avatar_url)}" alt="" class="absolute inset-0 size-full object-cover" loading="lazy">
    </span>`;
}

function notice(text: string | undefined) {
    return `<p class="rounded-xl border border-zinc-950/5 bg-white px-3 py-2 text-sm text-zinc-700 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-300" role="status">${escapeHtml(text)}</p>`;
}

function personField(label: string | undefined, name: string | null | undefined, avatarUrl: string | null | undefined, extra = '') {
    if (!name) {
        return '';
    }

    return `<div class="text-sm text-zinc-700 dark:text-zinc-300"><p class="${LABEL}">${escapeHtml(label)}</p><div class="mt-2 flex items-center gap-2">${avatar({ name, avatar_url: avatarUrl }, 8)}<p class="min-w-0">${escapeHtml(name)}${extra}</p></div></div>`;
}

function bookingStatusIcon(status: string | undefined) {
    if (status === 'tentative') {
        return ICONS.question;
    }

    return status === 'cancelled' ? DECLINED_ICON : ICONS.check;
}

export function formatInstant(ms: number, timezone: string | undefined) {
    const options: Intl.DateTimeFormatOptions = { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' };

    try {
        return new Intl.DateTimeFormat('en-GB', { ...options, timeZone: timezone ?? undefined }).format(ms);
    } catch {
        return new Intl.DateTimeFormat('en-GB', options).format(ms);
    }
}

export function renderListHtml({ agenda, warm, copy }: { agenda: AgendaRow[], warm: WarmMeta | { status?: string } | null, copy: Copy }) {
    const holder = document.createElement('div');

    renderBookingsList(holder, { bookings: agenda }, {
        emptyHtml: `<p class="${MUTED}">${escapeHtml(copy.empty)}</p>`,
        leadLabel: copy.lead ?? '',
    });

    return `<div class="space-y-4">
        ${notice(copy.offline_note)}
        ${warm?.status === 'partial' ? notice(copy.partial) : ''}
        ${holder.innerHTML}
    </div>`;
}

function guestRowHtml(person: GuestRow, guestList: GuestList, stored: PersonSnapshot | StoredPerson | undefined, now: number, copy: Copy) {
    const meta = [
        person.guest ? copy.guest : null,
        person.under_18 ? copy.under_18 : null,
        person.is_parent && !person.qualified ? copy.parent : null,
        guestList.show_qualified && person.qualified ? copy.qualified : null,
        guestList.show_keys && person.key_badge === 'holder' ? copy.key_holder : null,
    ].filter(Boolean).join(' · ');

    const body = `${avatar(person, 8)}
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-zinc-950 dark:text-white">${escapeHtml(person.name)}</p>
            ${meta ? `<p class="truncate text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(meta)}</p>` : ''}
        </div>`;
    const row = 'flex items-center gap-3 px-3 py-2.5';

    if (person.url && personOpenable(stored, now)) {
        return `<li><a href="${escapeHtml(person.url)}" data-mobile-nav="push" class="${row} transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">${body}${ICONS.chevron}</a></li>`;
    }

    return `<li><div class="${row}">${body}</div></li>`;
}

export function renderBookingHtml({ booking, people, now, copy }: { booking: BookingDetail, people: Map<string, PersonSnapshot | StoredPerson>, now: number, copy: Copy, }) {
    const ended = instant(booking.end_at) <= now;
    const chips = [
        chip(bookingStatusIcon(booking.status), booking.status_label, booking.status_tone),
        booking.team_name ? chip(ICONS.team, booking.team_name, booking.team_chip) : '',
        booking.is_lead ? chip(ICONS.star, copy.lead, booking.lead_chip) : '',
        booking.attendance_label ? chip(attendanceIcon(booking.attendance), booking.attendance_label, booking.attendance_chip) : '',
        ended ? chip('', copy.ended) : '',
    ].join('');

    const field = (label: string | undefined, value: string | null | undefined) => (value
        ? `<div class="text-sm text-zinc-700 dark:text-zinc-300"><p class="${LABEL}">${escapeHtml(label)}</p><p>${escapeHtml(value)}</p></div>`
        : '');
    const markdown = (label: string | undefined, html: string | null | undefined) => (html
        ? `<div class="space-y-2"><p class="${LABEL}">${escapeHtml(label)}</p><div class="${MARKDOWN}">${html}</div></div>`
        : '');
    const addressLines = Array.isArray(booking.address_lines) ? booking.address_lines : [];
    const whereText = `<div class="min-w-0 space-y-1 text-sm text-zinc-700 dark:text-zinc-300">
            <p class="${LABEL}">${escapeHtml(copy.where)}</p>
            ${booking.location_name ? `<p class="font-medium">${escapeHtml(booking.location_name)}</p>` : ''}
            ${addressLines.map((line) => `<p>${escapeHtml(line)}</p>`).join('')}
        </div>`;
    const directionsAttrs = `href="${escapeHtml(booking.directions?.google ?? '')}" target="_blank" rel="noopener" data-mobile-directions data-directions="${escapeHtml(JSON.stringify(booking.directions))}" data-directions-address="${escapeHtml([booking.location_name, ...addressLines].filter(Boolean).join(', '))}"`;
    const whereBlock = booking.directions?.google
        ? `<a ${directionsAttrs} class="flex items-start justify-between gap-3 ${DIRECTIONS_ROW}">${whereText}<span class="mt-0.5 shrink-0 text-zinc-400 dark:text-zinc-500">${MAP_ICON}<span class="sr-only">${escapeHtml(copy.directions)}</span></span></a>`
        : `<div class="flex items-start justify-between gap-3">${whereText}</div>`;
    const where = booking.location_name || addressLines.length > 0 ? whereBlock : '';

    const context = booking.context
        ? ` <span class="font-normal text-zinc-500 dark:text-zinc-400">· ${escapeHtml(booking.context)}</span>`
        : '';

    let guests = '';

    if (booking.can_see_guest_list && booking.guest_list) {
        const groups = booking.guest_list.groups ?? [];
        const body = groups.length === 0
            ? `<p class="${MUTED}">${escapeHtml(copy.no_guests)}</p>`
            : groups.map((group) => `<details class="group overflow-hidden ${CARD} open:shadow-sm"${group.open ? ' open' : ''}>
                <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
                    ${DISCLOSURE}
                    <span class="min-w-0 flex-1 truncate">${escapeHtml(group.label)}</span>
                    <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">${String((group.people ?? []).length)}</span>
                </summary>
                <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
                    ${(group.people ?? []).map((person) => guestRowHtml(person, booking.guest_list ?? {}, people.get(person.id), now, copy)).join('')}
                </ul>
            </details>`).join('');

        guests = `<section class="space-y-3"><h2 class="${HEADING}">${escapeHtml(copy.guest_list)}</h2>${body}${booking.keys_today ? keysTodayHtml(booking.keys_today, copy, people, now) : ''}</section>`;
    } else if (booking.keys_today) {
        guests = `<section class="space-y-3">${keysTodayHtml(booking.keys_today, copy, people, now)}</section>`;
    }

    return `<div class="space-y-6" data-mobile-offline-booking="${escapeHtml(booking.id)}">
        ${notice(copy.offline_note)}
        <section class="space-y-3 ${CARD} p-4">
            <div class="space-y-1">
                <p class="text-base font-semibold text-zinc-950 dark:text-white">${escapeHtml(booking.title)}${context}</p>
                <p class="${MUTED}">${escapeHtml(booking.when_label)}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">${chips}</div>
            ${where}
            ${booking.weather ? weatherHtml(booking.weather, copy) : ''}
            ${field(copy.audience, booking.audience_name)}
            ${field(copy.group, booking.group_name)}
            ${personField(copy.lead, booking.lead_instructor_name, booking.lead_instructor_avatar_url)}
            ${markdown(copy.notes, booking.notes_html)}
            ${markdown(copy.lead_notes, booking.lead_instructor_notes_html)}
        </section>
        ${booking.can_respond && !ended ? responseHtml(booking.own_response, copy) : ''}
        ${guests}
        ${booking.comments ? commentsHtml(booking.comments, copy) : ''}
        ${booking.tasks ? bookingTasksHtml(booking.tasks, copy) : ''}
        ${booking.related_bookings ? relatedBookingsHtml(booking.related_bookings, copy) : ''}
        ${booking.debrief ? debriefHtml(booking.debrief, copy) : ''}
        ${booking.timeline ? timelineHtml(booking.timeline) : ''}
    </div>`;
}

function weatherHtml(weather: WeatherPayload, copy: Copy) {
    const days = Array.isArray(weather.days) ? weather.days : [];

    if (days.length === 0) {
        return '';
    }

    const rows = days.map((day: WeatherDay) => {
        const weatherIcons: Record<string, string> = WEATHER_ICONS;
        const icon = enumIconHtml(day.condition ? (weatherIcons[day.condition] ?? WEATHER_ICONS.cloudy) : WEATHER_ICONS.cloudy, day.condition_label, day.tone);
        const dayLabel = day.day_label ?? '';
        const label = dayLabel !== ''
            ? `<span class="w-20 shrink-0 text-zinc-500 dark:text-zinc-400">${escapeHtml(dayLabel)}</span>`
            : '';

        return `<li class="flex items-center gap-2">${label}${icon}<span>${escapeHtml(day.temperature)}</span></li>`;
    }).join('');

    const attribution = weather.attribution_url && weather.attribution_label
        ? `<p class="text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(copy.weather_data_by)} <a href="${escapeHtml(weather.attribution_url)}" target="_blank" rel="noopener noreferrer" class="underline hover:no-underline">${escapeHtml(weather.attribution_label)}</a></p>`
        : '';

    return `<div class="space-y-1 text-sm text-zinc-700 dark:text-zinc-300" data-mobile-weather>
        <p class="${LABEL}">${escapeHtml(copy.weather)}</p>
        <ul class="space-y-1">${rows}</ul>
        ${attribution}
    </div>`;
}

function timelineHtml(timeline: TimelinePayload) {
    const items = Array.isArray(timeline.items) ? timeline.items : [];

    return `<details data-mobile-timeline class="group overflow-hidden ${CARD} open:shadow-sm">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1">${escapeHtml(timeline.summary)}</span>
        </summary>
        <ol class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
            ${items.map((item) => `<li class="space-y-1 px-3 py-2.5">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(item.when_label)}</p>
                <div class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_ul]:mt-1 [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5">${item.html ?? ''}</div>
            </li>`).join('')}
        </ol>
    </details>`;
}

function taskLeadingHtml(task: BookingTaskRow, copy: Copy) {
    if (task.assignee_avatar_url && task.assignee_name) {
        const label = (copy.assigned_to ?? '').replace(':name', task.assignee_name);

        return `<div class="flex items-start pt-3 pl-3">
            <span class="relative inline-flex size-7 shrink-0 items-center justify-center overflow-hidden rounded-full bg-zinc-100 text-[10px] font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" title="${escapeHtml(label)}">
                <span aria-hidden="true">${escapeHtml(initials(task.assignee_name))}</span>
                <img data-mobile-avatar src="${escapeHtml(task.assignee_avatar_url)}" alt="${escapeHtml(label)}" class="absolute inset-0 size-full object-cover" loading="lazy">
            </span>
        </div>`;
    }

    return `<div class="flex items-start pt-3 pl-3">
        <span class="flex size-7 shrink-0 items-center justify-center rounded-full border-2 border-zinc-300 dark:border-zinc-600" aria-hidden="true"></span>
    </div>`;
}

function enumIconHtml(iconSvg: string, label: string | undefined, tone: ChipTone | null | undefined) {
    if (!iconSvg || !label) {
        return '';
    }

    const style = tone?.fg && tone.fg_dark
        ? ` style="--mobile-chip-fg:${escapeHtml(tone.fg)};--mobile-chip-fg-dark:${escapeHtml(tone.fg_dark)}"`
        : '';

    return `<span class="mobile-enum-icon inline-flex shrink-0" title="${escapeHtml(label)}"${style}>${iconSvg.replace('size-3.5', 'size-4')}<span class="sr-only">${escapeHtml(label)}</span></span>`;
}

function bookingTasksHtml(tasks: BookingTasks, copy: Copy) {
    const items = Array.isArray(tasks.items) ? tasks.items : [];

    return `<details data-mobile-booking-tasks class="group overflow-hidden ${CARD} open:shadow-sm"${tasks.open ? ' open' : ''}>
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1">${escapeHtml(tasks.summary)}</span>
        </summary>
        <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">
            ${items.map((task) => {
                const showAssigneeChip = Boolean(task.assignee_name) && Boolean(task.can_complete) && !task.assigned_to_viewer;
                const chips = [
                    task.overdue ? chip('', copy.overdue, task.overdue_tone) : '',
                    showAssigneeChip ? chip('', task.assignee_name) : '',
                ].join('');

                return `<li class="flex items-stretch">
                    ${taskLeadingHtml(task, copy)}
                    <a href="${escapeHtml(task.url)}" data-mobile-nav="push" data-mobile-prefetch="never" class="flex min-w-0 flex-1 items-start gap-2 px-3 py-3 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex min-h-7 items-center gap-2">${enumIconHtml(taskPriorityIcon(task.priority), task.priority_label, task.priority_tone)}<p class="min-w-0 text-sm font-semibold text-zinc-950 dark:text-white">${escapeHtml(task.summary)}</p></div>
                            ${chips ? `<div class="flex flex-wrap items-center gap-2">${chips}</div>` : ''}
                        </div>
                        <span class="flex h-7 shrink-0 items-center">${TASK_CHEVRON}</span>
                    </a>
                </li>`;
            }).join('')}
        </ul>
    </details>`;
}

function relatedBookingsHtml(related: RelatedBookings, copy: Copy) {
    const items = Array.isArray(related.items) ? related.items : [];
    const hiddenPast = related.hidden_past_count ?? 0;
    const upcomingEmpty = hiddenPast > 0 && items.every((item) => item.past);

    return `<details data-mobile-related-bookings class="group overflow-hidden ${CARD} open:shadow-sm">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1">${escapeHtml(related.summary)}</span>
        </summary>
        <div class="border-t border-zinc-200 dark:border-white/10">
            ${hiddenPast > 0
                ? `<div class="px-3 pt-3"><button type="button" data-mobile-show-past class="text-sm font-medium text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300"><span data-mobile-show-past-label>${escapeHtml(copy.show_past)}</span><span data-mobile-hide-past-label hidden>${escapeHtml(copy.hide_past)}</span></button></div>`
                : ''}
            <ul class="divide-y divide-zinc-200 dark:divide-white/10">
                ${items.map((item) => `<li${item.past ? ' data-mobile-past-booking hidden' : ''}>
                    <a href="${escapeHtml(item.url)}" data-mobile-nav="push" class="flex items-center gap-3 px-3 py-2.5 transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">
                        <p class="min-w-0 flex-1 text-sm font-medium text-zinc-950 dark:text-white">${escapeHtml(item.label)}${item.past ? ` <span class="font-normal text-zinc-500 dark:text-zinc-400">(${escapeHtml(copy.past)})</span>` : ''}</p>
                        ${ICONS.chevron}
                    </a>
                </li>`).join('')}
            </ul>
            ${upcomingEmpty ? `<p class="${MUTED} px-3 py-3" data-mobile-no-upcoming>${escapeHtml(copy.no_upcoming)}</p>` : ''}
        </div>
    </details>`;
}

export function renderTaskHtml({ task, copy }: { task: TaskSnapshot, copy: Copy }) {
    const chips = [
        chip(taskStatusIcon(task.status, task.overdue), task.overdue ? copy.overdue : task.status_label, task.status_tone),
        task.team_name ? chip(ICONS.team, task.team_name, task.team_chip) : '',
        task.own_response_label ? chip(taskResponseIcon(task.own_response), task.own_response_label, task.own_response_tone) : '',
    ].join('');
    const field = (label: string | undefined, value: string | null | undefined) => (value
        ? `<div class="text-sm text-zinc-700 dark:text-zinc-300"><p class="${LABEL}">${escapeHtml(label)}</p><p>${escapeHtml(value)}</p></div>`
        : '');
    const addressLines = Array.isArray(task.address_lines) ? task.address_lines : [];
    const whereText = `<div class="min-w-0 space-y-1 text-sm text-zinc-700 dark:text-zinc-300">
            <p class="${LABEL}">${escapeHtml(copy.where)}</p>
            ${task.location_name ? `<p class="font-medium">${escapeHtml(task.location_name)}</p>` : ''}
            ${addressLines.map((line) => `<p>${escapeHtml(line)}</p>`).join('')}
        </div>`;
    const directionsAttrs = `href="${escapeHtml(task.directions?.google ?? '')}" target="_blank" rel="noopener" data-mobile-directions data-directions="${escapeHtml(JSON.stringify(task.directions))}" data-directions-address="${escapeHtml([task.location_name, ...addressLines].filter(Boolean).join(', '))}"`;
    const whereBlock = task.directions?.google
        ? `<a ${directionsAttrs} class="flex items-start justify-between gap-3 ${DIRECTIONS_ROW}">${whereText}<span class="mt-0.5 shrink-0 text-zinc-400 dark:text-zinc-500">${MAP_ICON}<span class="sr-only">${escapeHtml(copy.directions)}</span></span></a>`
        : `<div class="flex items-start justify-between gap-3">${whereText}</div>`;
    const where = task.location_name || addressLines.length > 0 ? whereBlock : '';

    return `<div class="space-y-6" data-mobile-offline-task="${escapeHtml(task.id)}">
        ${notice(copy.offline_note)}
        <section class="space-y-3 ${CARD} p-4">
            <div class="flex items-center gap-2">${enumIconHtml(taskPriorityIcon(task.priority), task.priority_label, task.priority_tone)}<p class="min-w-0 flex-1 text-base font-semibold text-zinc-950 dark:text-white">${escapeHtml(task.summary)}</p></div>
            <div class="flex flex-wrap items-center gap-2">${chips}</div>
            ${task.notes_html ? `<div class="space-y-2"><p class="${LABEL}">${escapeHtml(copy.notes)}</p><div class="${MARKDOWN}">${task.notes_html}</div></div>` : ''}
            ${where}
            ${field(copy.started, task.started_label)}
            ${field(copy.due, task.due_label)}
            ${field(copy.completed, task.completed_label)}
            ${personField(copy.assignee, task.assignee_name, task.assignee_avatar_url)}
        </section>
        ${task.can_respond ? notice(copy.respond_offline) : ''}
        ${task.can_complete ? notice(copy.complete_offline) : ''}
        ${task.comments ? commentsHtml(task.comments, copy) : ''}
        ${task.related_bookings ? relatedBookingsHtml(task.related_bookings, copy) : ''}
    </div>`;
}

function commentsHtml(comments: CommentThread, copy: Copy) {
    const items = Array.isArray(comments.items) ? comments.items : [];
    const rows = items.map((comment) => commentRowHtml(comment, copy)).join('');
    const composerNote = comments.can_post
        ? notice(copy.comment_offline)
        : '';

    const summaryShort = comments.summary_short ?? comments.summary;

    return `<details id="comments" data-mobile-comments class="group overflow-hidden ${CARD} open:shadow-sm">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1 group-open:hidden">${escapeHtml(comments.summary)}</span>
            <span class="hidden min-w-0 flex-1 group-open:block">${escapeHtml(summaryShort)}</span>
        </summary>
        <div class="space-y-4 border-t border-zinc-200 px-3 py-3 dark:border-white/10">
            ${rows ? `<ul class="space-y-4">${rows}</ul>` : ''}
            ${composerNote}
        </div>
    </details>`;
}

function commentRowHtml(comment: CommentItem, copy: Copy) {
    const chips = [
        comment.is_manager ? chip('', copy.manager, comment.manager_tone) : '',
        comment.is_lead ? chip('', copy.lead_badge, comment.lead_tone) : '',
        comment.is_assignee ? chip('', copy.assignee, comment.assignee_tone) : '',
    ].join('');
    const when = comment.when
        ? `<time class="text-xs text-zinc-500 dark:text-zinc-400" datetime="${escapeHtml(comment.when_iso)}" title="${escapeHtml(comment.when_full)}">${escapeHtml(comment.when)}</time>`
        : '';
    const state = comment.state
        ? `<span class="text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(comment.state)}</span>`
        : '';
    const avatar = comment.avatar_url
        ? `<img data-mobile-avatar src="${escapeHtml(comment.avatar_url)}" alt="" class="size-8 shrink-0 rounded-full bg-zinc-100 dark:bg-zinc-800" width="32" height="32">`
        : '';

    return `<li id="comment-${escapeHtml(comment.id)}" class="flex items-start gap-3${comment.trashed ? ' opacity-60' : ''}">
        ${avatar}
        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-sm font-medium text-zinc-950 dark:text-white">${escapeHtml(comment.author)}</p>
                ${chips}${when}${state}
            </div>
            <div class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300 [&_p]:my-0">${comment.body_html ?? ''}</div>
        </div>
    </li>`;
}

function debriefHtml(debrief: DebriefPayload, copy: Copy) {
    const item = (label: string | undefined, value: string) => `<div><dt class="${LABEL}">${escapeHtml(label)}</dt><dd>${value}</dd></div>`;
    const equipment = Array.isArray(debrief.equipment) ? debrief.equipment : [];
    const role = debrief.completed_by_role
        ? ` <span class="text-zinc-500 dark:text-zinc-400">· ${escapeHtml(debrief.completed_by_role)}</span>`
        : '';

    return `<details data-mobile-debrief class="group overflow-hidden ${CARD} open:shadow-sm">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1">${escapeHtml(debrief.summary)}</span>
        </summary>
        <dl class="space-y-3 border-t border-zinc-200 px-3 py-3 text-sm text-zinc-700 dark:border-white/10 dark:text-zinc-300">
            ${item(copy.operating_hours, escapeHtml(debrief.hours))}
            ${item(copy.participant_numbers, escapeHtml(debrief.participant_count))}
            ${debrief.weather_label ? item(copy.weather, escapeHtml(debrief.weather_label)) : ''}
            ${debrief.notes ? `<div><dt class="${LABEL}">${escapeHtml(copy.notes)}</dt><dd class="whitespace-pre-line">${escapeHtml(debrief.notes)}</dd></div>` : ''}
            ${equipment.length > 0
                ? `<div class="space-y-1"><dt class="${LABEL}">${escapeHtml(copy.equipment_used)}</dt><dd class="flex flex-wrap gap-2">${equipment.map((name) => chip('', name)).join('')}</dd></div>`
                : ''}
            ${item(copy.completed, escapeHtml(debrief.completed_at_label))}
            ${debrief.completed_by_name ? `<div><dt class="${LABEL}">${escapeHtml(copy.completed_by)}</dt><dd class="mt-2 flex items-center gap-2">${avatar({ name: debrief.completed_by_name, avatar_url: debrief.completed_by_avatar_url }, 8)}<span class="min-w-0">${escapeHtml(debrief.completed_by_name)}${role}</span></dd></div>` : ''}
        </dl>
    </details>`;
}

const RESPONSE_TONES = {
    accepted: 'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100',
    tentative: 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100',
    declined: 'border-rose-200 bg-rose-50 text-rose-950 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100',
};

function keysTodayHtml(keys: KeysToday, copy: Copy, people: Map<string, PersonSnapshot | StoredPerson>, now: number) {
    const countClass = keys.missing
        ? 'text-xs font-medium text-amber-950 dark:text-amber-100'
        : 'text-xs font-normal text-zinc-500 dark:text-zinc-400';
    const body = keys.missing
        ? `<p class="border-t border-zinc-200 px-3 py-2.5 text-sm font-medium text-amber-950 dark:border-white/10 dark:text-amber-100">${escapeHtml(keys.summary)}</p>`
        : `<ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-white/10 dark:border-white/10">${(keys.people ?? []).map((person) => keyHolderRowHtml(person, people.get(String(person.id)), now)).join('')}</ul>`;

    return `<details class="group overflow-hidden ${CARD} open:shadow-sm" data-mobile-keys-today>
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2.5 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}
            <span class="min-w-0 flex-1 truncate">${escapeHtml(copy.key_holders)}</span>
            <span class="${countClass}">${String(keys.count ?? (keys.people ?? []).length)}</span>
        </summary>
        ${body}
    </details>`;
}

function keyHolderRowHtml(person: NonNullable<KeysToday['people']>[number], stored: PersonSnapshot | StoredPerson | undefined, now: number) {
    const meta = [person.status_label, person.keys_label].filter(Boolean).join(' · ');
    const body = `${avatar(person, 8)}
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-zinc-950 dark:text-white">${escapeHtml(person.name)}</p>
            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(meta)}</p>
        </div>`;
    const row = 'flex items-center gap-3 px-3 py-2.5';

    if (person.url && personOpenable(stored, now)) {
        return `<li><a href="${escapeHtml(person.url)}" data-mobile-nav="push" class="${row} transition-colors hover:bg-zinc-50 dark:hover:bg-white/5">${body}${ICONS.chevron}</a></li>`;
    }

    return `<li><div class="${row}">${body}</div></li>`;
}

function responseHtml(own: OwnResponse | null | undefined, copy: Copy) {
    const body = own?.sentence
        ? `<p class="rounded-xl border px-3 py-3 text-sm font-medium ${(own.status ? RESPONSE_TONES[own.status as keyof typeof RESPONSE_TONES] : undefined) ?? RESPONSE_TONES.accepted}" data-mobile-offline-own-response>${escapeHtml(own.sentence)}</p>`
        : notice(copy.respond_offline);

    return `<section class="space-y-3"><h2 class="${HEADING}">${escapeHtml(copy.your_response)}</h2>${body}</section>`;
}

function gateHtml(section: string, copy: Copy) {
    return `<p><strong class="text-zinc-950 dark:text-white">${escapeHtml(copy.notice_label)}</strong> ${escapeHtml(copy.notice)}</p>
        <form class="space-y-3" data-mobile-offline-ack="${escapeHtml(section)}">
            <label class="flex items-start gap-2">
                <input type="checkbox" name="confirm" value="1" required class="mt-0.5 size-4 rounded border-zinc-300 text-sky-600 focus:ring-sky-500 dark:border-zinc-600 dark:bg-zinc-900">
                <span>${escapeHtml(copy.confirm)}</span>
            </label>
            <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-sky-600 px-3 py-2 text-sm font-medium text-white hover:bg-sky-500">${escapeHtml(copy.continue)}</button>
        </form>`;
}

function phoneLink(number: string | null | undefined) {
    return `<a href="${escapeHtml(tel(number))}" class="${LINK}">${PHONE_ICON}${escapeHtml(number)}</a>`;
}

function contactPanel(id: string, label: string | undefined, body: string, open: boolean) {
    return `<details id="${id}" class="group border-b border-zinc-200 last:border-b-0 dark:border-white/10"${open ? ' open' : ''}>
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-3 text-sm font-medium text-zinc-950 marker:content-none dark:text-white [&::-webkit-details-marker]:hidden">
            ${DISCLOSURE}${escapeHtml(label)}
        </summary>
        <div class="space-y-3 px-3 pb-3 text-sm text-zinc-700 dark:text-zinc-300">${body}</div>
    </details>`;
}

function phoneBody(section: ContactSection, grant: GrantTimes, now: number, timezone: string | undefined, copy: Copy) {
    const state = contactState(section, grant, now);

    if (state.state === 'locked') {
        return `<p>${escapeHtml((copy.available_from ?? '').replace(':date', formatInstant(state.opensAt, timezone)))}</p>`;
    }

    if (state.state === 'gate') {
        return gateHtml(SECTIONS.phone, copy);
    }

    return state.state === 'reveal' ? phoneLink(section.value) : null;
}

function emergencyBody(section: ContactSection, grant: GrantTimes, contact: PersonContact, now: number, timezone: string | undefined, copy: Copy) {
    const state = contactState(section, grant, now);

    if (state.state === 'unavailable') {
        return null;
    }

    if (state.state === 'locked') {
        return `<p>${escapeHtml((copy.available_from ?? '').replace(':date', formatInstant(state.opensAt, timezone)))}</p>`;
    }

    if (!section.on_file) {
        return contact.is_manager
            ? `<p>${escapeHtml(copy.no_emergency)}</p>`
            : `<p>${escapeHtml(copy.no_emergency_ask)}</p>`;
    }

    if (state.state === 'gate') {
        return gateHtml(SECTIONS.emergency, copy);
    }

    return `<dl class="space-y-2">
        ${section.name ? `<div><dt class="${LABEL}">${escapeHtml(copy.name)}</dt><dd>${escapeHtml(section.name)}</dd></div>` : ''}
        <div><dt class="${LABEL}">${escapeHtml(copy.phone)}</dt><dd>${phoneLink(section.phone)}</dd></div>
    </dl>`;
}

function qualificationCard(qualification: QualificationCard, copy: Copy) {
    const expires = qualification.expires
        ? `<span class="block text-xs ${escapeHtml(qualification.expires_class ?? '')}">${escapeHtml(qualification.expires_label ?? copy.expires)} ${escapeHtml(qualification.expires)}</span>`
        : '';

    return `<details class="group overflow-hidden ${CARD}">
        <summary class="flex cursor-pointer list-none items-start gap-2 px-3 py-3 text-sm marker:content-none [&::-webkit-details-marker]:hidden">
            <span class="min-w-0 flex-1 space-y-0.5">
                <span class="block font-medium text-zinc-950 dark:text-white">${escapeHtml(qualification.type)} — ${escapeHtml(qualification.summary)}</span>
                ${expires}
            </span>
            ${ICONS.chevron}
        </summary>
        <dl class="space-y-2 border-t border-zinc-200 px-3 py-3 text-sm dark:border-white/10">
            ${(qualification.fields ?? []).map((item) => `<div><dt class="text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(item.label)}</dt><dd class="text-zinc-950 dark:text-white">${escapeHtml(item.value)}</dd></div>`).join('')}
        </dl>
    </details>`;
}

/**
 * Render a stored person. Each contact section is decided on its own: booking window
 * first, then this viewer's local acknowledgement for that subject and section.
 */
export function renderPersonHtml({ person, grants, timezone, now, copy, error = null, openSection = null }: { person: PersonSnapshot, grants: { phone: GrantTimes, emergency: GrantTimes }, timezone?: string, now: number, copy: Copy, error?: string | null, openSection?: string | null, }) {
    const contact = person.contact ?? {};
    const chips = [
        person.status_label ? chip(attendanceIcon(person.status), person.status_label, person.status_tone) : '',
        person.is_lead ? chip(ICONS.star, copy.lead, person.lead_tone) : '',
        person.guest ? chip('', copy.guest) : '',
        person.is_parent ? chip('', copy.parent) : '',
        person.under_18 ? chip('', copy.under_18) : '',
    ].join('');

    const phone = contact.phone ? phoneBody(contact.phone, grants.phone, now, timezone, copy) : null;
    const emergency = contact.emergency ? emergencyBody(contact.emergency, grants.emergency, contact, now, timezone, copy) : null;
    const panels = [
        phone === null ? '' : contactPanel('phone', copy.phone, phone, openSection === 'phone'),
        emergency === null ? '' : contactPanel('emergency', copy.emergency, emergency, openSection === 'emergency'),
    ].join('');

    const contactHtml = panels
        ? `<section class="space-y-3"><h2 class="${HEADING}">${escapeHtml(copy.contact)}</h2>
            ${error ? `<p class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-100" role="alert">${escapeHtml(error)}</p>` : ''}
            <div class="overflow-hidden ${CARD}">${panels}</div>
        </section>`
        : '';

    const quals = person.qualifications;
    const qualsHtml = quals
        ? `<section class="space-y-3"><h2 class="${HEADING}">${escapeHtml(copy.qualifications)}</h2>
            <div class="space-y-2">${(quals.relevant ?? []).length > 0
                ? (quals.relevant ?? []).map((item) => qualificationCard(item, copy)).join('')
                : `<p class="${MUTED}">${escapeHtml(copy.no_qualifications)}</p>`}</div>
            ${(quals.other ?? []).length > 0
                ? `<details class="group/other"><summary class="cursor-pointer list-none text-sm font-medium text-sky-700 marker:content-none dark:text-sky-400 [&::-webkit-details-marker]:hidden"><span class="group-open/other:hidden">${escapeHtml(copy.show_other)}</span><span class="hidden group-open/other:inline">${escapeHtml(copy.hide_other)}</span></summary>
                    <div class="mt-2 space-y-2">${(quals.other ?? []).map((item) => qualificationCard(item, copy)).join('')}</div></details>`
                : ''}
        </section>`
        : '';

    const keys = person.keys;
    const keysHtml = keys
        ? `<section class="space-y-3"><h2 class="${HEADING}">${escapeHtml(copy.keys)}</h2>
            <div class="space-y-2">${(keys.rings ?? []).length > 0
                ? (keys.rings ?? []).map((ring) => `<section class="space-y-1 ${CARD} px-3 py-3"><h3 class="${HEADING}">${escapeHtml(ring.name)}</h3><ul class="list-disc space-y-1 ps-5 text-sm text-zinc-700 dark:text-zinc-300">${(ring.keys ?? []).map((key) => `<li>${escapeHtml(key)}</li>`).join('')}</ul></section>`).join('')
                : `<p class="${MUTED}">${escapeHtml(copy.no_keys)}</p>`}</div>
        </section>`
        : '';

    return `<div class="space-y-6" data-mobile-offline-person="${escapeHtml(person.id)}">
        ${notice(copy.offline_note)}
        <section class="space-y-3 ${CARD} p-4">
            <div class="flex items-start gap-3">
                ${avatar(person, 12)}
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-base font-semibold text-zinc-950 dark:text-white">${escapeHtml(person.name)}</p>
                    <div class="flex flex-wrap items-center gap-2">${chips}</div>
                </div>
            </div>
        </section>
        ${contactHtml}
        ${qualsHtml}
        ${keysHtml}
    </div>`;
}

export function renderMessageHtml(message: string, action: { href: string, label: string } | null = null) {
    return `<div class="space-y-4">
        <p class="${MUTED}">${escapeHtml(message)}</p>
        ${action ? `<a href="${escapeHtml(action.href)}" class="${LINK} text-sm">${escapeHtml(action.label)}</a>` : ''}
    </div>`;
}
