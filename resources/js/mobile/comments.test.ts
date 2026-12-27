import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { initComments, syncComments } from './comments.js';

describe('syncComments', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        document.body.removeAttribute('data-mobile-offline-shell');
    });

    it('scrolls the highlighted comment into view', () => {
        document.body.innerHTML = '<div data-mobile-comment-highlight data-mobile-comment-focus id="comment-1"></div>';
        const row = (document.getElementById('comment-1') as any);
        row!.scrollIntoView = vi.fn();

        syncComments(document);

        expect(row!.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
    });

    it('scrolls the comment being edited or removed into view', () => {
        document.body.innerHTML = '<div data-mobile-comment-focus id="comment-2"></div>';
        const row = (document.getElementById('comment-2') as any);
        row!.scrollIntoView = vi.fn();

        syncComments(document);

        expect(row!.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
    });

    it('opens the comments section when cancel returns to it', () => {
        document.body.innerHTML = '<details id="comments"><summary>Comments</summary></details>';
        const section = (document.getElementById('comments') as any);
        section!.scrollIntoView = vi.fn();
        window.location.hash = '#comments';

        syncComments(document);

        expect((section as any)!.open).toBe(true);
        expect(section!.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        window.location.hash = '';
    });

    it('scrolls to a comment hash, or the comments section when that row is gone', () => {
        document.body.innerHTML = '<details id="comments"></details><div id="comment-3"></div>';
        const row = (document.getElementById('comment-3') as any);
        const section = (document.getElementById('comments') as any);
        row!.scrollIntoView = vi.fn();
        section!.scrollIntoView = vi.fn();
        window.location.hash = '#comment-3';

        syncComments(document);

        expect(row!.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        row!.remove();
        syncComments(document);

        expect(section!.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        window.location.hash = '';
    });

    it('shows the composer note while the page is offline', () => {
        document.body.innerHTML = '<p data-mobile-comment-offline hidden>Needs a connection</p>';
        Object.defineProperty(navigator, 'onLine', { configurable: true, value: false });

        syncComments(document);

        expect((document.querySelector('[data-mobile-comment-offline]') as any).hidden).toBe(false);

        syncComments(document, false);

        expect((document.querySelector('[data-mobile-comment-offline]') as any).hidden).toBe(true);

        Object.defineProperty(navigator, 'onLine', { configurable: true, value: true });
    });

    it('disables edit and remove while offline', () => {
        document.body.innerHTML = '<button type="button" data-mobile-comment-write>Edit</button>';

        syncComments(document, true);

        expect((document.querySelector('[data-mobile-comment-write]') as any).disabled).toBe(true);

        syncComments(document, false);

        expect((document.querySelector('[data-mobile-comment-write]') as any).disabled).toBe(false);
    });
});

describe('comment actions', () => {
    beforeAll(() => {
        HTMLDialogElement.prototype.showModal ??= function showModal() {
            this.open = true;
        };
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
            this.dispatchEvent(new Event('close'));
        };
        initComments(document);
    });

    beforeEach(() => {
        document.body.innerHTML = `
            <details id="comments" open>
                <summary>Comments</summary>
                <article data-mobile-comment data-comment-body="Bring helmets." data-comment-trashed="0">
                    <img src="/avatar.png" alt="">
                    <div>
                        <p>Ada</p>
                        <time>just now</time>
                        <div data-mobile-comment-body>Bring helmets.</div>
                        <form data-mobile-comment-edit-form hidden>
                            <textarea id="comment-edit-1">Bring helmets.</textarea>
                            <button type="button" data-mobile-comment-cancel>Cancel</button>
                        </form>
                        <p data-mobile-comment-actions>
                            <button type="button" data-mobile-comment-edit>Edit</button>
                            <button type="button" data-mobile-comment-remove data-remove-url="/m/comments/1/remove">Remove</button>
                        </p>
                    </div>
                </article>
            </details>
            <template data-mobile-sheet="comment-remove">
                <dialog data-mobile-sheet="comment-remove" data-heading="Remove this comment?" data-heading-complete="Remove this comment completely?">
                    <h2>Remove this comment?</h2>
                    <div data-comment-remove-preview></div>
                    <button type="submit" form="mobile-comment-remove-form">Remove</button>
                    <form id="mobile-comment-remove-form" method="post" hidden></form>
                    <button type="button" data-mobile-sheet-cancel>Cancel</button>
                </dialog>
            </template>`;
    });

    it('opens the edit form on the comment and cancel restores it', () => {
        const row = (document.querySelector('[data-mobile-comment]') as any);
        const body = (row!.querySelector('[data-mobile-comment-body]') as any);
        const form = (row!.querySelector('[data-mobile-comment-edit-form]') as any);
        const actions = (row!.querySelector('[data-mobile-comment-actions]') as any);
        const textarea = (form!.querySelector('textarea') as any);

        (row!!.querySelector('[data-mobile-comment-edit]') as any).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        expect((body as any)!.hidden).toBe(true);
        expect((form as any)!.hidden).toBe(false);
        expect((actions as any)!.hidden).toBe(true);

        textarea!.value = 'Changed';
        (row!!.querySelector('[data-mobile-comment-cancel]') as any).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        expect((body as any)!.hidden).toBe(false);
        expect((form as any)!.hidden).toBe(true);
        expect((actions as any)!.hidden).toBe(false);
        expect(textarea!.value).toBe('Bring helmets.');
        expect((document.getElementById('comments') as any).open).toBe(true);
    });

    it('asks to remove a comment in a sheet that shows the comment', () => {
        (document.querySelector('[data-mobile-comment-remove]') as any).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        const sheet = (document.querySelector('body > dialog[data-mobile-sheet="comment-remove"]') as any);
        const preview = (sheet!.querySelector('[data-comment-remove-preview]') as any);

        expect((sheet as any)!.open).toBe(true);
        expect((sheet!!.querySelector('h2') as any).textContent).toBe('Remove this comment?');
        expect(preview!.textContent).toContain('Ada');
        expect(preview!.textContent).toContain('just now');
        expect(preview!.textContent).toContain('Bring helmets.');
        expect((preview!.querySelector('img') as any)?.getAttribute('src')).toBe('/avatar.png');
        expect((preview!.querySelector('[data-mobile-comment-actions]') as any)).toBeNull();
        expect((preview!.querySelector('[data-mobile-comment-edit-form]') as any)).toBeNull();
        expect((sheet!!.querySelector('#mobile-comment-remove-form') as any).getAttribute('action')).toBe('/m/comments/1/remove');
        expect((document.getElementById('comments') as any).open).toBe(true);
    });
});
