import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { initComments, syncComments } from './comments.js';
import { button, details, dialog, form, html, textarea } from './test-dom.js';

describe('syncComments', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        document.body.removeAttribute('data-mobile-offline-shell');
    });

    it('scrolls the highlighted comment into view', () => {
        document.body.innerHTML = '<div data-mobile-comment-highlight data-mobile-comment-focus id="comment-1"></div>';
        const row = html(document.getElementById('comment-1'));
        row.scrollIntoView = vi.fn();

        syncComments(document);

        expect(row.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
    });

    it('scrolls the comment being edited or removed into view', () => {
        document.body.innerHTML = '<div data-mobile-comment-focus id="comment-2"></div>';
        const row = html(document.getElementById('comment-2'));
        row.scrollIntoView = vi.fn();

        syncComments(document);

        expect(row.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
    });

    it('opens the comments section when cancel returns to it', () => {
        document.body.innerHTML = '<details id="comments"><summary>Comments</summary></details>';
        const section = details(document.getElementById('comments'));
        section.scrollIntoView = vi.fn();
        window.location.hash = '#comments';

        syncComments(document);

        expect(section.open).toBe(true);
        expect(section.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        window.location.hash = '';
    });

    it('scrolls to a comment hash, or the comments section when that row is gone', () => {
        document.body.innerHTML = '<details id="comments"></details><div id="comment-3"></div>';
        const row = html(document.getElementById('comment-3'));
        const section = details(document.getElementById('comments'));
        row.scrollIntoView = vi.fn();
        section.scrollIntoView = vi.fn();
        window.location.hash = '#comment-3';

        syncComments(document);

        expect(row.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        row.remove();
        syncComments(document);

        expect(section.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });

        window.location.hash = '';
    });

    it('shows the composer note while the page is offline', () => {
        document.body.innerHTML = '<p data-mobile-comment-offline hidden>Needs a connection</p>';
        Object.defineProperty(navigator, 'onLine', { configurable: true, value: false });

        syncComments(document);

        expect(html(document.querySelector('[data-mobile-comment-offline]')).hidden).toBe(false);

        syncComments(document, false);

        expect(html(document.querySelector('[data-mobile-comment-offline]')).hidden).toBe(true);

        Object.defineProperty(navigator, 'onLine', { configurable: true, value: true });
    });

    it('disables edit and remove while offline', () => {
        document.body.innerHTML = '<button type="button" data-mobile-comment-write>Edit</button>';

        syncComments(document, true);

        expect(button(document.querySelector('[data-mobile-comment-write]')).disabled).toBe(true);

        syncComments(document, false);

        expect(button(document.querySelector('[data-mobile-comment-write]')).disabled).toBe(false);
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
        const row = html(document.querySelector('[data-mobile-comment]'));
        const body = html(row.querySelector('[data-mobile-comment-body]'));
        const editForm = html(row.querySelector('[data-mobile-comment-edit-form]'));
        const actions = html(row.querySelector('[data-mobile-comment-actions]'));
        const field = textarea(editForm.querySelector('textarea'));

        button(row.querySelector('[data-mobile-comment-edit]')).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        expect(body.hidden).toBe(true);
        expect(editForm.hidden).toBe(false);
        expect(actions.hidden).toBe(true);

        field.value = 'Changed';
        button(row.querySelector('[data-mobile-comment-cancel]')).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        expect(body.hidden).toBe(false);
        expect(editForm.hidden).toBe(true);
        expect(actions.hidden).toBe(false);
        expect(field.value).toBe('Bring helmets.');
        expect(details(document.getElementById('comments')).open).toBe(true);
    });

    it('asks to remove a comment in a sheet that shows the comment', () => {
        button(document.querySelector('[data-mobile-comment-remove]')).dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true }),
        );

        const sheet = dialog(document.querySelector('body > dialog[data-mobile-sheet="comment-remove"]'));
        const preview = html(sheet.querySelector('[data-comment-remove-preview]'));

        expect(sheet.open).toBe(true);
        expect(html(sheet.querySelector('h2')).textContent).toBe('Remove this comment?');
        expect(preview.textContent).toContain('Ada');
        expect(preview.textContent).toContain('just now');
        expect(preview.textContent).toContain('Bring helmets.');
        expect(preview.querySelector('img')?.getAttribute('src')).toBe('/avatar.png');
        expect(preview.querySelector('[data-mobile-comment-actions]')).toBeNull();
        expect(preview.querySelector('[data-mobile-comment-edit-form]')).toBeNull();
        expect(form(sheet.querySelector('#mobile-comment-remove-form')).getAttribute('action')).toBe('/m/comments/1/remove');
        expect(details(document.getElementById('comments')).open).toBe(true);
    });
});
