const initialized = new WeakSet<HTMLFormElement>();

export function syncDebriefFormState(doc: Document = document): void {
    doc.querySelectorAll<HTMLFormElement>('form[data-mobile-add-attendee-form]').forEach((addAttendeeForm) => {
        if (initialized.has(addAttendeeForm)) {
            return;
        }

        initialized.add(addAttendeeForm);
        addAttendeeForm.addEventListener('submit', () => {
            const debriefFormId = addAttendeeForm.dataset.mobileAddAttendeeForm;

            if (!debriefFormId) {
                return;
            }

            const debriefForm = doc.getElementById(debriefFormId);

            if (!(debriefForm instanceof HTMLFormElement)) {
                throw new Error(`Debrief form "${debriefFormId}" was not found.`);
            }

            const debriefData = new FormData(debriefForm);
            debriefData.delete('_token');
            addAttendeeForm.querySelectorAll('[data-mobile-debrief-state]').forEach((field) => {
                field.remove();
            });
            debriefData.forEach((value, name) => {
                if (typeof value !== 'string') {
                    return;
                }

                const field = doc.createElement('input');
                field.type = 'hidden';
                field.name = name;
                field.value = value;
                field.dataset.mobileDebriefState = '';
                addAttendeeForm.append(field);
            });
        });
    });
}
