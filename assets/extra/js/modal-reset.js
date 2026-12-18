(function () {
    "use strict";

    if (window.pslModalResetReady) return;
    window.pslModalResetReady = true;

    function snapshotButton(button) {
        if (button.dataset.modalResetSnapshot) return;
        button.dataset.modalResetSnapshot = JSON.stringify({
            html: button.innerHTML,
            disabled: button.disabled,
            form: button.getAttribute('form') || ''
        });
    }

    function restoreButton(button) {
        var snapshot;
        try {
            snapshot = JSON.parse(button.dataset.modalResetSnapshot || 'null');
        } catch (error) {
            snapshot = null;
        }
        if (!snapshot) return;

        button.innerHTML = snapshot.html;
        button.disabled = snapshot.disabled;
        button.removeAttribute('aria-busy');
        delete button.dataset.ajaxSubmitting;
        delete button.dataset.isSubmitting;
        if (snapshot.form) {
            button.setAttribute('form', snapshot.form);
        } else {
            button.removeAttribute('form');
        }
    }

    function resetForm(form) {
        form.reset();
        form.classList.remove('was-validated');
        delete form.dataset.ajaxSubmitting;
        delete form.dataset.isSubmitting;

        form.querySelectorAll('.is-invalid, .is-valid').forEach(function (input) {
            input.classList.remove('is-invalid', 'is-valid');
        });

        form.querySelectorAll('.invalid-feedback, .valid-feedback').forEach(function (feedback) {
            feedback.remove();
        });

        form.querySelectorAll('input, select, textarea').forEach(function (control) {
            control.dispatchEvent(new Event('change', { bubbles: true }));
            control.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    function resetModal(modal) {
        modal.querySelectorAll('form').forEach(function (form) {
            resetForm(form);
        });
        modal.querySelectorAll('[data-modal-reset-remove]').forEach(function (element) {
            element.remove();
        });
        modal.querySelectorAll('[data-processing-submit]').forEach(function (button) {
            restoreButton(button);
        });
    }

    function modalFromEvent(event) {
        var modal = event && event.target;

        return modal && modal.matches && modal.matches('.modal') ? modal : null;
    }

    function handleModalShow(event) {
        var modal = modalFromEvent(event);
        if (!modal) return;

        modal.querySelectorAll('[data-processing-submit]').forEach(snapshotButton);
    }

    function handleModalHidden(event) {
        var modal = modalFromEvent(event);
        if (!modal || modal.dataset.modalResetHandled === 'true') return;

        modal.dataset.modalResetHandled = 'true';
        resetModal(modal);

        window.setTimeout(function () {
            delete modal.dataset.modalResetHandled;
        }, 0);
    }

    document.addEventListener('show.bs.modal', handleModalShow);
    document.addEventListener('hidden.bs.modal', handleModalHidden);

    if (window.jQuery) {
        window.jQuery(document).on('show.bs.modal', '.modal', handleModalShow);
        window.jQuery(document).on('hidden.bs.modal', '.modal', handleModalHidden);
    }
})();
