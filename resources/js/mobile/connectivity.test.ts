import { beforeEach, describe, expect, it } from 'vitest';
import { renderOfflineStatus, setOfflineState, setSyncState, shellCached } from './connectivity.js';
import { button, html } from './test-dom.js';

describe('shellCached', () => {
    it('waits for the service worker to finish installing before checking the shell', async () => {
        let cached = false;
        let activate: () => void = () => undefined;
        const ready = new Promise<void>((resolve) => {
            activate = () => {
                cached = true;
                resolve();
            };
        });
        const result = shellCached({
            serviceWorker: { ready },
            cacheStorage: { match: () => Promise.resolve(cached ? {} : undefined) },
        });

        activate();

        expect(await result).toBe(true);
    });

    it('gives up waiting when no service worker becomes ready', async () => {
        const result = await shellCached({
            serviceWorker: { ready: new Promise(() => undefined) },
            cacheStorage: { match: () => Promise.resolve(undefined) },
            waitMs: 5,
        });

        expect(result).toBe(false);
    });
});

describe('setOfflineState', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <span data-mobile-offline-pill hidden></span>
            <main>
                <form method="post"><button id="respond">Yes</button><button id="locked" disabled>No</button></form>
                <form method="get"><button id="search">Search</button></form>
            </main>`;
    });

    it('disables POST forms while offline and restores only what it disabled', () => {
        setOfflineState(document, true);

        expect(html(document.querySelector('[data-mobile-offline-pill]')).hidden).toBe(false);
        expect(button(document.getElementById('respond')).disabled).toBe(true);
        expect(button(document.getElementById('search')).disabled).toBe(false);

        setOfflineState(document, false);

        expect(html(document.querySelector('[data-mobile-offline-pill]')).hidden).toBe(true);
        expect(button(document.getElementById('respond')).disabled).toBe(false);
        expect(button(document.getElementById('locked')).disabled).toBe(true);
    });
});

describe('setSyncState', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <a data-mobile-sync hidden>
                <span data-mobile-sync-state="saving" hidden></span>
                <span data-mobile-sync-state="partial" hidden></span>
                <span data-mobile-sync-state="none" hidden></span>
            </a>`;
    });

    const shown = () => {
        const sync = html(document.querySelector('[data-mobile-sync]'));

        return sync.hidden
            ? null
            : [...sync.querySelectorAll('[data-mobile-sync-state]')].filter((node) => node instanceof HTMLElement && !node.hidden).map((node) => (node instanceof HTMLElement ? node.dataset.mobileSyncState : undefined));
    };

    it('stays out of the way when the offline copy is complete', () => {
        setSyncState(document, { warm: { status: 'complete' } });
        expect(shown()).toBeNull();
    });

    it('shows a spinner while saving, then a warning for partial or missing saves', () => {
        setSyncState(document, { saving: true, warm: { status: 'complete' } });
        expect(shown()).toEqual(['saving']);

        setSyncState(document, { warm: { status: 'partial' } });
        expect(shown()).toEqual(['partial']);

        setSyncState(document, { warm: null });
        expect(shown()).toEqual(['none']);
    });

    it('gives way to the offline pill', () => {
        setSyncState(document, { offline: true, saving: true, warm: null });
        expect(shown()).toBeNull();
    });
});

describe('renderOfflineStatus', () => {
    it('reports partial and missing saves', () => {
        const node = document.createElement('p');
        node.dataset.labelPartial = 'Partly saved :time.';
        node.dataset.labelNone = 'Not saved yet.';

        renderOfflineStatus(node, null);
        expect(node.textContent).toBe('Not saved yet.');

        renderOfflineStatus(node, { status: 'partial', at: Date.parse('2026-11-09T20:00:00Z') });
        expect(node.textContent).toMatch(/^Partly saved .+\.$/);
    });
});
