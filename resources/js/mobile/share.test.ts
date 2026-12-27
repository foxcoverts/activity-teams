import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { calendarFileName, initShare, setShare } from './share.js';
import { anchor, dialog, form, html, tap } from './test-dom.js';

const SHARE = {
    title: 'Climbing',
    url: 'https://teams.test/member/bookings/abc',
    calendar_url: 'https://teams.test/bookings/abc.ics',
    email_invite_url: 'https://teams.test/m/bookings/abc/email-invite',
};

describe('share sheet', () => {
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
        document.body.removeAttribute('data-mobile-offline-shell');
        document.body.innerHTML = `
            <template data-mobile-sheet="share">
                <dialog data-mobile-sheet="share">
                    <ul>
                        <li><button type="button" data-sheet-copy data-label-copied="Link copied"><span data-mobile-sheet-label>Copy link</span></button></li>
                        <li><button type="button" data-share-send>Send to someone</button></li>
                        <li><a data-share-calendar data-needs-connection>Add to calendar</a></li>
                        <li><button type="submit" form="mobile-share-email-invite" data-share-email-invite data-needs-connection>Email me the invite</button></li>
                    </ul>
                    <form id="mobile-share-email-invite" method="post" hidden></form>
                    <p data-sheet-offline-note hidden>Calendar options need a connection.</p>
                </dialog>
            </template>
            <button type="button" id="share" data-mobile-share data-share='${JSON.stringify(SHARE)}'>Share</button>`;
        initShare(document);
    });

    afterEach(() => {
        vi.restoreAllMocks();
        Reflect.deleteProperty(navigator, 'share');
        Reflect.deleteProperty(navigator, 'canShare');
        Reflect.deleteProperty(navigator, 'clipboard');
    });

    const items = () => [...document.querySelectorAll('dialog li')].map((item) => item.textContent?.trim());

    it('offers the link and calendar items, and leaves out Send where the phone cannot share', () => {
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn() }, configurable: true });

        tap(html(document.getElementById('share')));

        expect(items()).toEqual(['Copy link', 'Add to calendar', 'Email me the invite']);
        expect(anchor(document.querySelector('a[data-share-calendar]')).getAttribute('href')).toBe(SHARE.calendar_url);
        expect(form(document.querySelector('form#mobile-share-email-invite')).getAttribute('action')).toBe(SHARE.email_invite_url);
    });

    it('leaves out the calendar items for someone who cannot use them', () => {
        html(document.getElementById('share')).setAttribute('data-share', JSON.stringify({ ...SHARE, calendar_url: null, email_invite_url: null }));
        Object.defineProperty(navigator, 'share', { value: vi.fn().mockResolvedValue(undefined), configurable: true });

        tap(html(document.getElementById('share')));

        expect(items()).toContain('Send to someone');
        expect(items()).not.toContain('Add to calendar');
        expect(items()).not.toContain('Email me the invite');
    });

    it('sends the link through the phone share sheet, and a cancelled share is not an error', async () => {
        const share = vi.fn().mockRejectedValue(new DOMException('cancelled', 'AbortError'));
        Object.defineProperty(navigator, 'share', { value: share, configurable: true });

        tap(html(document.getElementById('share')));
        tap(html(document.querySelector('dialog [data-share-send]')));
        await Promise.resolve();

        expect(share).toHaveBeenCalledWith({ title: 'Climbing', url: SHARE.url });
        expect(document.querySelector('dialog[open]')).toBeNull();
    });

    it('copies the link', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });

        tap(html(document.getElementById('share')));
        tap(html(document.querySelector('dialog [data-sheet-copy]')));
        await Promise.resolve();

        expect(writeText).toHaveBeenCalledWith(SHARE.url);
        expect(html(document.querySelector('dialog [data-mobile-sheet-label]')).textContent).toBe('Link copied');
    });

    it('hands the fetched calendar file to the share sheet when the phone can share files', async () => {
        const share = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'share', { value: share, configurable: true });
        Object.defineProperty(navigator, 'canShare', { value: () => true, configurable: true });
        vi.spyOn(window, 'fetch').mockResolvedValue(new Response('BEGIN:VCALENDAR', { status: 200 }));

        tap(html(document.getElementById('share')));
        await new Promise((resolve) => setTimeout(resolve, 0));
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        anchor(document.querySelector('a[data-share-calendar]')).dispatchEvent(click);

        expect(share).toHaveBeenCalledTimes(1);
        const payload = share.mock.calls[0]?.[0] as { files?: File[] } | undefined;
        expect(payload?.files?.[0]?.name).toBe('climbing.ics');
    });

    it('falls back to the calendar link when the share sheet refuses the file', async () => {
        Object.defineProperty(navigator, 'share', { value: vi.fn().mockRejectedValue(new DOMException('no', 'NotAllowedError')), configurable: true });
        Object.defineProperty(navigator, 'canShare', { value: () => true, configurable: true });
        vi.spyOn(window, 'fetch').mockResolvedValue(new Response('BEGIN:VCALENDAR', { status: 200 }));
        const assign = vi.fn();
        vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign });

        tap(html(document.getElementById('share')));
        await new Promise((resolve) => setTimeout(resolve, 0));
        tap(anchor(document.querySelector('a[data-share-calendar]')));
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(assign).toHaveBeenCalledWith(SHARE.calendar_url);
    });

    it('disables the calendar items offline', () => {
        document.body.setAttribute('data-mobile-offline-shell', '');

        tap(html(document.getElementById('share')));

        expect(anchor(document.querySelector('a[data-share-calendar]')).getAttribute('aria-disabled')).toBe('true');
        expect(html(document.querySelector('[data-share-email-invite]')).getAttribute('aria-disabled')).toBe('true');
        expect(html(document.querySelector('[data-sheet-offline-note]')).hidden).toBe(false);
    });

    it('lets the offline shell show and hide the header button', () => {
        const trigger = html(document.getElementById('share'));

        setShare(document, null);
        expect(trigger.hidden).toBe(true);

        setShare(document, SHARE);
        expect(trigger.hidden).toBe(false);
        const parsed: unknown = JSON.parse(trigger.getAttribute('data-share') ?? 'null');
        expect(parsed && typeof parsed === 'object' && 'url' in parsed ? parsed.url : null).toBe(SHARE.url);
    });

    it('opens a sheet that belongs to the page, not the template’s inert document', () => {
        tap(html(document.getElementById('share')));

        expect(dialog(document.querySelector('dialog')).ownerDocument).toBe(document);
    });

    it('names the calendar file after the booking', () => {
        expect(calendarFileName('Climbing: Tower Wall!')).toBe('climbing-tower-wall.ics');
        expect(calendarFileName('???')).toBe('booking.ics');
    });
});
