/**
 * Bottom sheets: a `<dialog>` cloned from `<template data-mobile-sheet="name">` in the layout
 * (`x-mobile.sheet`), so it works after screen swaps and in the offline shell.
 */

/** @type {WeakSet<Document>} */
const initialized = new WeakSet();

/**
 * @param {Document} doc
 */
export function isSheetOpen(doc) {
    return doc.querySelector('body > dialog[data-mobile-sheet][open]') !== null;
}

/**
 * Close sheets left on the body after an in-place screen swap.
 *
 * @param {Document} doc
 */
export function closeOpenSheets(doc) {
    doc.querySelectorAll('body > dialog[data-mobile-sheet][open]').forEach((dialog) => {
        if (dialog instanceof HTMLDialogElement) {
            dialog.close();
        }
    });
}

/**
 * @param {Document} doc
 */
export function isOffline(doc) {
    return doc.body.hasAttribute('data-mobile-offline-shell') || doc.defaultView?.navigator.onLine === false;
}

/**
 * Remove an item (its list row) that does not apply here.
 *
 * @param {Element | null} item
 */
export function dropItem(item) {
    item?.closest('li')?.remove();
}

/**
 * @param {Element} item
 * @param {string} text
 */
function relabel(item, text) {
    const label = item.querySelector('[data-mobile-sheet-label]');

    if (label) {
        label.textContent = text;
    }
}

/**
 * The Copy item (`[data-sheet-copy]`): copies `text`, says so, then closes. Dropped without a clipboard.
 *
 * @param {HTMLDialogElement} dialog
 * @param {string} text
 */
export function wireCopy(dialog, text) {
    const item = dialog.querySelector('[data-sheet-copy]');
    const clipboard = dialog.ownerDocument.defaultView?.navigator.clipboard;

    if (!(item instanceof HTMLElement)) {
        return;
    }

    if (!text || !clipboard) {
        dropItem(item);

        return;
    }

    item.addEventListener('click', () => {
        clipboard.writeText(text).then(() => {
            relabel(item, item.dataset.labelCopied ?? '');
            setTimeout(() => dialog.close(), 700);
        }, () => dialog.close());
    });
}

/**
 * Items marked `data-needs-connection` are disabled offline, with the sheet's offline note shown.
 *
 * @param {HTMLDialogElement} dialog
 */
function markOffline(dialog) {
    const items = dialog.querySelectorAll('[data-needs-connection]');

    if (items.length === 0 || !isOffline(dialog.ownerDocument)) {
        return;
    }

    items.forEach((item) => {
        item.setAttribute('aria-disabled', 'true');
        item.setAttribute('tabindex', '-1');
    });
    dialog.querySelectorAll('[data-sheet-offline-note]').forEach((note) => {
        if (note instanceof HTMLElement) {
            note.hidden = false;
        }
    });
}

/**
 * A click on the backdrop targets the dialog itself, but so does one on its padding.
 *
 * @param {HTMLDialogElement} dialog
 * @param {MouseEvent} event
 */
function outside(dialog, event) {
    const box = dialog.getBoundingClientRect();

    return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
}

/**
 * @param {Document} doc
 * @param {string} name
 * @param {(dialog: HTMLDialogElement) => void} prepare Fill in links and drop items that do not apply.
 * @returns {HTMLDialogElement | null}
 */
export function openSheet(doc, name, prepare) {
    if (isSheetOpen(doc)) {
        return null;
    }

    const template = doc.querySelector(`template[data-mobile-sheet="${name}"]`);

    if (!(template instanceof HTMLTemplateElement)) {
        return null;
    }

    // importNode, not cloneNode: a clone stays owned by the template's inert document (no body, no window).
    const dialog = doc.importNode(template.content, true).querySelector('dialog');

    if (!(dialog instanceof HTMLDialogElement)) {
        return null;
    }

    prepare(dialog);
    markOffline(dialog);

    dialog.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;

        if (target?.closest('[aria-disabled="true"]')) {
            event.preventDefault();

            return;
        }

        if (target?.closest('[data-mobile-sheet-cancel]') || (target === dialog && outside(dialog, event))) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        const sliding = typeof dialog.getAnimations === 'function' ? dialog.getAnimations({ subtree: true }) : [];

        void Promise.allSettled(sliding.map((animation) => animation.finished)).then(() => {
            if (!dialog.open) {
                dialog.remove();
            }
        });
    });

    doc.body.append(dialog);
    dialog.showModal();

    return dialog;
}

/**
 * `data-mobile-sheet-open="name"` opens that sheet as it is, with no per-open setup: for page sheets rendered
 * complete by Blade. On a submit button it stands in for the submit (the server still asks without script).
 * From inside a sheet, it replaces that sheet.
 *
 * @param {Document} [doc]
 */
export function initSheets(doc = document) {
    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);

    doc.addEventListener('click', (event) => {
        const opener = event.target instanceof Element ? event.target.closest('[data-mobile-sheet-open]') : null;

        if (!opener || opener.matches('[aria-disabled="true"]')) {
            return;
        }

        event.preventDefault();

        const current = opener.closest('dialog[data-mobile-sheet]');

        if (current instanceof HTMLDialogElement) {
            current.close();
        }

        openSheet(doc, opener.getAttribute('data-mobile-sheet-open') ?? '', () => {});
    });
}
