import { parseInboxPayload } from './cache/payloads.js';
import type { InboxNotification } from './cache/payloads.js';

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

function escapeHtml(value: unknown) {
    return htmlText(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

const CHEVRON =
    '<svg class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>';

const EXIT =
    '<svg class="mt-0.5 size-5 shrink-0 text-zinc-400 dark:text-zinc-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 9V5.25A2.25 2.25 0 0 1 10.5 3h6a2.25 2.25 0 0 1 2.25 2.25v13.5A2.25 2.25 0 0 1 16.5 21h-6a2.25 2.25 0 0 1-2.25-2.25V15m-3 0-3-3m0 0 3-3m-3 3H15"/></svg>';

function rowClasses(unread: boolean) {
    return unread
        ? 'flex gap-3 rounded-xl border px-3 py-3 transition-colors border-zinc-950/5 bg-white hover:bg-zinc-50 dark:border-white/10 dark:bg-zinc-900 dark:hover:bg-zinc-800'
        : 'flex gap-3 rounded-xl border px-3 py-3 transition-colors border-zinc-950/5 bg-zinc-100 hover:bg-zinc-200/70 dark:border-white/10 dark:bg-zinc-900/70 dark:hover:bg-zinc-900';
}

function titleClasses(unread: boolean) {
    return unread
        ? 'text-sm font-semibold text-zinc-950 dark:text-white'
        : 'text-sm font-medium text-zinc-950 dark:text-white';
}

function renderRow(notification: InboxNotification, unreadLabel: string) {
    const unread = Boolean(notification.unread);
    const opensOnMobile = Boolean(notification.opens_on_mobile);
    const navAttr = opensOnMobile ? ' data-mobile-nav="push"' : '';
    const unreadDot = unread
        ? `<div class="relative mt-0.5 size-2.5 shrink-0"><span class="absolute inset-0 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span><span class="sr-only">${escapeHtml(unreadLabel)}</span></div>`
        : '<div class="relative mt-0.5 size-2.5 shrink-0"></div>';

    const context = notification.context
        ? `<p class="text-xs text-zinc-500 dark:text-zinc-400">${escapeHtml(notification.context)}</p>`
        : '';
    const body = notification.body
        ? `<p class="line-clamp-2 text-sm text-zinc-600 dark:text-zinc-300">${escapeHtml(notification.body)}</p>`
        : '';
    const when = notification.when_label
        ? `<p class="text-xs text-zinc-400 dark:text-zinc-500">${escapeHtml(notification.when_label)}</p>`
        : '';

    return `<li>
        <a href="${escapeHtml(notification.open_url)}" data-mobile-prefetch="never"${navAttr} class="${rowClasses(unread)}">
            ${unreadDot}
            <div class="min-w-0 flex-1 space-y-1">
                <p class="${titleClasses(unread)}">${escapeHtml(notification.title)}</p>
                ${context}
                ${body}
                ${when}
            </div>
            ${opensOnMobile ? CHEVRON : EXIT}
        </a>
    </li>`;
}

export function renderInboxList(root: HTMLElement, payload: { notifications: InboxNotification[] }, copy: { emptyHtml: string, unreadLabel: string }) {
    const notifications = Array.isArray(payload.notifications) ? payload.notifications : [];

    if (notifications.length === 0) {
        root.innerHTML = copy.emptyHtml;

        return;
    }

    const rows = notifications.map((notification) => renderRow(notification, copy.unreadLabel)).join('');
    root.innerHTML = `<ul class="space-y-2">${rows}</ul>`;
}

export async function refreshInboxList(root: HTMLElement) {
    const url = root.dataset.mobileInboxUrl;

    if (!url) {
        throw new Error('Missing data-mobile-inbox-url');
    }

    const emptyTemplate = root.querySelector('template[data-mobile-inbox-empty]');
    const emptyHtml = emptyTemplate instanceof HTMLTemplateElement ? emptyTemplate.innerHTML : '';

    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error(`Inbox refresh failed (${String(response.status)})`);
    }

    const payload: unknown = await response.json();
    const parsed = parseInboxPayload(payload);

    if (parsed === null) {
        throw new Error('Inbox refresh returned an unreadable payload');
    }

    const emptyNode = emptyTemplate instanceof HTMLTemplateElement ? emptyTemplate.cloneNode(true) : null;

    renderInboxList(root, parsed, {
        emptyHtml,
        unreadLabel: root.dataset.mobileInboxUnreadLabel ?? '',
    });

    if (emptyNode instanceof HTMLTemplateElement) {
        root.prepend(emptyNode);
    }

    root.dispatchEvent(new CustomEvent('mobile:inbox-unread', {
        bubbles: true,
        detail: {
            count: parsed.unread_count,
            label: parsed.unread_label,
        },
    }));
}
