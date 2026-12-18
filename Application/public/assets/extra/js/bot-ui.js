/**
 * Bot UI Copy Handler
 * Handles copy-to-clipboard functionality for bot webhook URLs and sample payloads
 */
document.addEventListener('DOMContentLoaded', function () {
    if (window.pslBotCopyHandlerReady) {
        return;
    }

    window.pslBotCopyHandlerReady = true;

    async function copyText(value) {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
            return;
        }

        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.setAttribute('readonly', 'readonly');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        textarea.style.pointerEvents = 'none';
        textarea.style.left = '-9999px';
        textarea.style.top = '0';

        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        textarea.setSelectionRange(0, textarea.value.length);

        const successful = document.execCommand('copy');
        document.body.removeChild(textarea);

        if (!successful) {
            throw new Error('Copy command failed');
        }
    }

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-copy-target], [data-template-copy-target], .bot-copy');

        if (!button) {
            return;
        }

        if (button.matches('[data-exchange-api-whitelist-copy="true"]')) {
            return;
        }

        const targetId = button.dataset.copyTarget || button.dataset.templateCopyTarget;
        if (!targetId) {
            return;
        }

        const field = document.getElementById(targetId);
        if (!field) {
            return;
        }

        const value = Object.prototype.hasOwnProperty.call(field.dataset || {}, 'rawTemplateValue')
            ? (field.dataset.rawTemplateValue || '')
            : (field.value || field.textContent || '');

        try {
            await copyText(value);

            const originalText = button.textContent;
            button.textContent = 'Copied';
            button.disabled = true;

            window.setTimeout(function () {
                button.textContent = originalText;
                button.disabled = false;
            }, 1200);

            if (typeof toastr !== 'undefined') {
                toastr.success('Copied to clipboard.');
            }
        } catch (error) {
            if (typeof toastr !== 'undefined') {
                toastr.error('Copy failed. Select the text and copy it manually.');
            }
        }
    });
});
