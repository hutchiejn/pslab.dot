(function($) {
    "use strict";

    document.querySelectorAll('[data-year]').forEach(function(el) {
        el.textContent = new Date().getFullYear();
    });

    let inputNumeric = document.querySelectorAll('.input-numeric');
    if (inputNumeric) {
        inputNumeric.forEach((el) => {
            el.oninput = () => {
                el.value = el.value.replace(/[^0-9]/g, '').substr(0, 6);
            };
        });
    }

    let clipboardBtn = document.querySelectorAll(".btn-copy");
    if (clipboardBtn) {
        clipboardBtn.forEach((el) => {
            let clipboard = new ClipboardJS(el);
            clipboard.on("success", () => {
                toastr.success(getConfig.copiedToClipboardSuccess);
            });
        });
    }

    let actionConfirm = $('.action-confirm');
    if (actionConfirm.length) {
        actionConfirm.off('click');
        actionConfirm.on('click.actionConfirm', function(e) {
            if (!confirm(getConfig.actionConfirm)) {
                e.preventDefault();
                return;
            }

            const eventName = this.getAttribute('data-meta-pixel-event');
            const payload = this.getAttribute('data-meta-pixel-payload');

            if (!eventName || typeof window.trackMetaPixelEvent !== 'function') {
                return;
            }

            try {
                window.trackMetaPixelEvent(eventName, payload ? JSON.parse(payload) : {});
            } catch (error) {
                window.trackMetaPixelEvent(eventName, {});
            }
        });
    }

    var dropdown = document.querySelectorAll('[data-dropdown]');
    if (dropdown) {
        dropdown.forEach(function(el) {
            window.addEventListener("click", function(e) {
                if (el.contains(e.target)) {
                    el.classList.toggle("active");
                    setTimeout(function() {
                        el.classList.toggle("animated");
                    }, 10);
                } else {
                    el.classList.remove("active");
                    el.classList.remove("animated");
                }
            });
        });
    }

    async function refreshAuthFormCsrfToken() {
        const response = await fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache',
                'Pragma': 'no-cache',
            },
            cache: 'no-store',
        });

        if (!response.ok) {
            throw new Error(`Failed to refresh CSRF token (${response.status})`);
        }

        const html = await response.text();
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');

        return doc.querySelector('input[name="_token"]')?.value
            || doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || null;
    }

    const authForms = document.querySelectorAll('form[method="POST"], form[method="post"]');
    if (authForms.length) {
        authForms.forEach((form) => {
            if (form.dataset.skipAuthCsrfRefresh === '1') {
                return;
            }

            const csrfInput = form.querySelector('input[name="_token"]');
            if (!csrfInput) {
                return;
            }

            form.addEventListener('submit', async function(event) {
                if (form.dataset.authCsrfReady === '1') {
                    delete form.dataset.authCsrfReady;
                    return;
                }

                event.preventDefault();

                if (form.dataset.authCsrfRefreshing === '1') {
                    return;
                }

                form.dataset.authCsrfRefreshing = '1';

                try {
                    const freshToken = await refreshAuthFormCsrfToken();
                    if (freshToken) {
                        csrfInput.value = freshToken;

                        const metaToken = document.querySelector('meta[name="csrf-token"]');
                        if (metaToken) {
                            metaToken.setAttribute('content', freshToken);
                        }
                    }
                } catch (error) {
                    console.error('Failed to refresh auth form CSRF token:', error);
                } finally {
                    delete form.dataset.authCsrfRefreshing;
                }

                form.dataset.authCsrfReady = '1';
                HTMLFormElement.prototype.submit.call(form);
            });
        });
    }

})(jQuery);
