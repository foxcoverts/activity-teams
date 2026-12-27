import { dropItem, isOffline, openSheet, wireCopy } from './sheet.js';

export interface Share { title: string, url: string, calendar_url?: string | null, email_invite_url?: string | null }

const initialized = new WeakSet<Document>();

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function shareOf(trigger: Element): Share | null {
    try {
        const parsed: unknown = JSON.parse(trigger.getAttribute('data-share') ?? 'null');

        if (!isRecord(parsed) || typeof parsed.url !== 'string') {
            return null;
        }

        return {
            title: typeof parsed.title === 'string' ? parsed.title : '',
            url: parsed.url,
            calendar_url: typeof parsed.calendar_url === 'string' || parsed.calendar_url === null ? parsed.calendar_url : undefined,
            email_invite_url: typeof parsed.email_invite_url === 'string' || parsed.email_invite_url === null ? parsed.email_invite_url : undefined,
        };
    } catch {
        return null;
    }
}

export function calendarFileName(title: string) {
    const name = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

    return `${name || 'booking'}.ics`;
}

async function calendarFile(win: Window, url: string, title: string): Promise<File | null> {
    const response = await win.fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/calendar' } });

    if (!response.ok) {
        return null;
    }

    return new File([await response.blob()], calendarFileName(title), { type: 'text/calendar' });
}

/**
 * Add to calendar is a real link to the `.ics`. Where the phone can share files, the `.ics` is fetched when the
 * sheet opens so the tap can hand it straight to the share sheet (iOS refuses a share started after an await).
 * A share that fails other than by being cancelled falls back to the link.
 */
function wireCalendar(doc: Document, dialog: HTMLDialogElement, share: Share) {
    const item = dialog.querySelector('a[data-share-calendar]');
    const win = doc.defaultView;

    if (!(item instanceof HTMLAnchorElement) || !share.calendar_url) {
        dropItem(item);

        return;
    }

    item.href = share.calendar_url;

    let file: File | null = null;

    if (win && typeof win.navigator.canShare === 'function' && !isOffline(doc)) {
        calendarFile(win, share.calendar_url, share.title).then((fetched) => {
            if (fetched && win.navigator.canShare({ files: [fetched] })) {
                file = fetched;
            }
        }, () => undefined);
    }

    item.addEventListener('click', (event) => {
        if (file && win) {
            const url = item.href;

            event.preventDefault();
            win.navigator.share({ files: [file], title: share.title }).catch((error: unknown) => {
                if (!(error instanceof Error) || error.name !== 'AbortError') {
                    win.location.assign(url);
                }
            });
        }

        dialog.close();
    });
}

export function openShareSheet(doc: Document, share: Share) {
    const nav = doc.defaultView?.navigator;

    return openSheet(doc, 'share', (dialog) => {
        wireCopy(dialog, share.url);

        const send = dialog.querySelector('[data-share-send]');

        if (typeof nav?.share !== 'function') {
            dropItem(send);
        } else {
            send?.addEventListener('click', () => {
                void nav.share({ title: share.title, url: share.url }).catch(() => undefined);
                dialog.close();
            });
        }

        wireCalendar(doc, dialog, share);

        const form = dialog.querySelector('form#mobile-share-email-invite');

        if (!share.email_invite_url || !(form instanceof HTMLFormElement)) {
            dropItem(dialog.querySelector('[data-share-email-invite]'));
        } else {
            form.action = share.email_invite_url;
        }
    });
}

/** The offline shell fills the header Share button itself; online pages render it. */
export function setShare(doc: Document, share: Share | null) {
    const button = doc.querySelector('[data-mobile-share]');

    if (!(button instanceof HTMLElement)) {
        return;
    }

    button.hidden = !share;

    if (share) {
        button.setAttribute('data-share', JSON.stringify(share));
    } else {
        button.removeAttribute('data-share');
    }
}

export function initShare(doc: Document = document) {
    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);

    doc.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-mobile-share]') : null;
        const share = trigger ? shareOf(trigger) : null;

        if (share) {
            openShareSheet(doc, share);
        }
    });
}
