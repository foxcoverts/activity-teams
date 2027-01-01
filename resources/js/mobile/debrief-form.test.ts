import { beforeEach, describe, expect, it, vi } from 'vitest';
import { syncDebriefFormState } from './debrief-form.js';
import { form } from './test-dom.js';

describe('debrief attendee form state', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <form id="mobile-debrief-form">
                <input type="hidden" name="_token" value="debrief-token">
                <input name="hours" value="1.5">
                <input name="participant_count" value="" required>
            </form>
            <select name="marks[42]" form="mobile-debrief-form">
                <option value="skip" selected>Not marked</option>
            </select>
            <form data-mobile-add-attendee-form="mobile-debrief-form">
                <input type="hidden" name="_token" value="add-attendee-token">
                <input name="add_user_id" value="73" required>
            </form>`;

        syncDebriefFormState(document);
    });

    it('copies current debrief fields and marks to the separate add form', () => {
        const addForm = form(document.querySelector('[data-mobile-add-attendee-form]'));
        addForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        const data = new FormData(addForm);

        expect(data.get('add_user_id')).toBe('73');
        expect(data.get('hours')).toBe('1.5');
        expect(data.get('participant_count')).toBe('');
        expect(data.get('marks[42]')).toBe('skip');
        expect(data.getAll('_token')).toEqual(['add-attendee-token']);
        expect(addForm.checkValidity()).toBe(true);
    });

    it('lets native required validation block an empty attendee selection', () => {
        document.body.innerHTML = `
            <form data-mobile-add-attendee-form="mobile-debrief-form">
                <select name="add_user_id" required>
                    <option value="" selected disabled>Choose a person</option>
                </select>
            </form>`;
        syncDebriefFormState(document);

        const addForm = form(document.querySelector('[data-mobile-add-attendee-form]'));
        const submit = vi.fn();
        addForm.addEventListener('submit', submit);

        expect(addForm.checkValidity()).toBe(false);
        addForm.requestSubmit();
        expect(submit).not.toHaveBeenCalled();
    });
});
