import { beforeEach, describe, expect, it } from 'vitest';
import { renderOfflineStatus, setOfflineState } from './connectivity.js';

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

        expect(document.querySelector('[data-mobile-offline-pill]').hidden).toBe(false);
        expect(document.getElementById('respond').disabled).toBe(true);
        expect(document.getElementById('search').disabled).toBe(false);

        setOfflineState(document, false);

        expect(document.querySelector('[data-mobile-offline-pill]').hidden).toBe(true);
        expect(document.getElementById('respond').disabled).toBe(false);
        expect(document.getElementById('locked').disabled).toBe(true);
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
