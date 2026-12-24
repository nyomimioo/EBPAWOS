export function installConfirmationDialog(documentRef) {
    const dialog = documentRef.getElementById('app-confirmation-dialog');
    const title = documentRef.getElementById('app-confirmation-title');
    const message = documentRef.getElementById('app-confirmation-message');
    const cancelButton = documentRef.getElementById('app-confirmation-cancel');
    const continueButton = documentRef.getElementById('app-confirmation-continue');

    if (
        !dialog
        || !title
        || !message
        || !cancelButton
        || !continueButton
        || typeof dialog.showModal !== 'function'
    ) {
        return;
    }

    const defaultTitle = title.textContent;
    const defaultContinueLabel = continueButton.textContent;
    const defaultCancelLabel = cancelButton.textContent;
    let pendingForm = null;
    let pendingSubmitter = null;

    function clearPendingForm() {
        pendingForm = null;
        pendingSubmitter = null;
    }

    documentRef.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form?.dataset?.confirmMessage) return;

        if (form.dataset.confirmationApproved === 'true') {
            delete form.dataset.confirmationApproved;
            return;
        }

        event.preventDefault();
        pendingForm = form;
        pendingSubmitter = event.submitter ?? null;
        title.textContent = form.dataset.confirmTitle || defaultTitle;
        message.textContent = form.dataset.confirmMessage;
        continueButton.textContent = form.dataset.confirmContinueLabel || defaultContinueLabel;
        cancelButton.textContent = form.dataset.confirmCancelLabel || defaultCancelLabel;
        dialog.showModal();
        continueButton.focus();
    }, true);

    cancelButton.addEventListener('click', () => {
        clearPendingForm();
        dialog.close();
    });

    dialog.addEventListener('cancel', clearPendingForm);

    continueButton.addEventListener('click', () => {
        const form = pendingForm;
        const submitter = pendingSubmitter;
        clearPendingForm();
        dialog.close();

        if (!form) return;

        form.dataset.confirmationApproved = 'true';
        try {
            if (typeof form.requestSubmit === 'function') {
                if (submitter) {
                    form.requestSubmit(submitter);
                } else {
                    form.requestSubmit();
                }
            } else if (form.reportValidity() && typeof form.submit === 'function') {
                form.submit();
            }
        } finally {
            delete form.dataset.confirmationApproved;
        }
    });
}

if (typeof document !== 'undefined') {
    installConfirmationDialog(document);
}
