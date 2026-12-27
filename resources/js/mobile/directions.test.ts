import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    DIRECTIONS_KEY,
    availableApps,
    detectPlatform,
    initDirections,
    rememberedApp,
} from './directions.js';

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const PIXEL = 'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

const LINKS = {
    google: 'https://www.google.com/maps/dir/?api=1&destination=52.6362,-1.133197',
    waze: 'https://waze.com/ul?ll=52.6362,-1.133197&navigate=yes',
    apple: 'https://maps.apple.com/?daddr=52.6362,-1.133197',
    geo: 'geo:0,0?q=52.6362,-1.133197(Tower%20Wall)',
};

describe('directions choices', () => {
    it('detects the platform from the user agent', () => {
        expect(detectPlatform({ userAgent: IPHONE })).toBe('apple');
        expect(detectPlatform({ userAgent: PIXEL })).toBe('android');
        expect(detectPlatform({ userAgent: 'Mozilla/5.0 (Windows NT 10.0)' })).toBe('other');
    });

    it('offers Apple Maps only on Apple devices and the phone chooser only on Android', () => {
        expect(availableApps('apple')).toEqual(['google', 'waze', 'apple']);
        expect(availableApps('android')).toEqual(['google', 'waze', 'geo']);
        expect(availableApps('other')).toEqual(['google', 'waze']);
    });

    it('asks again when the remembered app is not on this device', () => {
        expect(rememberedApp('apple', 'apple')).toBe('apple');
        expect(rememberedApp('apple', 'android')).toBeNull();
        expect(rememberedApp(null, 'apple')).toBeNull();
        expect(rememberedApp('bogus', 'other')).toBeNull();
    });
});

describe('directions button', () => {
    beforeAll(() => {
        HTMLDialogElement.prototype.showModal ??= function showModal() {
            this.open = true;
        };
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
            this.dispatchEvent(new Event('close'));
        };
        window.addEventListener('click', (event) => event.preventDefault());
    });

    beforeEach(() => {
        vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(IPHONE);
        localStorage.clear();
        document.body.innerHTML = `
            <template data-mobile-sheet="directions">
                <dialog data-mobile-sheet="directions">
                    <ul>
                        <li><a data-directions-app="google">Google Maps</a></li>
                        <li><a data-directions-app="waze">Waze</a></li>
                        <li><a data-directions-app="apple">Apple Maps</a></li>
                        <li><a data-directions-app="geo">Choose on this phone</a></li>
                        <li><button type="button" data-sheet-copy data-label-copied="Address copied"><span data-mobile-sheet-label>Copy address</span></button></li>
                    </ul>
                    <input type="checkbox" data-directions-remember>
                    <button type="button" data-mobile-sheet-cancel>Cancel</button>
                </dialog>
            </template>
            <a id="directions" href="${LINKS.google}" target="_blank" data-mobile-directions data-directions='${JSON.stringify(LINKS)}' data-directions-address="Tower Wall, 1 High Street, Leicester">Directions</a>
            <div data-mobile-directions-setting>
                <button data-directions-choice="ask"></button>
                <button data-directions-choice="google"></button>
                <button data-directions-choice="apple"></button>
                <button data-directions-choice="geo"></button>
            </div>`;
        initDirections(document);
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    const tap = (element: any) => element.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    const sheetApps = () => [...(document.querySelectorAll('dialog a[data-directions-app]') as any)].map((link) => (link as any).dataset.directionsApp);

    it('opens a sheet of the apps this phone can use', () => {
        tap((document.getElementById('directions') as any));

        expect((document.querySelector('dialog') as any)?.open).toBe(true);
        expect(sheetApps()).toEqual(['google', 'waze', 'apple']);
        expect((document.querySelector('dialog a[data-directions-app="apple"]') as any).getAttribute('href')).toBe(LINKS.apple);
    });

    it('remembers the choice and goes straight there next time', () => {
        tap((document.getElementById('directions') as any));
        (document.querySelector('dialog input[data-directions-remember]') as any).checked = true;
        tap((document.querySelector('dialog a[data-directions-app="waze"]') as any));

        expect(localStorage.getItem(DIRECTIONS_KEY)).toBe('waze');
        expect((document.querySelector('dialog') as any)?.open).toBe(false);

        tap((document.getElementById('directions') as any));

        expect((document.querySelector('dialog[open]') as any)).toBeNull();
        expect((document.getElementById('directions') as any).getAttribute('href')).toBe(LINKS.waze);
    });

    it('does not remember the choice unless asked', () => {
        tap((document.getElementById('directions') as any));
        tap((document.querySelector('dialog a[data-directions-app="apple"]') as any));

        expect(localStorage.getItem(DIRECTIONS_KEY)).toBeNull();
    });

    const pointer = (element: any, type: any, extra = {}) => {
        const event = new MouseEvent(type, { bubbles: true, cancelable: true, clientX: 0, clientY: 0, ...extra });
        Object.defineProperty(event, 'pointerType', { value: 'touch' });
        element.dispatchEvent(event);
    };

    it('opens the sheet on a long press even when an app is remembered, and swallows the release tap', () => {
        vi.useFakeTimers();
        localStorage.setItem(DIRECTIONS_KEY, 'waze');
        const venue = (document.getElementById('directions') as any);

        pointer(venue, 'pointerdown');
        vi.advanceTimersByTime(500);
        pointer(venue, 'pointerup');
        const release = new MouseEvent('click', { bubbles: true, cancelable: true });
        venue!.dispatchEvent(release);

        expect((document.querySelector('dialog[open]') as any)).not.toBeNull();
        expect(release.defaultPrevented).toBe(true);
        expect(venue!.getAttribute('href')).toBe(LINKS.google);
        vi.useRealTimers();
    });

    it('does not open the sheet when the press moves (a scroll)', () => {
        vi.useFakeTimers();
        const venue = (document.getElementById('directions') as any);

        pointer(venue, 'pointerdown');
        pointer(venue, 'pointermove', { clientY: 30 });
        vi.advanceTimersByTime(500);

        expect((document.querySelector('dialog') as any)).toBeNull();
        vi.useRealTimers();
    });

    it('copies the address from the sheet', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });

        (document.getElementById('directions') as any).dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
        tap((document.querySelector('dialog [data-sheet-copy]') as any));
        await Promise.resolve();

        expect(writeText).toHaveBeenCalledWith('Tower Wall, 1 High Street, Leicester');
        expect((document.querySelector('dialog [data-mobile-sheet-label]') as any).textContent).toBe('Address copied');
    });

    it('lets settings show only this phone’s apps and go back to asking', () => {
        const setting = (choice: any) => (document.querySelector(`[data-directions-choice="${choice}"]`) as any);

        expect(setting!('geo').hidden).toBe(true);
        expect(setting!('apple').hidden).toBe(false);
        expect(setting!('ask').getAttribute('aria-checked')).toBe('true');

        tap(setting('apple'));

        expect(localStorage.getItem(DIRECTIONS_KEY)).toBe('apple');
        expect(setting!('apple').getAttribute('aria-checked')).toBe('true');

        tap(setting('ask'));

        expect(localStorage.getItem(DIRECTIONS_KEY)).toBeNull();
        expect(setting!('ask').dataset.selected).toBe('true');
    });
});
