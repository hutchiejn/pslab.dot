(function () {
    "use strict";

    // Global AJAX single-owner + dynamic-action safety v3.
    if (window.pslAjaxSubmitReady) return;
    window.pslAjaxSubmitReady = true;

    var pendingForms = window.pslAjaxPendingForms;
    if (!pendingForms) {
        pendingForms = new WeakSet();
        window.pslAjaxPendingForms = pendingForms;
    }

    var pendingRequestKeys = window.pslAjaxPendingRequestKeys;
    if (!pendingRequestKeys) {
        pendingRequestKeys = new Set();
        window.pslAjaxPendingRequestKeys = pendingRequestKeys;
    }

    var lastClickedSubmitButton = null;

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[type="submit"]');
        if (btn) {
            lastClickedSubmitButton = btn;
        }
    }, true);

    function showToast(type, message) {
        if (typeof toastr !== 'undefined' && message) {
            toastr[type] ? toastr[type](message) : toastr.info(message);
        }
    }

    function closeModal(button) {
        var modalElement = button && button.closest('.modal');
        if (!modalElement || !window.bootstrap) return;

        var modal = bootstrap.Modal.getInstance(modalElement);
        if (modal) modal.hide();
    }

    function resolveAction(form) {
        var rawAction = (form.getAttribute('action') || '').trim();

        // action="" resolves to the current page URL in the browser.
        // Reject it before a DELETE/PUT mutation can hit the wrong route.
        if (!rawAction) return null;

        try {
            return new URL(rawAction, window.location.href).href;
        } catch (error) {
            return null;
        }
    }

    function resolveRequestMethod(form) {
        var methodOverride = form.querySelector('input[name="_method"]');

        if (methodOverride && methodOverride.value) {
            return methodOverride.value.toUpperCase();
        }

        return (form.method || 'POST').toUpperCase();
    }

    function buildRequestKey(form, action) {
        return resolveRequestMethod(form) + ' ' + action;
    }

    function navigateTo(destination) {
        var target;

        try {
            target = new URL(destination, window.location.href);
        } catch (error) {
            window.location.assign(destination);
            return;
        }

        // A redirect to the exact current URL/hash must refresh the DOM.
        if (target.href === window.location.href) {
            window.location.reload();
            return;
        }

        window.location.assign(target.href);
    }

    function handleAjaxSubmit(event) {
        var form = event.target;

        if (!form.matches('[data-ajax-submit]')) return;

        // This capture-phase handler is the one owner of AJAX forms.
        // Prevent native submission and any second submit handler from
        // sending the same mutation again.
        event.preventDefault();
        event.stopImmediatePropagation();

        if (
            pendingForms.has(form) ||
            form.dataset.ajaxSubmitting === 'true'
        ) {
            return;
        }

        var action = resolveAction(form);

        if (!action) {
            showToast(
                'error',
                'Unable to determine where to send this request. Please refresh and try again.'
            );
            return;
        }

        var requestKey = buildRequestKey(form, action);

        // Endpoint-level lock protects against two forms/listeners attempting
        // the same mutation concurrently. This is especially important for
        // DELETE, where request #2 would route-bind a record already deleted
        // by request #1 and return 404.
        if (pendingRequestKeys.has(requestKey)) {
            return;
        }

        var clickedButton = (
            lastClickedSubmitButton &&
            lastClickedSubmitButton.form === form
        ) ? lastClickedSubmitButton : null;

        var submitButton = event.submitter
            || clickedButton
            || form.querySelector('[type="submit"]');

        lastClickedSubmitButton = null;

        var originalText = submitButton ? submitButton.textContent : null;
        var originalDisabled = submitButton ? submitButton.disabled : false;

        function restoreButton() {
            if (!submitButton || originalText === null) return;

            submitButton.disabled = originalDisabled;
            submitButton.removeAttribute('aria-busy');
            submitButton.textContent = originalText;
        }

        function finish() {
            pendingForms.delete(form);
            pendingRequestKeys.delete(requestKey);
            form.dataset.ajaxSubmitting = 'false';
            form.dataset.isSubmitting = 'false';
            restoreButton();
        }

        // Claim synchronously before fetch starts.
        pendingForms.add(form);
        pendingRequestKeys.add(requestKey);
        form.dataset.ajaxSubmitting = 'true';
        form.dataset.isSubmitting = 'true';

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            submitButton.textContent = submitButton.dataset.processingText || 'Processing...';
        }

        fetch(action, {
            method: 'POST',
            headers: {
                'Accept': 'application/json'
            },
            body: new FormData(form)
        })
            .then(function (response) {
                return response.json()
                    .catch(function () {
                        return {};
                    })
                    .then(function (payload) {
                        return {
                            ok: response.ok,
                            payload: payload
                        };
                    });
            })
            .then(function (result) {
                if (!result.ok) {
                    var errors = result.payload && result.payload.errors;

                    var errorMessage = errors
                        ? (
                            Object.keys(errors)
                                .map(function (key) {
                                    return errors[key];
                                })
                                .flat()[0] ||
                            'Validation failed.'
                        )
                        : (
                            (result.payload && result.payload.message) ||
                            'Something went wrong. Please try again.'
                        );

                    showToast('error', errorMessage);
                    finish();
                    return;
                }

                var payload = result.payload || {};
                var status = payload.status || 'success';

                if (status === 'success') {
                    showToast('success', payload.message || 'Done.');
                    closeModal(submitButton);

                    if (payload.redirect) {
                        setTimeout(function () {
                            navigateTo(payload.redirect);
                        }, 600);
                        return;
                    }

                    if (form.hasAttribute('data-ajax-no-reload')) {
                        finish();
                        return;
                    }

                    setTimeout(function () {
                        window.location.reload();
                    }, 800);
                    return;
                }

                if (status === 'ignored') {
                    showToast('info', payload.message || 'Nothing to do.');
                    closeModal(submitButton);
                    finish();
                    return;
                }

                showToast(
                    'error',
                    payload.message || 'Something went wrong. Please try again.'
                );
                finish();
            })
            .catch(function () {
                showToast('error', 'Something went wrong. Please try again.');
                finish();
            });
    }

    // Capture phase makes ajax-submit.js the single owner before ordinary
    // bubbling submit handlers or native form navigation can run.
    document.addEventListener('submit', handleAjaxSubmit, true);
})();