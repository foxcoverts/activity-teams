/**
 * Comment threads: keep edit and remove on the open comment, scroll a focused
 * row into view, and show the offline note on the composer. Re-run after each
 * in-place navigation.
 */

import { openSheet } from './sheet.js';

/** @type {WeakSet<Document>} */
const initialized = new WeakSet();

/**
 * @param {Document} [doc]
 * @param {boolean | null} [offline]
 */
export function syncComments(doc = document, offline = null) {
    const hashId = doc.defaultView?.location.hash.slice(1) ?? '';
    const comments = doc.getElementById('comments');

    if (hashId === 'comments' && comments instanceof HTMLDetailsElement) {
        comments.open = true;
    }

    const hashed = hashId === '' || hashId === 'comments' ? null : doc.getElementById(hashId);
    const focus = hashed instanceof HTMLElement
        ? hashed
        : doc.querySelector('[data-mobile-comment-focus]');
    const fallback = hashId === 'comments' || hashId.startsWith('comment-') ? comments : null;
    const target = focus instanceof HTMLElement ? focus : fallback;

    if (target instanceof HTMLElement) {
        target.scrollIntoView({ block: 'center' });
    }

    const isOffline = offline ?? (doc.body.hasAttribute('data-mobile-offline-shell')
        || doc.defaultView?.navigator.onLine === false);
    const note = doc.querySelector('[data-mobile-comment-offline]');

    if (note instanceof HTMLElement) {
        note.hidden = !isOffline;
    }

    doc.querySelectorAll('[data-mobile-comment-write]').forEach((control) => {
        if (!(control instanceof HTMLButtonElement)) {
            return;
        }

        if (isOffline && !control.disabled) {
            control.disabled = true;
            control.dataset.mobileOfflineDisabled = '';
        } else if (!isOffline && control.hasAttribute('data-mobile-offline-disabled')) {
            control.disabled = false;
            delete control.dataset.mobileOfflineDisabled;
        }
    });
}

/**
 * @param {HTMLElement} row
 * @param {boolean} editing
 */
function setEditing(row, editing) {
    const body = row.querySelector('[data-mobile-comment-body]');
    const form = row.querySelector('[data-mobile-comment-edit-form]');
    const actions = row.querySelector('[data-mobile-comment-actions]');
    const textarea = form?.querySelector('textarea');

    if (body instanceof HTMLElement) {
        body.hidden = editing;
    }

    if (form instanceof HTMLElement) {
        form.hidden = !editing;
    }

    if (actions instanceof HTMLElement) {
        actions.hidden = editing;
    }

    if (editing && textarea instanceof HTMLTextAreaElement) {
        textarea.focus();
        textarea.setSelectionRange(textarea.value.length, textarea.value.length);
    }
}

/**
 * @param {Document} doc
 * @param {HTMLElement} row
 * @param {HTMLButtonElement} button
 */
function openRemoveSheet(doc, row, button) {
    const url = button.dataset.removeUrl ?? '';
    const trashed = row.dataset.commentTrashed === '1';

    openSheet(doc, 'comment-remove', (dialog) => {
        const heading = dialog.querySelector('h2');
        const preview = dialog.querySelector('[data-comment-remove-preview]');
        const form = dialog.querySelector('#mobile-comment-remove-form');

        if (heading instanceof HTMLElement) {
            heading.textContent = trashed
                ? (dialog.dataset.headingComplete ?? heading.textContent)
                : (dialog.dataset.heading ?? heading.textContent);
        }

        if (preview instanceof HTMLElement) {
            preview.replaceChildren(commentPreview(row));
        }

        if (form instanceof HTMLFormElement) {
            form.action = url;
        }
    });
}

/**
 * Clone the comment row without edit/remove actions.
 *
 * @param {HTMLElement} row
 * @returns {HTMLElement}
 */
function commentPreview(row) {
    const preview = row.cloneNode(true);

    if (!(preview instanceof HTMLElement)) {
        return row;
    }

    preview.removeAttribute('id');
    preview.removeAttribute('data-mobile-comment');
    preview.removeAttribute('data-mobile-comment-highlight');
    preview.removeAttribute('data-mobile-comment-focus');
    preview.classList.remove('rounded-lg', 'bg-sky-50', 'p-2', '-mx-2', 'dark:bg-sky-950/40');
    preview.querySelectorAll('[id]').forEach((element) => {
        element.removeAttribute('id');
    });
    preview.querySelectorAll('[data-mobile-comment-actions], [data-mobile-comment-edit-form], noscript').forEach((element) => {
        element.remove();
    });

    const body = preview.querySelector('[data-mobile-comment-body]');

    if (body instanceof HTMLElement) {
        body.hidden = false;
    }

    return preview;
}

/**
 * @param {Document} [doc]
 */
export function initComments(doc = document) {
    syncComments(doc);

    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);

    doc.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const edit = target?.closest('[data-mobile-comment-edit]');
        const cancel = target?.closest('[data-mobile-comment-cancel]');
        const remove = target?.closest('[data-mobile-comment-remove]');
        const row = target?.closest('[data-mobile-comment]');

        if (!(row instanceof HTMLElement)) {
            return;
        }

        if (edit instanceof HTMLButtonElement && !edit.disabled) {
            event.preventDefault();
            doc.querySelectorAll('[data-mobile-comment]').forEach((other) => {
                if (other instanceof HTMLElement && other !== row) {
                    setEditing(other, false);
                }
            });
            setEditing(row, true);
        }

        if (cancel instanceof HTMLButtonElement) {
            event.preventDefault();
            const form = row.querySelector('[data-mobile-comment-edit-form]');
            const textarea = form?.querySelector('textarea');

            if (textarea instanceof HTMLTextAreaElement) {
                textarea.value = row.dataset.commentBody ?? textarea.value;
            }

            setEditing(row, false);
        }

        if (remove instanceof HTMLButtonElement && !remove.disabled) {
            event.preventDefault();
            openRemoveSheet(doc, row, remove);
        }
    });
}
