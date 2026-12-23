import { dropItem, isOffline, openSheet, wireCopy } from './sheet.js';

/**
 * @typedef {{ title: string, url: string, calendar_url?: string | null, email_invite_url?: string | null }} Share
 */

/** @type {WeakSet<Document>} */
const initialized = new WeakSet();

/**
 * @param {Element} trigger
 * @returns {Share | null}
 */
function shareOf(trigger) {
    try {
        const share = JSON.parse(trigger.getAttribute('data-share') ?? 'null');

        return share && typeof share.url === 'string' ? share : null;
    } catch {
        return null;
    }
}

/**
 * @param {string} title
 */
export function calendarFileName(title) {
    const name = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

    return `${name || 'booking'}.ics`;
}

/**
 * @param {Window} win
 * @param {string} url
 * @param {string} title
 * @returns {Promise<File | null>}
 */
async function calendarFile(win, url, title) {
    const response = await win.fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/calendar' } });

    if (!response.ok) {
        return null;
    }

    return new win.File([await response.blob()], calendarFileName(title), { type: 'text/calendar' });
}

/**
 * Add to calendar is a real link to the `.ics`. Where the phone can share files, the `.ics` is fetched when the
 * sheet opens so the tap can hand it straight to the share sheet (iOS refuses a share started after an await).
 * A share that fails other than by being cancelled falls back to the link.
 *
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @param {Share} share
 */
function wireCalendar(doc, dialog, share) {
    const item = dialog.querySelector('a[data-share-calendar]');
    const win = doc.defaultView;

    if (!(item instanceof HTMLAnchorElement) || !share.calendar_url) {
        dropItem(item);

        return;
    }

    item.href = share.calendar_url;

    /** @type {File | null} */
    let file = null;

    if (win && typeof win.navigator.canShare === 'function' && !isOffline(doc)) {
        calendarFile(win, share.calendar_url, share.title).then((fetched) => {
            if (fetched && win.navigator.canShare({ files: [fetched] })) {
                file = fetched;
            }
        }, () => {});
    }

    item.addEventListener('click', (event) => {
        if (file && win) {
            const url = item.href;

            event.preventDefault();
            win.navigator.share({ files: [file], title: share.title }).catch((error) => {
                if (error?.name !== 'AbortError') {
                    win.location.assign(url);
                }
            });
        }

        dialog.close();
    });
}

/**
 * @param {Document} doc
 * @param {Share} share
 */
export function openShareSheet(doc, share) {
    const nav = doc.defaultView?.navigator;

    return openSheet(doc, 'share', (dialog) => {
        wireCopy(dialog, share.url);

        const send = dialog.querySelector('[data-share-send]');

        if (typeof nav?.share !== 'function') {
            dropItem(send);
        } else {
            send?.addEventListener('click', () => {
                nav.share({ title: share.title, url: share.url }).catch(() => {});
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

/**
 * The offline shell fills the header Share button itself; online pages render it.
 *
 * @param {Document} doc
 * @param {Share | null} share
 */
export function setShare(doc, share) {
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

/**
 * @param {Document} [doc]
 */
export function initShare(doc = document) {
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
