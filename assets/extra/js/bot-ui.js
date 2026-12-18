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
        textarea.style.top = '0';
        textarea.style.right = '0';
        textarea.style.width = '2em';
        textarea.style.height = '2em';
        textarea.style.padding = '0';
        textarea.style.border = 'none';
        textarea.style.outline = 'none';
        textarea.style.boxShadow = 'none';
        textarea.style.background = 'transparent';
        textarea.style.overflow = 'hidden';
        textarea.style.whiteSpace = 'nowrap';
        textarea.style.clip = 'rect(0, 0, 0, 0)';
        textarea.style.clipPath = 'inset(50%)';
        textarea.style.userSelect = 'text';
        textarea.style.webkitUserSelect = 'text';

        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        textarea.setSelectionRange(0, textarea.value.length);

        let successful = false;
        try {
            successful = document.execCommand('copy');
        } catch (error) {
            successful = false;
        }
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
