import { afterEach, describe, expect, it, vi } from 'vitest';
import { refreshInboxList } from './inbox-list.js';
import { html } from './test-dom.js';

describe('inbox list refresh', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it('announces the unread count from the inbox payload', async () => {
        document.body.innerHTML = `
            <div data-mobile-inbox data-mobile-inbox-url="/m/data/inbox" data-mobile-inbox-unread-label="Unread">
                <template data-mobile-inbox-empty><p>Empty</p></template>
            </div>`;
        const root = html(document.querySelector('[data-mobile-inbox]'));
        const heard: unknown[] = [];
        root.addEventListener('mobile:inbox-unread', (event) => {
            heard.push(event instanceof CustomEvent ? event.detail : null);
        });

        vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response(JSON.stringify({
            notifications: [],
            unread_count: 3,
            unread_label: 'Inbox (3 unread notifications)',
        }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        }))));

        await refreshInboxList(root);

        expect(heard).toEqual([{ count: 3, label: 'Inbox (3 unread notifications)' }]);
    });
});
