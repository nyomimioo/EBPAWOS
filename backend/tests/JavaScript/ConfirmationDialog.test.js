import assert from 'node:assert/strict';
import test from 'node:test';
import { installConfirmationDialog } from '../../resources/js/confirmation-dialog.js';

class FakeElement {
    constructor(textContent = '') {
        this.textContent = textContent;
        this.dataset = {};
        this.listeners = {};
        this.open = false;
    }

    addEventListener(type, listener) {
        this.listeners[type] = listener;
    }

    focus() {}

    showModal() {
        this.open = true;
    }

    close() {
        this.open = false;
    }

    click() {
        this.listeners.click?.();
    }
}

function createDialog() {
    const elements = {
        'app-confirmation-dialog': new FakeElement(),
        'app-confirmation-title': new FakeElement('Confirm action'),
        'app-confirmation-message': new FakeElement(),
        'app-confirmation-cancel': new FakeElement('Cancel'),
        'app-confirmation-continue': new FakeElement('Continue'),
    };
    const document = {
        listeners: {},
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        getElementById(id) {
            return elements[id];
        },
    };

    installConfirmationDialog(document);

    return { document, elements };
}

function submitEvent(target, submitter = null) {
    return {
        target,
        submitter,
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };
}

test('confirmation dialog displays form-provided text and submits only after approval', () => {
    const { document, elements } = createDialog();
    const form = {
        dataset: {
            confirmTitle: 'Confirm workflow action',
            confirmMessage: 'Deactivate the Payroll workflow?',
            confirmContinueLabel: 'Deactivate',
        },
        requestSubmit(submitter) {
            this.submitter = submitter;
            const event = submitEvent(this, submitter);
            document.listeners.submit(event);
            this.resubmissionPrevented = event.prevented;
        },
    };
    const submitter = {};
    const event = submitEvent(form, submitter);

    document.listeners.submit(event);

    assert.equal(event.prevented, true);
    assert.equal(elements['app-confirmation-dialog'].open, true);
    assert.equal(elements['app-confirmation-title'].textContent, 'Confirm workflow action');
    assert.equal(elements['app-confirmation-message'].textContent, 'Deactivate the Payroll workflow?');
    assert.equal(elements['app-confirmation-continue'].textContent, 'Deactivate');

    elements['app-confirmation-continue'].click();

    assert.equal(form.submitter, submitter);
    assert.equal(form.resubmissionPrevented, false);
    assert.equal(form.dataset.confirmationApproved, undefined);
    assert.equal(elements['app-confirmation-dialog'].open, false);
});

test('cancelling the confirmation dialog does not submit the form', () => {
    const { document, elements } = createDialog();
    let submitted = false;
    const form = {
        dataset: { confirmMessage: 'Delete this item?' },
        requestSubmit() {
            submitted = true;
        },
    };
    const event = submitEvent(form);

    document.listeners.submit(event);
    elements['app-confirmation-cancel'].click();
    elements['app-confirmation-continue'].click();

    assert.equal(event.prevented, true);
    assert.equal(submitted, false);
    assert.equal(elements['app-confirmation-dialog'].open, false);
});
