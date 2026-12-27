/**
 * Reveal past related bookings on a task without a second request. Re-run after
 * each in-place navigation and in the offline shell.
 */

const initialized: WeakSet<Document> = new WeakSet();

function togglePast(root: ParentNode, button: HTMLButtonElement) {
    const section = button.closest('[data-mobile-related-bookings]');

    if (!(section instanceof HTMLElement)) {
        return;
    }

    const showing = section.dataset.showingPast === '1';
    const next = !showing;
    section.dataset.showingPast = next ? '1' : '0';

    section.querySelectorAll('[data-mobile-past-booking]').forEach((row) => {
        if (row instanceof HTMLElement) {
            row.hidden = !next;
        }
    });

    const empty = section.querySelector('[data-mobile-no-upcoming]');

    if (empty instanceof HTMLElement) {
        empty.hidden = next;
    }

    const show = button.querySelector('[data-mobile-show-past-label]');
    const hide = button.querySelector('[data-mobile-hide-past-label]');

    if (show instanceof HTMLElement) {
        show.hidden = next;
    }

    if (hide instanceof HTMLElement) {
        hide.hidden = !next;
    }
}

export function initRelatedBookings(doc: Document = document) {
    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);

    doc.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const button = target?.closest('[data-mobile-show-past]');

        if (button instanceof HTMLButtonElement) {
            event.preventDefault();
            togglePast(doc, button);
        }
    });
}
