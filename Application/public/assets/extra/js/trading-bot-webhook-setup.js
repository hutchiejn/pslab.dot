document.addEventListener('DOMContentLoaded', function () {
    if (window.pslTradingBotWebhookSetupReady) {
        return;
    }

    window.pslTradingBotWebhookSetupReady = true;

    function revealLinkedPanel() {
        const panel = document.getElementById(window.location.hash.slice(1));
        if (!panel || !panel.closest('.bot-sidebar-stack')) return;
        for (let element = panel; element; element = element.parentElement) {
            if (element.tagName === 'DETAILS') element.open = true;
        }
    }
    window.addEventListener('hashchange', revealLinkedPanel);
    revealLinkedPanel();

    function getField(id) {
        return id ? document.getElementById(id) : null;
    }

    function maskTemplateValue(value) {
        return String(value || '').replace(/[^\r\n]/g, '*');
    }

    function setTemplateFieldValue(field, rawValue) {
        if (!field) {
            return;
        }

        field.dataset.rawTemplateValue = String(rawValue || '');
        const isRevealed = field.dataset.templateRevealed === 'true';
        field.value = isRevealed ? field.dataset.rawTemplateValue : maskTemplateValue(field.dataset.rawTemplateValue);
    }

    function setToggleButtonState(button, isRevealed) {
        if (!button) {
            return;
        }

        const icon = button.querySelector('[data-template-toggle-icon]');
        const label = button.querySelector('[data-template-toggle-label]');

        if (icon) {
            icon.className = isRevealed ? 'fas fa-eye-slash me-1' : 'fas fa-eye me-1';
        }

        if (label) {
            label.textContent = isRevealed ? 'Hide' : 'Show';
        }

        button.title = isRevealed ? 'Hide template' : 'Show template';
        button.setAttribute('aria-pressed', isRevealed ? 'true' : 'false');
    }

    function buildPayload(direction, mode, sampleSymbol, webhookId) {
        const isShort = direction === 'short';
        const actionLabel = (isShort ? 'Short' : 'Long') + ' ' + (mode === 'open'
            ? 'Entry'
            : (mode === 'close_only' ? 'Exit Only' : 'Exit'));
        const timestamp = new Date();
        return JSON.stringify({
            alert_id: 'manual-' + direction + '-' + (mode === 'open'
                ? 'entry'
                : (mode === 'close_only' ? 'close-only' : 'close')),
            timestamp: timestamp.toISOString(),
            symbol: sampleSymbol,
            message: 'Action: ' + actionLabel,
            side: mode === 'open'
                ? (isShort ? 'sell' : 'buy')
                : (isShort ? 'buy' : 'sell'),
            webhook_id: webhookId,
        }, null, 2);
    }

    function initializeWebhookSetup(root) {
        if (!root || root.dataset.webhookSetupInitialized === 'true') {
            return;
        }

        root.dataset.webhookSetupInitialized = 'true';

        const openField = getField(root.dataset.manualOpenFieldId);
        const closeField = getField(root.dataset.manualCloseFieldId);
        const reversalStopField = getField(root.dataset.manualReversalStopFieldId);
        const nativeField = getField(root.dataset.nativeTemplateFieldId);
        const nativeSignalField = getField(root.dataset.nativeSignalFieldId);
        const directionField = getField(root.dataset.manualDirectionFieldId);
        const directionHelp = getField(root.dataset.manualDirectionHelpId);
        const sampleSymbol = root.dataset.sampleSymbol || '';
        const webhookId = root.dataset.webhookId || '';
        const isSpotBot = root.dataset.isSpotBot === 'true';
        const canBuildManualPayloads = !!(openField && closeField);
        const maskTargets = [
            getField(root.dataset.tradingTemplateFieldId),
            getField(root.dataset.adaptiveTemplateFieldId),
            nativeField,
            openField,
            closeField,
            reversalStopField,
            ...root.querySelectorAll('[data-webhook-quick-template]'),
        ].filter(Boolean);

        maskTargets.forEach(function (field) {
            field.dataset.templateRevealed = 'false';
            setTemplateFieldValue(field, field.value);
        });

        root.querySelectorAll('[data-template-toggle-target]').forEach(function (button) {
            setToggleButtonState(button, false);

            button.addEventListener('click', function () {
                const target = getField(this.dataset.templateToggleTarget);
                if (!target) {
                    return;
                }

                const isRevealed = target.dataset.templateRevealed === 'true';
                target.dataset.templateRevealed = isRevealed ? 'false' : 'true';
                setTemplateFieldValue(target, target.dataset.rawTemplateValue || '');
                setToggleButtonState(this, !isRevealed);
            });
        });

        function updateNativeTemplate() {
            if (!nativeField || !nativeSignalField) {
                return;
            }

            const selection = nativeSignalField.value.split('|');
            const payload = JSON.parse(nativeField.dataset.rawTemplateValue || nativeField.value || '{}');
            payload.alert_id = 'native-' + selection[0].replace('_', '-') + '-' + selection[1] + '-{{timenow}}';
            payload.action = selection[0];
            payload.position_type = selection[1];
            setTemplateFieldValue(nativeField, JSON.stringify(payload, null, 2));
        }

        updateNativeTemplate();
        if (nativeSignalField) {
            nativeSignalField.addEventListener('change', updateNativeTemplate);
        }

        if (!canBuildManualPayloads) {
            return;
        }

        function updateTemplates(direction) {
            setTemplateFieldValue(openField, buildPayload(direction, 'open', sampleSymbol, webhookId));
            setTemplateFieldValue(closeField, buildPayload(direction, 'close', sampleSymbol, webhookId));
            if (reversalStopField) {
                setTemplateFieldValue(reversalStopField, buildPayload(direction, 'close_only', sampleSymbol, webhookId));
            }

            if (directionHelp) {
                directionHelp.textContent = direction === 'short'
                    ? 'Short test payloads use sell to open and buy to close. Keep timestamp fresh per send so duplicate protection treats each event as new.'
                    : 'Long test payloads use buy to open and sell to close. Keep timestamp fresh per send so duplicate protection treats each event as new.';
            }
        }

        function refreshManualTemplateForCopy(targetId) {
            const direction = isSpotBot ? 'long' : (directionField ? directionField.value : 'long');

            if (targetId === root.dataset.manualOpenFieldId) {
                setTemplateFieldValue(openField, buildPayload(direction, 'open', sampleSymbol, webhookId));
            } else if (targetId === root.dataset.manualCloseFieldId) {
                setTemplateFieldValue(closeField, buildPayload(direction, 'close', sampleSymbol, webhookId));
            } else if (targetId === root.dataset.manualReversalStopFieldId && reversalStopField) {
                setTemplateFieldValue(reversalStopField, buildPayload(direction, 'close_only', sampleSymbol, webhookId));
            }
        }

        root.addEventListener('click', function (event) {
            const button = event.target.closest('[data-copy-target], [data-template-copy-target], .bot-copy');

            if (!button || !root.contains(button)) {
                return;
            }

            refreshManualTemplateForCopy(button.dataset.copyTarget || button.dataset.templateCopyTarget || '');
        }, true);

        if (isSpotBot) {
            updateTemplates('long');
            return;
        }

        updateTemplates(directionField ? directionField.value : 'long');

        if (directionField) {
            directionField.addEventListener('change', function () {
                updateTemplates(this.value);
            });
        }
    }

    document.querySelectorAll('[data-bot-webhook-setup]').forEach(initializeWebhookSetup);
});
