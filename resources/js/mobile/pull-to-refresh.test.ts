import { afterEach, describe, expect, it, vi } from 'vitest';
import { initPullToRefresh } from './pull-to-refresh.js';
import { html } from './test-dom.js';

function touch(type: string, clientY: number | null) {
    const event = new Event(type, { bubbles: true, cancelable: true });
    Object.defineProperty(event, 'touches', { value: clientY === null ? [] : [{ clientY }] });
    window.dispatchEvent(event);
}

describe('pull to refresh', () => {
    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('keeps the spinner showing while a reload-mode screen reloads', async () => {
        document.body.innerHTML = '<div data-mobile-ptr hidden><span data-mobile-ptr-label></span></div>';
        document.body.dataset.mobilePtrMode = 'reload';
        const reload = vi.fn();
        vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, reload });

        initPullToRefresh();

        touch('touchstart', 100);
        touch('touchmove', 400);
        touch('touchend', null);

        await vi.waitFor(() => {
            expect(reload).toHaveBeenCalledOnce();
        });
        await new Promise((resolve) => setTimeout(resolve, 0));

        const indicator = html(document.querySelector('[data-mobile-ptr]'));
        expect(indicator.hidden).toBe(false);
        expect(indicator.dataset.refreshing).toBe('true');
    });
});
