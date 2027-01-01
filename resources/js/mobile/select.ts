/**
 * Rich /m selects: enhance `<x-mobile.select>` into a picker sheet, and filter
 * pre-rendered picker lists (task team search) as the user types.
 */

import { openSheet } from './sheet.js';

const SEARCH_AFTER = 3;

const initialized = new WeakSet<Document>();

export function optionMatches(label: string, query: string) {
    const needle = query.trim().toLowerCase();

    if (needle === '') {
        return true;
    }

    return label.toLowerCase().includes(needle);
}

export function filterPickerOptions(root: ParentNode, query: string) {
    root.querySelectorAll('[data-mobile-picker-option]').forEach((option) => {
        const row = option.closest('li') ?? option;
        const label = option.getAttribute('data-mobile-picker-label') ?? option.textContent;

        if (row instanceof HTMLElement) {
            row.hidden = !optionMatches(label, query);
        }
    });
}

export function syncSelects(doc: Document = document) {
    doc.querySelectorAll('[data-mobile-select]').forEach((root) => {
        if (root instanceof HTMLElement) {
            enhanceSelect(root);
        }
    });
}

export function initSelect(doc: Document = document) {
    syncSelects(doc);

    if (initialized.has(doc)) {
        return;
    }

    initialized.add(doc);

    doc.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element
            ? event.target.closest('[data-mobile-select-trigger]')
            : null;

        if (!(trigger instanceof HTMLElement)) {
            return;
        }

        const root = trigger.closest('[data-mobile-select]');

        if (!(root instanceof HTMLElement)) {
            return;
        }

        event.preventDefault();
        openSelectSheet(doc, root);
    });

    doc.addEventListener('input', (event) => {
        const input = event.target instanceof Element
            ? event.target.closest('[data-mobile-picker-search]')
            : null;

        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        const dialog = input.closest('dialog');

        if (dialog) {
            filterPickerOptions(dialog, input.value);
        }
    });
}

function enhanceSelect(root: HTMLElement) {
    if (root.hasAttribute('data-mobile-select-ready')) {
        updateTrigger(root);

        return;
    }

    const select = root.querySelector('select');
    const options = readOptions(root);

    if (!(select instanceof HTMLSelectElement) || options === null) {
        return;
    }

    try {
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.setAttribute('data-mobile-select-trigger', '');
        trigger.className = 'flex w-full items-center justify-between gap-3 rounded-lg border border-zinc-950/10 bg-white py-2.5 pr-3 pl-3 text-left text-sm text-zinc-950 focus:border-sky-600 focus:ring-2 focus:ring-sky-600/20 focus:outline-none dark:border-white/10 dark:bg-zinc-900 dark:text-white';

        const wrap = select.parentElement;

        if (!(wrap instanceof HTMLElement)) {
            return;
        }

        select.classList.add('sr-only');
        select.tabIndex = -1;
        wrap.querySelector('.pointer-events-none')?.setAttribute('hidden', '');
        wrap.append(trigger);
        root.setAttribute('data-mobile-select-ready', '');
        updateTrigger(root);
    } catch {
        root.removeAttribute('data-mobile-select-ready');
        select.classList.remove('sr-only');
        select.tabIndex = 0;
    }
}

function updateTrigger(root: HTMLElement) {
    const select = root.querySelector('select');
    const trigger = root.querySelector('[data-mobile-select-trigger]');
    const options = readOptions(root) ?? [];

    if (!(select instanceof HTMLSelectElement) || !(trigger instanceof HTMLElement)) {
        return;
    }

    const selected = options.find((option) => option.value === select.value);
    const placeholder = select.querySelector('option[value=""]')?.textContent ?? '';
    trigger.replaceChildren();

    if (selected) {
        trigger.append(optionContent(selected, root));
    } else {
        const label = document.createElement('span');
        label.className = 'text-zinc-500 dark:text-zinc-400';
        label.textContent = placeholder;
        trigger.append(label);
    }
}

function openSelectSheet(doc: Document, root: HTMLElement) {
    const select = root.querySelector('select');
    const options = readOptions(root);
    const label = root.querySelector('label')?.textContent.trim() ?? '';

    if (!(select instanceof HTMLSelectElement) || options === null) {
        return;
    }

    openSheet(doc, 'select', (dialog) => {
        const heading = dialog.querySelector('h2');
        const list = dialog.querySelector('[data-mobile-select-list]');
        const searchWrap = dialog.querySelector('[data-mobile-select-search-wrap]');
        const search = dialog.querySelector('[data-mobile-picker-search]');
        const searchable = root.hasAttribute('data-searchable') || options.length > SEARCH_AFTER;

        if (heading) {
            heading.textContent = label;
        }

        if (searchWrap instanceof HTMLElement) {
            searchWrap.hidden = !searchable;
        }

        if (search instanceof HTMLInputElement) {
            search.value = '';
        }

        if (!(list instanceof HTMLElement)) {
            return;
        }

        list.replaceChildren();

        options.forEach((option) => {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm font-medium transition-colors hover:bg-zinc-50 disabled:opacity-50 dark:hover:bg-white/5';
            button.disabled = option.disabled;
            button.setAttribute('data-mobile-picker-option', '');
            button.setAttribute('data-mobile-picker-label', option.label);
            button.append(optionContent(option, root));

            if (option.value === select.value) {
                button.setAttribute('aria-current', 'true');
            }

            button.addEventListener('click', () => {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                updateTrigger(root);
                dialog.close();
            });

            item.append(button);
            list.append(item);
        });
    });
}

interface SelectTone { bg: string, fg: string, fg_dark: string, accent: string }

interface SelectOption {
    value: string;
    label: string;
    description: string | null;
    avatar_url: string | null;
    icon: string | null;
    tone: SelectTone | null;
    disabled: boolean;
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function parseTone(value: unknown): SelectTone | null {
    if (!isRecord(value) || typeof value.bg !== 'string' || typeof value.fg !== 'string' || typeof value.fg_dark !== 'string' || typeof value.accent !== 'string') {
        return null;
    }

    return { bg: value.bg, fg: value.fg, fg_dark: value.fg_dark, accent: value.accent };
}

function parseOption(value: unknown): SelectOption | null {
    if (!isRecord(value) || typeof value.value !== 'string' || typeof value.label !== 'string') {
        return null;
    }

    return {
        value: value.value,
        label: value.label,
        description: typeof value.description === 'string' ? value.description : null,
        avatar_url: typeof value.avatar_url === 'string' ? value.avatar_url : null,
        icon: typeof value.icon === 'string' ? value.icon : null,
        tone: parseTone(value.tone),
        disabled: value.disabled === true,
    };
}

function optionContent(option: SelectOption, root: HTMLElement) {
    const row = document.createElement('span');
    row.className = 'flex min-w-0 items-center gap-2';

    if (option.avatar_url) {
        const img = document.createElement('img');
        img.src = option.avatar_url;
        img.alt = '';
        img.className = 'size-6 rounded-full';
        row.append(img);
    } else if (option.tone) {
        const swatch = document.createElement('span');
        swatch.className = 'mobile-chip mobile-chip--tone inline-flex size-6 shrink-0 items-center justify-center rounded-md';
        swatch.style.setProperty('--mobile-chip-bg', option.tone.bg);
        swatch.style.setProperty('--mobile-chip-fg', option.tone.fg);
        swatch.style.setProperty('--mobile-chip-fg-dark', option.tone.fg_dark);
        swatch.style.setProperty('--mobile-chip-accent', option.tone.accent);
        swatch.setAttribute('aria-hidden', 'true');
        appendOptionIcon(swatch, root, option);
        row.append(swatch);
    } else if (option.icon) {
        appendOptionIcon(row, root, option);
    }

    const text = document.createElement('span');
    text.className = 'min-w-0';
    const label = document.createElement('span');
    label.className = 'block truncate';
    label.textContent = option.label;
    text.append(label);

    if (option.description) {
        const description = document.createElement('span');
        description.className = 'block truncate text-xs font-normal text-zinc-500 dark:text-zinc-400';
        description.textContent = option.description;
        text.append(description);
    }

    row.append(text);

    return row;
}

function appendOptionIcon(container: HTMLElement, root: HTMLElement, option: SelectOption) {
    const icon = [...root.querySelectorAll('template[data-mobile-select-icon]')]
        .find((template) => template instanceof HTMLTemplateElement && template.dataset.mobileSelectIcon === option.value);

    if (icon instanceof HTMLTemplateElement) {
        container.append(icon.content.cloneNode(true));
    }
}

function readOptions(root: HTMLElement): SelectOption[] | null {
    const payload = root.querySelector('[data-mobile-select-options]');

    if (!(payload instanceof HTMLScriptElement) || payload.textContent === '') {
        return null;
    }

    try {
        const parsed: unknown = JSON.parse(payload.textContent);

        if (!Array.isArray(parsed)) {
            return null;
        }

        const options = parsed.map(parseOption);

        return options.every((option): option is SelectOption => option !== null) ? options : null;
    } catch {
        return null;
    }
}
