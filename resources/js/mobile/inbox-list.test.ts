import { afterEach, describe, expect, it, vi } from 'vitest';
import { refreshInboxList } from './inbox-list.js';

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
        const root = (document.querySelector('[data-mobile-inbox]') as any);
        const heard: any = [];
        root!.addEventListener('mobile:inbox-unread', (event: any) => {
            heard.push((event as any).detail);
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
