import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { filterPickerOptions, initSelect, optionMatches, syncSelects } from './select.js';

describe('optionMatches', () => {
    it('matches labels case-insensitively and treats a blank query as a match', () => {
        expect(optionMatches('Kayaking', '')).toBe(true);
        expect(optionMatches('Kayaking', 'yak')).toBe(true);
        expect(optionMatches('Kayaking', 'climb')).toBe(false);
    });
});

describe('filterPickerOptions', () => {
    it('hides rows whose labels do not match the query', () => {
        document.body.innerHTML = `
            <dialog>
                <ul>
                    <li><a data-mobile-picker-option data-mobile-picker-label="Climbing">Climbing</a></li>
                    <li><a data-mobile-picker-option data-mobile-picker-label="Kayaking">Kayaking</a></li>
                </ul>
            </dialog>`;

        filterPickerOptions(document, 'kay');

        const rows = [...(document.querySelectorAll('li') as any)];
        expect(rows[0].hidden).toBe(true);
        expect(rows[1].hidden).toBe(false);
    });
});

describe('select enhancement', () => {
    beforeAll(() => {
        HTMLDialogElement.prototype.showModal ??= function showModal() {
            this.open = true;
        };
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
            this.dispatchEvent(new Event('close'));
        };
        initSelect(document);
    });

    beforeEach(() => {
        document.body.innerHTML = `
            <template data-mobile-sheet="select">
                <dialog data-mobile-sheet="select">
                    <h2></h2>
                    <label data-mobile-select-search-wrap hidden>
                        <input type="search" data-mobile-picker-search>
                    </label>
                    <ul data-mobile-select-list></ul>
                    <button type="button" data-mobile-sheet-cancel>Cancel</button>
                </dialog>
            </template>
            <div data-mobile-select data-searchable>
                <label>Pass to</label>
                <div class="relative">
                    <select name="holder_id" required>
                        <option value="" disabled selected>Choose who has it next</option>
                        <option value="2">Alex Receiver</option>
                    </select>
                    <span class="pointer-events-none"></span>
                </div>
                <script type="application/json" data-mobile-select-options>[{"value":"2","label":"Alex Receiver","description":null,"avatar_url":"https://example.test/a.png","icon":null,"disabled":false}]</script>
            </div>`;
        syncSelects(document);
    });

    it('hides the native select and writes the chosen value back', () => {
        const select = (document.querySelector('select') as any);
        const trigger = (document.querySelector('[data-mobile-select-trigger]') as any);

        expect(select!.classList.contains('sr-only')).toBe(true);
        expect(trigger).not.toBeNull();

        trigger!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

        const dialog = (document.querySelector('dialog[open]') as any);
        expect(dialog).not.toBeNull();
        expect((dialog!!.querySelector('[data-mobile-select-search-wrap]') as any).hidden).toBe(false);

        (dialog!!.querySelector('[data-mobile-picker-option]') as any).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        expect(select!.value).toBe('2');
        expect(trigger!.textContent).toContain('Alex Receiver');
    });

    it('leaves the native select in place when the option JSON is invalid', () => {
        document.body.innerHTML = `
            <div data-mobile-select>
                <div class="relative">
                    <select name="holder_id"><option value="2">Alex</option></select>
                </div>
                <script type="application/json" data-mobile-select-options>{not json</script>
            </div>`;

        syncSelects(document);

        expect((document.querySelector('select') as any).classList.contains('sr-only')).toBe(false);
        expect((document.querySelector('[data-mobile-select-trigger]') as any)).toBeNull();
    });

    it('enhances selects that appear after a navigation swap', () => {
        document.body.innerHTML = `
            <div data-mobile-select>
                <label>Pass to</label>
                <div class="relative">
                    <select name="holder_id"><option value="2">Alex Receiver</option></select>
                </div>
                <script type="application/json" data-mobile-select-options>[{"value":"2","label":"Alex Receiver","description":null,"avatar_url":null,"icon":null,"disabled":false}]</script>
            </div>`;

        syncSelects(document);

        expect((document.querySelector('[data-mobile-select-trigger]') as any)).not.toBeNull();
    });
});
