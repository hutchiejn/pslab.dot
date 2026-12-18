(function () {
    "use strict";

    if (window.pslProcessingSubmitReady) return;
    window.pslProcessingSubmitReady = true;

    var pendingForms = window.pslProcessingPendingForms;
    if (!pendingForms) {
        pendingForms = new WeakSet();
        window.pslProcessingPendingForms = pendingForms;
    }

    let lastClickedSubmitButton = null;
    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-processing-submit]');
        if (btn) lastClickedSubmitButton = btn;
    }, true);

    document.addEventListener('submit', function (event) {
        var form = event.target;
        var submitButton = event.submitter
            || lastClickedSubmitButton
            || form.querySelector?.('[data-processing-submit]');
        lastClickedSubmitButton = null;

        if (!submitButton?.matches('[data-processing-submit]') || event.defaultPrevented) return;
        if (pendingForms.has(form)) return event.preventDefault();

        pendingForms.add(form);
        form.dataset.isSubmitting = 'true';

        // Defer the disable/text swap until after the browser has finished the
        // default submission. Disabling the submitter synchronously inside the
        // submit event can cancel the submission and drops the button from the
        // request payload in some browsers.
        setTimeout(function () {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            submitButton.textContent = submitButton.dataset.processingText || 'Processing...';
        }, 0);
    });
})();
