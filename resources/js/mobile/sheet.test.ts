import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { initSheets } from './sheet.js';
import { html, tap } from './test-dom.js';

describe('page sheets', () => {
    beforeAll(() => {
        HTMLDialogElement.prototype.showModal ??= function showModal() {
            this.open = true;
        };
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
            this.dispatchEvent(new Event('close'));
        };
        initSheets(document);
    });

    beforeEach(() => {
        document.body.removeAttribute('data-mobile-offline-shell');
        document.body.innerHTML = `
            <button type="button" id="change" data-mobile-sheet-open="response">You said you can help.</button>
            <form id="inline" method="post"><button type="submit" id="step-down" data-mobile-sheet-open="step-down-no">Cannot make it</button></form>
            <template data-mobile-sheet="response">
                <dialog data-mobile-sheet="response">
                    <ul>
                        <li><button type="submit" form="mobile-response-form" value="maybe" data-needs-connection>Maybe</button></li>
                        <li><button type="submit" form="mobile-response-form" value="no" data-needs-connection data-mobile-sheet-open="step-down-no">Cannot make it</button></li>
                    </ul>
                    <form id="mobile-response-form" method="post" hidden></form>
                    <p data-sheet-offline-note hidden>Changing your response needs a connection.</p>
                </dialog>
            </template>
            <template data-mobile-sheet="step-down-no">
                <dialog data-mobile-sheet="step-down-no"><p>Step down as lead instructor?</p></dialog>
            </template>`;
    });

    const openSheet = () => document.querySelector('dialog[open]')?.getAttribute('data-mobile-sheet');

    it('opens the named sheet', () => {
        tap(html(document.getElementById('change')));

        expect(openSheet()).toBe('response');
    });

    it('asks before a submit that needs confirming, instead of submitting', () => {
        const event = tap(html(document.getElementById('step-down')));

        expect(event.defaultPrevented).toBe(true);
        expect(openSheet()).toBe('step-down-no');
    });

    it('replaces the open sheet when an item opens another', () => {
        tap(html(document.getElementById('change')));
        tap(html(document.querySelector('dialog[open] [data-mobile-sheet-open="step-down-no"]')));

        expect(openSheet()).toBe('step-down-no');
        expect(document.querySelectorAll('dialog[open]')).toHaveLength(1);
    });

    it('disables items that need a connection when offline, and does not open from them', () => {
        document.body.setAttribute('data-mobile-offline-shell', '');

        tap(html(document.getElementById('change')));
        const stepDown = html(document.querySelector('dialog[open] [data-mobile-sheet-open="step-down-no"]'));
        tap(stepDown);

        expect(stepDown.getAttribute('aria-disabled')).toBe('true');
        expect(openSheet()).toBe('response');
        expect(html(document.querySelector('dialog[open] [data-sheet-offline-note]')).hidden).toBe(false);
    });
});
