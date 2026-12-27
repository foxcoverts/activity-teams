/**
 * Bottom sheets: a `<dialog>` cloned from `<template data-mobile-sheet="name">` in the layout
 * (`x-mobile.sheet`), so it works after screen swaps and in the offline shell.
 */

const initialized = new WeakSet<Document>();

export function isSheetOpen(doc: Document) {
    return doc.querySelector('body > dialog[data-mobile-sheet][open]') !== null;
}

/** Close sheets left on the body after an in-place screen swap. */
export function closeOpenSheets(doc: Document) {
    doc.querySelectorAll('body > dialog[data-mobile-sheet][open]').forEach((dialog) => {
        if (dialog instanceof HTMLDialogElement) {
            dialog.close();
        }
    });
}

export function isOffline(doc: Document) {
    return doc.body.hasAttribute('data-mobile-offline-shell') || doc.defaultView?.navigator.onLine === false;
}

/** Remove an item (its list row) that does not apply here. */
export function dropItem(item: Element | null) {
    item?.closest('li')?.remove();
}

function relabel(item: Element, text: string) {
    const label = item.querySelector('[data-mobile-sheet-label]');

    if (label) {
        label.textContent = text;
    }
}

/** The Copy item (`[data-sheet-copy]`): copies `text`, says so, then closes. Dropped without a clipboard. */
export function wireCopy(dialog: HTMLDialogElement, text: string) {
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
            setTimeout(() => { dialog.close(); }, 700);
        }, () => { dialog.close(); });
    });
}

/** Items marked `data-needs-connection` are disabled offline, with the sheet's offline note shown. */
function markOffline(dialog: HTMLDialogElement) {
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

/** A click on the backdrop targets the dialog itself, but so does one on its padding. */
function outside(dialog: HTMLDialogElement, event: MouseEvent) {
    const box = dialog.getBoundingClientRect();

    return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
}

export function openSheet(doc: Document, name: string, prepare: (dialog: HTMLDialogElement) => void): HTMLDialogElement | null {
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
 */
export function initSheets(doc: Document = document) {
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

        openSheet(doc, opener.getAttribute('data-mobile-sheet-open') ?? '', () => undefined);
    });
}
