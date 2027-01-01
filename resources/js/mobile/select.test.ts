import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { filterPickerOptions, initSelect, optionMatches, syncSelects } from './select.js';
import { dialog, ensureDialogPolyfill, html, select, tap } from './test-dom.js';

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

        const rows = [...document.querySelectorAll('li')].map((row) => html(row));
        expect(rows[0]?.hidden).toBe(true);
        expect(rows[1]?.hidden).toBe(false);
    });
});

describe('select enhancement', () => {
    beforeAll(() => {
        ensureDialogPolyfill();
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
        const native = select(document.querySelector('select'));
        const trigger = html(document.querySelector('[data-mobile-select-trigger]'));

        expect(native.classList.contains('sr-only')).toBe(true);

        tap(trigger);

        const sheet = dialog(document.querySelector('dialog[open]'));
        expect(html(sheet.querySelector('[data-mobile-select-search-wrap]')).hidden).toBe(false);

        tap(html(sheet.querySelector('[data-mobile-picker-option]')));

        expect(native.value).toBe('2');
        expect(trigger.textContent).toContain('Alex Receiver');
    });

    it('renders option icons in the selected value and picker sheet', () => {
        const root = html(document.querySelector('[data-mobile-select]'));
        const payload = root.querySelector('[data-mobile-select-options]');
        const template = document.createElement('template');
        template.dataset.mobileSelectIcon = '2';
        template.innerHTML = '<svg data-test-option-icon></svg>';
        root.append(template);

        if (payload) {
            payload.textContent = JSON.stringify([{
                value: '2',
                label: 'Attended',
                description: null,
                avatar_url: null,
                icon: 'heroicon-o-check',
                tone: { bg: '#e4f4e7', fg: '#14532d', fg_dark: '#bbf7d0', accent: '#15803d' },
                disabled: false,
            }]);
        }

        select(root.querySelector('select')).value = '2';
        syncSelects(document);

        const trigger = html(document.querySelector('[data-mobile-select-trigger]'));
        expect(trigger.querySelector('[data-test-option-icon]')).not.toBeNull();
        const swatch = html(trigger.querySelector('.mobile-chip--tone'));
        expect(swatch.classList.contains('inline-flex')).toBe(true);
        expect(swatch.classList.contains('items-center')).toBe(true);
        expect(swatch.classList.contains('justify-center')).toBe(true);

        tap(trigger);

        const sheet = dialog(document.querySelector('dialog[open]'));
        expect(sheet.querySelector('[data-test-option-icon]')).not.toBeNull();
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

        expect(select(document.querySelector('select')).classList.contains('sr-only')).toBe(false);
        expect(document.querySelector('[data-mobile-select-trigger]')).toBeNull();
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

        expect(document.querySelector('[data-mobile-select-trigger]')).not.toBeNull();
    });
});
