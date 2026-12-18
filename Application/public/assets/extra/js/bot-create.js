import { richSelectPortal, resetRichSelectMenuPlacement, positionRichSelectMenu, positionOpenRichSelectMenus } from './rich-select-portal.js';

function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
        return;
    }

    callback();
}

function initBotCreateWizard() {
    const form = document.getElementById('botWizardForm');

    if (!form || window.pslBotCreateWizardReady) {
        return;
    }

    window.pslBotCreateWizardReady = true;

    const links = document.querySelectorAll('.bot-step-link');
    const panels = document.querySelectorAll('.bot-step-panel');
    const prev = document.getElementById('botPrevStep');
    const next = document.getElementById('botNextStep');
    const submit = document.getElementById('botSubmit');
    const progress = document.getElementById('botProgressBar');
    const stepTitle = document.getElementById('botStepTitle');
    const stepSubtitle = document.getElementById('botStepSubtitle');
    const stepCounter = document.getElementById('botStepCounter');
    const exposurePreview = document.getElementById('botExposurePreview');
    const accountSelect = document.querySelector('[name="exchange_api_key_id"]');
    const targetPicker = document.querySelector('[data-execution-target-picker]');
    const targetCheckboxes = targetPicker ? Array.from(targetPicker.querySelectorAll('input[type="checkbox"]')) : [];
    const targetCount = targetPicker?.querySelector('[data-execution-target-count]');
    const maxTargets = Number(targetPicker?.dataset.maxTargets || 1);
    const targetInvestmentCards = Array.from(document.querySelectorAll('[data-target-investment-card]'));
    const symbolSelect = document.querySelector('[name="symbol"]');

    function syncTargetInvestmentCards() {
        const primaryId = String(accountSelect?.value || '');
        const selectedIds = new Set([primaryId]);
        targetCheckboxes.forEach(function (checkbox) {
            if (checkbox.checked) {
                selectedIds.add(String(checkbox.value));
            }
        });

        targetInvestmentCards.forEach(function (card) {
            const selected = isEditMode
                ? card.dataset.configured === 'true'
                : selectedIds.has(String(card.dataset.accountId));
            card.hidden = !selected;
            card.querySelectorAll('[name^="execution_target_configs["]').forEach(function (field) {
                field.disabled = !selected;
            });

            const type = card.querySelector('[data-target-investment-type]');
            const compounding = card.querySelector('[data-target-compounding]');
            const percentage = card.querySelector('[data-target-compounding-percentage]');
            const compoundingMode = type?.value === 'Compounding';
            if (compounding) {
                compounding.hidden = !compoundingMode;
            }
            if (percentage && selected) {
                percentage.required = compoundingMode;
                if (compoundingMode && percentage.value === '') {
                    percentage.value = '100';
                } else if (!compoundingMode) {
                    percentage.value = '0';
                }
            }
            const entryNotional = card.querySelector('[data-target-entry-notional]');
            if (entryNotional) {
                const initial = Number.parseFloat(card.querySelector('[data-target-investment-value]')?.value || '');
                const multiplier = card.dataset.marketKind === 'spot'
                    ? 1
                    : Number.parseFloat(card.querySelector('[data-target-leverage-input]')?.value || '');
                const valid = Number.isFinite(initial) && initial >= 1 && Number.isFinite(multiplier) && multiplier >= 1;
                entryNotional.textContent = valid ? `${formatMoney(initial * multiplier)} USDT` : 'Enter valid amount and leverage';
            }
        });

        const primaryCard = targetInvestmentCards.find(function (card) {
            return String(card.dataset.accountId) === primaryId;
        });
        if (!primaryCard) {
            return;
        }

        const type = primaryCard.querySelector('[data-target-investment-type]')?.value || 'Fixed';
        const investment = Number.parseFloat(primaryCard.querySelector('[data-target-investment-value]')?.value || '0');
        const leverage = primaryCard.dataset.marketKind === 'spot'
            ? 1
            : Number.parseInt(primaryCard.querySelector('[data-target-leverage-input]')?.value || '1', 10);
        const percentage = primaryCard.querySelector('[data-target-compounding-percentage]')?.value || '0';
        const legacyType = document.querySelector('[name="investment_type"]');
        const legacyInvestment = document.querySelector('[name="investment_value"]');

        if (legacyType) legacyType.value = type;
        if (legacyInvestment) legacyInvestment.value = Number.isFinite(investment) ? String(investment) : '';
        if (compoundingPercentageInput) compoundingPercentageInput.value = percentage;
        if (leverageInput) leverageInput.value = Number.isFinite(leverage) ? String(leverage) : '1';
        if (orderSizeInput) {
            const exposure = investment * (Number.isFinite(leverage) ? leverage : 1);
            orderSizeInput.value = Number.isFinite(exposure) ? exposure.toFixed(2) : '';
        }
    }

    function refreshExecutionTargetCompatibility() {
        if (!targetPicker || !accountSelect) {
            return;
        }

        const primaryId = String(accountSelect.value || '');
        const primaryOption = primaryId ? accountSelect.selectedOptions[0] : null;
        const firstSelected = targetCheckboxes.find(function (checkbox) {
            return checkbox.checked && String(checkbox.value) !== primaryId;
        });
        const selectedMarket = primaryOption?.dataset.marketType || firstSelected?.dataset.marketType || '';
        const selectedEnvironment = primaryOption?.dataset.environment || firstSelected?.dataset.environment || '';

        targetCheckboxes.forEach(function (checkbox) {
            const primary = primaryId !== '' && String(checkbox.value) === primaryId;
            const incompatibleMarket = selectedMarket !== '' && checkbox.dataset.marketType !== selectedMarket;
            const incompatibleEnvironment = selectedEnvironment !== '' && checkbox.dataset.environment !== selectedEnvironment;
            if (primary || incompatibleMarket || incompatibleEnvironment) {
                checkbox.checked = false;
            }
        });

        const checked = targetCheckboxes.filter(function (checkbox) { return checkbox.checked; });
        const selectedCount = (primaryId ? 1 : 0) + checked.length;
        targetCheckboxes.forEach(function (checkbox) {
            const primary = primaryId !== '' && String(checkbox.value) === primaryId;
            const incompatibleMarket = selectedMarket !== '' && checkbox.dataset.marketType !== selectedMarket;
            const incompatibleEnvironment = selectedEnvironment !== '' && checkbox.dataset.environment !== selectedEnvironment;
            const limitReached = !checkbox.checked && selectedCount >= maxTargets;
            const reason = checkbox.closest('.bot-choice')?.querySelector('[data-execution-target-reason]');

            checkbox.disabled = primary || incompatibleMarket || incompatibleEnvironment || limitReached;
            if (reason) {
                reason.textContent = primary
                    ? 'Already selected as your first account'
                    : (incompatibleMarket
                        ? 'Incompatible market type'
                        : (incompatibleEnvironment
                            ? 'Incompatible environment'
                            : (limitReached ? 'Plan exchange limit reached' : '')));
                reason.hidden = reason.textContent === '';
            }
        });

        if (targetCount) {
            targetCount.textContent = String(selectedCount);
        }

        syncTargetInvestmentCards();
    }

    targetCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', refreshExecutionTargetCompatibility);
    });
    const leverageSection = document.getElementById('leverageSection');
    const leverageInput = document.getElementById('leverageInput');
    const marginModeSection = document.getElementById('marginModeSection');
    const marginModeInput = document.getElementById('marginModeInput');
    const marginModeHelp = document.getElementById('marginModeHelp');
    const marketRequirementsTitle = document.getElementById('marketRequirementsTitle');
    const marketRequirementsText = document.getElementById('marketRequirementsText');
    const botTypeHelp = document.getElementById('botTypeHelp');
    const exposureHelp = document.getElementById('botExposureHelp');
    const investmentValueLabel = document.getElementById('investmentValueLabel');
    const investmentValueHelp = document.getElementById('investmentValueHelp');
    const compoundingPercentageSection = document.getElementById('compoundingPercentageSection');
    const compoundingPercentageInput = document.getElementById('compoundingPercentageInput');
    const compoundingPercentageHelp = document.getElementById('compoundingPercentageHelp');
    const leverageHelp = document.getElementById('leverageHelp');
    const orderSizeLabel = document.getElementById('orderSizeLabel');
    const orderSizeInput = document.getElementById('orderSizeInput');
    const orderSizeHelp = document.getElementById('orderSizeHelp');
    const symbolAvailabilityHelp = document.getElementById('symbolAvailabilityHelp');
    const checklist = document.getElementById('botChecklist');
    const openAlertExamples = document.getElementById('openAlertExamples');
    const closeAlertExamples = document.getElementById('closeAlertExamples');
    const scaleInSection = document.getElementById('scaleInSection');
    const scaleInEnabled = document.getElementById('scaleInEnabled');
    const scaleInConfig = document.getElementById('scaleInConfig');
    const scaleInDescription = document.getElementById('scaleInDescription');
    const scaleInMode = document.getElementById('scaleInMode');
    const scaleInModeLabel = document.getElementById('scaleInModeLabel');
    const scaleInValue = document.getElementById('scaleInValue');
    const scaleInValueLabel = document.getElementById('scaleInValueLabel');
    const scaleInValueHelp = document.getElementById('scaleInValueHelp');
    const maxScaleIns = document.getElementById('maxScaleIns');
    const maxPositionMargin = document.getElementById('maxPositionMargin');
    const maxPositionMarginAuto = document.getElementById('maxPositionMarginAuto');
    const maxPositionMarginHelp = document.getElementById('maxPositionMarginHelp');
    const maxPositionMarginLabel = document.getElementById('maxPositionMarginLabel');
    const scaleInDistance = document.getElementById('scaleInDistance');
    const scaleInCooldown = document.getElementById('scaleInCooldown');
    const submitProcessingText = submit?.dataset.processingText || 'Processing...';
    const isEditMode = form.dataset.botIsEdit === 'true';
    const selectedSymbolFallback = form.dataset.selectedSymbol || 'BTCUSDT';
    const selectedMarginModeFallback = form.dataset.selectedMarginMode || '';
    const sampleWebhookId = form.dataset.sampleWebhookId || '{WEBHOOK_ID}';
    const maxFixedInvestment = Number.parseFloat(form.dataset.maxFixedInvestment || '0');
    const adminMaxFixedInvestment = Number.parseFloat(form.dataset.adminMaxFixedInvestment || String(maxFixedInvestment || 0));
    const rawPlanMaxFixedInvestment = String(form.dataset.planMaxFixedInvestment || '').trim();
    const planMaxFixedInvestment = rawPlanMaxFixedInvestment === ''
        ? null
        : Number.parseFloat(rawPlanMaxFixedInvestment);
    const marginModeEditable = form.dataset.marginModeEditable !== 'false';
    const marginModeLockedMessage = form.dataset.marginModeLockedMessage || '';
    const maxLeverage = Number.parseInt(form.dataset.maxLeverage || '1', 10);
    let currentStep = 0;
    let allSymbols = [];
    let richSelects = [];
    const scaleInPriceBufferPercent = 2;

    function normalizeSearchQuery(value) {
        return String(value || '').trim().toLowerCase();
    }

    function buildManualTestPayload(direction, mode, sampleSymbol) {
        const isShort = direction === 'short';
        const actionLabel = (isShort ? 'Short' : 'Long') + ' ' + (mode === 'open' ? 'Entry' : 'Exit');
        const timestamp = new Date();
        return JSON.stringify({
            alert_id: 'manual-' + direction + '-' + (mode === 'open' ? 'entry' : 'close'),
            timestamp: timestamp.toISOString(),
            symbol: sampleSymbol,
            message: 'Action: ' + actionLabel,
            side: mode === 'open'
                ? (isShort ? 'sell' : 'buy')
                : (isShort ? 'buy' : 'sell'),
            webhook_id: sampleWebhookId,
        }, null, 2);
    }

    const marketConfigs = {
        futures: {
            label: 'Futures',
            requirementsTitle: 'Futures requirements',
            requirementsText: 'Supports long and short execution with leverage. Reversal behavior is available only when the bot type is set to Reversal.',
            botTypeHelp: 'Futures bots can use Oneway or Reversal. Oneway follows entry/exit alerts. Reversal auto-flips to the opposite side after a close alert and cooldown.',
            investmentLabel: 'Initial Margin',
            investmentHelp: null,
            leverageHelp: `Max leverage: ${maxLeverage}x. Trade exposure is calculated from margin multiplied by leverage.`,
            exposureLabel: 'Margin',
            exposurePreview: function (investment) {
                return `Margin per trade: ${formatMoney(investment)} USDT`;
            },
            exposureHelp: 'The system calculates trade exposure from margin multiplied by leverage.',
            checklist: function (symbol, isEdit) {
                return [
                    'Use a TradingView plan that supports webhooks.',
                    'In Strategy Properties, set the order size to 100 and choose % of equity.',
                    isEdit
                        ? 'Create the alert, paste the real webhook URL, then use the sample open and close alert JSON below.'
                        : 'Save the bot first to generate its private webhook URL, then open Edit Bot to copy the real webhook URL and sample alert JSON.',
                    'Keep a stable alert_id and send a fresh timestamp for every trigger.',
                    `Use TradingView messages for long entry, short entry, and the matching exits. Symbols like BINANCE:${symbol}.P are normalized to the exchange symbol.`,
                ];
            },
            openExamples: function (symbol) {
                return [
                    buildManualTestPayload('short', 'open', `${symbol}.P`),
                    buildManualTestPayload('long', 'open', `${symbol}.P`),
                ];
            },
            closeExamples: function (symbol) {
                return [
                    buildManualTestPayload('short', 'close', `${symbol}.P`),
                    buildManualTestPayload('long', 'close', `${symbol}.P`),
                ];
            },
        },
        spot: {
            label: 'Spot',
            requirementsTitle: 'Spot requirements',
            requirementsText: 'Uses spot balances, not futures positions. Buy opens the trade, sell closes it, leverage stays at 1x, and short or reversal features are not supported in this app.',
            botTypeHelp: 'Spot bots are long-only in this app. Oneway is required because Binance Spot does not support native futures-style short/reversal execution here.',
            investmentLabel: 'Quote Spend',
            investmentHelp: null,
            leverageHelp: 'Spot bots always use 1x sizing. No futures leverage is applied.',
            exposureLabel: 'Margin',
            exposurePreview: function (investment) {
                return `Quote spend per entry: ${formatMoney(investment)} USDT`;
            },
            exposureHelp: 'Spot entries spend your quote balance directly. Verification happens from balances and order history, not a futures position screen.',
            checklist: function (symbol, isEdit) {
                return [
                    'Use a TradingView plan that supports webhooks.',
                    'Configure the strategy to emit long-entry and long-exit alerts only for this bot.',
                    isEdit
                        ? 'Create the alert, paste the real webhook URL, then use the sample open and close alert JSON below.'
                        : 'Save the bot first to generate its private webhook URL, then open Edit Bot to copy the real webhook URL and sample alert JSON.',
                    'Keep a stable alert_id and send a fresh timestamp for every trigger.',
                    `Use symbols like BINANCE:${symbol}. The bot also strips a trailing .P if your script includes it, but Spot should normally send the regular symbol.`,
                ];
            },
            openExamples: function (symbol) {
                return [
                    buildManualTestPayload('long', 'open', symbol),
                ];
            },
            closeExamples: function (symbol) {
                return [
                    buildManualTestPayload('long', 'close', symbol),
                ];
            },
        },
    };

    function formatLimitAmount(amount) {
        if (!Number.isFinite(amount)) {
            return '--';
        }

        return amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function buildInvestmentHelp(isSpotMarket) {
        const unitText = isSpotMarket
            ? 'This is the quote amount spent on each entry order.'
            : 'This is the margin allocated before leverage is applied.';

        if (Number.isFinite(planMaxFixedInvestment) && planMaxFixedInvestment !== null) {
            return `Plan max: ${formatLimitAmount(planMaxFixedInvestment)} USDT. ${unitText}`;
        }

        return `Max: ${formatLimitAmount(adminMaxFixedInvestment)} USDT. ${unitText}`;
    }

    function ceilToCents(value) {
        if (!Number.isFinite(value)) {
            return null;
        }

        return Math.ceil((value - 0.000000001) * 100) / 100;
    }

    function syncMaxPositionMarginConstraint() {
        if (!maxPositionMargin) {
            return;
        }

        maxPositionMargin.setCustomValidity('');

        if (!scaleInEnabled?.checked) {
            maxPositionMargin.min = '0.01';
            if (maxPositionMarginAuto) {
                maxPositionMarginAuto.disabled = true;
                delete maxPositionMarginAuto.dataset.recommended;
            }

            if (maxPositionMarginHelp) {
                maxPositionMarginHelp.textContent = 'Set the hard cap for the total position basis after Scale-In.';
            }

            return;
        }

        const marketKind = selectedMarketKind();
        const isSpot = marketKind === 'spot';
        const initialBasis = Number.parseFloat(fieldValue('[name="investment_value"]', '0'));
        const rawValue = Number.parseFloat(scaleInValue?.value || '0');
        const scaleCount = Number.parseInt(maxScaleIns?.value || '0', 10);
        const mode = scaleInMode?.value || 'fixed';

        if (!(initialBasis > 0) || !(rawValue > 0) || !(scaleCount > 0)) {
            maxPositionMargin.min = '0.01';
            if (maxPositionMarginAuto) {
                maxPositionMarginAuto.disabled = true;
                delete maxPositionMarginAuto.dataset.recommended;
            }

            if (maxPositionMarginHelp) {
                maxPositionMarginHelp.textContent = isSpot
                    ? 'Enter the Initial Investment, Scale-In Percentage, and Maximum Scale-Ins to calculate a recommended investment cap.'
                    : 'Enter the Initial Margin, Scale-In Amount, and Maximum Scale-Ins to calculate a recommended hard cap.';
            }

            return;
        }

        const oneScaleAmount = isSpot
            ? initialBasis * (rawValue / 100)
            : (mode === 'percentage'
                ? initialBasis * (rawValue / 100)
                : (mode === 'multiplier' ? initialBasis * rawValue : rawValue));
        const minimumBasis = ceilToCents(initialBasis + oneScaleAmount);
        const recommendedBasis = isSpot
            ? ceilToCents(initialBasis * Math.pow(1 + (rawValue / 100), scaleCount))
            : ceilToCents(
                initialBasis
                + (oneScaleAmount * scaleCount)
                + (initialBasis * (scaleInPriceBufferPercent / 100))
            );

        if (!Number.isFinite(minimumBasis) || !Number.isFinite(recommendedBasis)) {
            return;
        }

        maxPositionMargin.min = minimumBasis.toFixed(2);
        if (maxPositionMarginAuto) {
            maxPositionMarginAuto.dataset.recommended = recommendedBasis.toFixed(2);
            maxPositionMarginAuto.disabled = false;
        }

        const hasMaximum = Number.isFinite(maxFixedInvestment) && maxFixedInvestment > 0;
        if (hasMaximum && minimumBasis > maxFixedInvestment + 0.00000001) {
            const message = isSpot
                ? `Spot Scale-In requires at least ${formatLimitAmount(minimumBasis)} USDT Maximum Position Investment, above your current ${formatLimitAmount(maxFixedInvestment)} USDT maximum. Reduce Initial Investment or the Scale-In percentage.`
                : `Scale-In requires at least ${formatLimitAmount(minimumBasis)} USDT, above your current ${formatLimitAmount(maxFixedInvestment)} USDT maximum. Reduce Initial Margin or the Scale-In amount.`;
            maxPositionMargin.setCustomValidity(message);

            if (maxPositionMarginHelp) {
                maxPositionMarginHelp.textContent = message;
            }

            if (maxPositionMarginAuto) {
                maxPositionMarginAuto.disabled = true;
            }

            return;
        }

        if (maxPositionMarginHelp) {
            const maximumText = hasMaximum
                ? ` Maximum allowed: ${formatLimitAmount(maxFixedInvestment)} USDT.`
                : '';
            const recommendationText = hasMaximum && recommendedBasis > maxFixedInvestment + 0.00000001
                ? ` Recommended ${formatLimitAmount(recommendedBasis)} USDT exceeds your current maximum.`
                : (isSpot
                    ? ` Recommended: ${formatLimitAmount(recommendedBasis)} USDT after ${scaleCount} proportional purchase${scaleCount === 1 ? '' : 's'}.`
                    : ` Recommended: ${formatLimitAmount(recommendedBasis)} USDT, including a ${scaleInPriceBufferPercent}% price buffer.`);
            maxPositionMarginHelp.textContent = `Minimum: ${formatLimitAmount(minimumBasis)} USDT.${recommendationText}${maximumText}`;
        }

        if (maxPositionMarginAuto && hasMaximum && recommendedBasis > maxFixedInvestment + 0.00000001) {
            maxPositionMarginAuto.disabled = true;
        }
    }

    function getSelectedAccountOption() {
        if (!accountSelect || accountSelect.selectedIndex < 0) {
            return null;
        }

        return accountSelect.options[accountSelect.selectedIndex];
    }

    function selectedMarketKind() {
        const selectedOption = getSelectedAccountOption();
        const explicitKind = selectedOption?.dataset.marketKind;

        if (explicitKind === 'spot' || explicitKind === 'futures') {
            return explicitKind;
        }

        const exchangeName = (selectedOption?.dataset.exchangeName || selectedOption?.text || '').toLowerCase();

        return exchangeName.includes('spot') ? 'spot' : 'futures';
    }

    function selectedMarketConfig() {
        return marketConfigs[selectedMarketKind()] || marketConfigs.futures;
    }

    function parseAllowedSymbols(rawValue) {
        return String(rawValue || '')
            .split(',')
            .map(function (symbol) {
                return symbol.trim().toUpperCase();
            })
            .filter(Boolean);
    }

    function selectedAccountAllowedSymbols() {
        const selectedOption = getSelectedAccountOption();

        return parseAllowedSymbols(selectedOption?.dataset.allowedSymbols || '');
    }

    function selectedAccountExchangeId() {
        const selectedOption = getSelectedAccountOption();
        return String(selectedOption?.dataset.exchangeId || '').trim();
    }

    function fieldValue(selector, fallback = '--') {
        const field = document.querySelector(selector);
        return field && field.value ? field.value : fallback;
    }

    function currentSymbolValue() {
        return fieldValue('[name="symbol"]', selectedSymbolFallback);
    }

    function renderChecklist(items) {
        if (!checklist) {
            return;
        }

        checklist.innerHTML = items.map(function (item) {
            return `<li>${item}</li>`;
        }).join('');
    }

    function setBotChoiceDisabled(value, disabled) {
        const input = document.querySelector(`input[name="bot_type"][value="${value}"]`);
        const card = document.querySelector(`[data-bot-choice="${value}"]`);
        const column = card ? card.closest('.col-md-6') : null;

        if (!input || !card) {
            return;
        }

        input.disabled = disabled;
        card.classList.toggle('opacity-50', disabled);
        card.classList.toggle('pe-none', disabled);
        card.setAttribute('aria-disabled', disabled ? 'true' : 'false');

        if (column) {
            column.classList.toggle('d-none', disabled);
        }
    }

    function syncSymbols() {
        if (!symbolSelect) {
            return;
        }

        if (allSymbols.length === 0) {
            allSymbols = Array.from(symbolSelect.options).map(function (option) {
                return {
                    text: option.text,
                    value: option.value,
                    logoUrl: option.dataset.logoUrl || '',
                    ranking: option.dataset.ranking || '',
                    name: option.dataset.name || option.text,
                    exchangeId: String(option.dataset.exchangeId || '').trim(),
                    exchangeIds: String(option.dataset.exchangeIds || '')
                        .split(',')
                        .map(function (id) { return String(id || '').trim(); })
                        .filter(Boolean),
                };
            });
        }

        if (symbolSelect.disabled || symbolSelect.getAttribute('aria-disabled') === 'true') {
            return;
        }

        const allowedSymbols = selectedAccountAllowedSymbols();
        const accountExchangeId = selectedAccountExchangeId();
        const exchangeScopedSymbols = allSymbols.filter(function (symbol) {
            if (accountExchangeId === '') {
                return true;
            }

            if (Array.isArray(symbol.exchangeIds) && symbol.exchangeIds.length > 0) {
                return symbol.exchangeIds.includes(accountExchangeId);
            }

            if (symbol.exchangeId !== '') {
                return symbol.exchangeId === accountExchangeId;
            }

            return true;
        });
        const accountScopedSymbols = exchangeScopedSymbols.length > 0 ? exchangeScopedSymbols : allSymbols;
        let availableSymbols = allowedSymbols.length === 0
            ? accountScopedSymbols
            : accountScopedSymbols.filter(function (symbol) {
                return allowedSymbols.includes(String(symbol.value || '').toUpperCase());
            });

        if (availableSymbols.length === 0 && allowedSymbols.length > 0) {
            availableSymbols = allSymbols.filter(function (symbol) {
                return allowedSymbols.includes(String(symbol.value || '').toUpperCase());
            });
        }

        if (availableSymbols.length === 0 && allowedSymbols.length > 0) {
            availableSymbols = allowedSymbols.map(function (symbol) {
                return {
                    text: symbol,
                    value: symbol,
                    logoUrl: '',
                    ranking: '',
                    name: symbol,
                    exchangeId: accountExchangeId,
                    exchangeIds: accountExchangeId === '' ? [] : [accountExchangeId],
                };
            });
        }

        const selectedValue = symbolSelect.value || selectedSymbolFallback;
        symbolSelect.innerHTML = '';

        if (availableSymbols.length === 0) {
            const emptyOption = document.createElement('option');
            emptyOption.text = 'No symbols available for this API key';
            emptyOption.value = '';
            emptyOption.disabled = true;
            emptyOption.selected = true;
            symbolSelect.appendChild(emptyOption);
            refreshRichSelect(symbolSelect);
            return;
        }

        const hasSelectedValue = availableSymbols.some(function (symbol) {
            return symbol.value === selectedValue;
        });

        availableSymbols.forEach(function (symbol, index) {
            const option = document.createElement('option');
            option.text = symbol.text;
            option.value = symbol.value;
            option.dataset.logoUrl = symbol.logoUrl || '';
            option.dataset.ranking = symbol.ranking || '';
            option.dataset.name = symbol.name || symbol.text;
            option.dataset.exchangeId = symbol.exchangeId || '';
            option.dataset.exchangeIds = Array.isArray(symbol.exchangeIds) ? symbol.exchangeIds.join(',') : '';

            if ((hasSelectedValue && symbol.value === selectedValue) || (!hasSelectedValue && index === 0)) {
                option.selected = true;
            }

            symbolSelect.appendChild(option);
        });

        refreshRichSelect(symbolSelect);
    }

    function optionInitial(option) {
        const label = (option?.dataset.name || option?.text || option?.value || '?').trim();
        return label.charAt(0).toUpperCase() || '?';
    }

    function richSelectOptionHtml(option, isSelected = false) {
        if (!option) {
            return '';
        }

        const logoUrl = option.dataset.logoUrl || '';
        const ranking = option.dataset.ranking || '';
        const market = option.dataset.marketLabel || '';
        const title = (option.text || option.value || '').trim();
        const isSymbolOption = option.parentElement?.name === 'symbol' || ranking !== '';
        const logoClass = isSymbolOption ? 'bot-select-logo bot-symbol-logo' : 'bot-select-logo';
        const sub = option.dataset.name && option.dataset.name !== option.value
            ? option.dataset.name
            : (market || (ranking ? `Rank #${ranking}` : ''));
        const logo = logoUrl
            ? `<img src="${logoUrl}" alt="" class="${logoClass}">`
            : `<span class="${logoClass} bot-select-logo-fallback">${optionInitial(option)}</span>`;
        const rank = ranking && !isSelected
            ? `<span class="bot-select-rank">#${ranking}</span>`
            : '';

        return `
            <span class="bot-select-option">
                ${logo}
                <span class="bot-select-copy">
                    <strong>${title}</strong>
                    ${sub ? `<small>${sub}</small>` : ''}
                </span>
                ${rank}
            </span>
        `;
    }

    function selectedRichSelectHtml(select) {
        const option = select?.selectedOptions?.[0];
        return option ? richSelectOptionHtml(option, true) : '<span class="bot-select-placeholder">Select option</span>';
    }

    function closeRichSelect(state) {
        state.wrapper.classList.remove('open');
        state.button.setAttribute('aria-expanded', 'false');
        resetRichSelectMenuPlacement(state);

        if (state.searchInput) {
            state.searchInput.value = '';
            state.query = '';
        }
    }

    function closeRichSelects(except = null) {
        richSelects.forEach(function (state) {
            if (state.wrapper !== except) {
                closeRichSelect(state);
            }
        });
    }

    function refreshRichSelect(select) {
        const state = richSelects.find(function (item) {
            return item.select === select;
        });

        if (!state) {
            return;
        }

        state.button.innerHTML = selectedRichSelectHtml(select);
        state.wrapper.classList.toggle('is-invalid', select.classList.contains('is-invalid'));
        state.items.innerHTML = '';

        const query = normalizeSearchQuery(state.query);
        const options = Array.from(select.options).filter(function (option) {
            if (option.disabled && !option.value) {
                return false;
            }

            if (query === '') {
                return true;
            }

            const searchable = [
                option.value,
                option.text,
                option.dataset.name || '',
                option.dataset.marketLabel || '',
                option.dataset.exchangeName || '',
            ].join(' ').toLowerCase();

            return searchable.includes(query);
        });

        state.empty.classList.toggle('d-none', options.length > 0);

        options.forEach(function (option, index) {
            if (option.disabled && !option.value) {
                return;
            }

            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'bot-select-menu-item';
            item.dataset.value = option.value;
            item.innerHTML = richSelectOptionHtml(option);
            item.classList.toggle('selected', option.selected);
            item.style.marginTop = '12px';
            item.addEventListener('click', function () {
                select.value = option.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                closeRichSelect(state);
            });
            state.items.appendChild(item);
        });

        positionRichSelectMenu(state);
    }

    function initRichSelects() {
        document.querySelectorAll('.bot-rich-select').forEach(function (select) {
            if (select.dataset.richSelectReady === 'true') {
                return;
            }

            select.dataset.richSelectReady = 'true';
            select.classList.add('bot-native-rich-select');

            const wrapper = document.createElement('div');
            wrapper.className = 'bot-rich-select-ui';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'bot-rich-select-button';
            button.setAttribute('aria-haspopup', 'listbox');
            button.setAttribute('aria-expanded', 'false');
            button.disabled = select.disabled;
            const list = document.createElement('div');
            list.className = 'bot-rich-select-menu';
            const searchWrap = document.createElement('div');
            searchWrap.className = 'bot-rich-select-search-wrap';
            const searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'form-control bot-rich-select-search-input';
            searchInput.placeholder = 'Search...';
            searchInput.setAttribute('aria-label', 'Search options');
            const items = document.createElement('div');
            items.className = 'bot-rich-select-items';
            const empty = document.createElement('div');
            empty.className = 'bot-select-empty d-none';
            empty.textContent = 'No matching results';
            searchWrap.appendChild(searchInput);
            list.appendChild(searchWrap);
            list.appendChild(items);
            list.appendChild(empty);

            select.parentNode.insertBefore(wrapper, select.nextSibling);
            wrapper.appendChild(button);
            wrapper.appendChild(list);

            const state = { select, wrapper, button, list, searchInput, items, empty, query: '' };
            richSelects.push(state);
            refreshRichSelect(select);

            button.addEventListener('click', function () {
                if (button.disabled || select.disabled) {
                    return;
                }

                const willOpen = !wrapper.classList.contains('open');
                closeRichSelects(wrapper);
                if (willOpen) {
                    wrapper.classList.add('open');
                    button.setAttribute('aria-expanded', 'true');
                    positionRichSelectMenu(state);
                } else {
                    closeRichSelect(state);
                }
                if (willOpen) {
                    window.setTimeout(function () {
                        searchInput.focus();
                        positionRichSelectMenu(state);
                    }, 0);
                }
            });

            select.addEventListener('change', function () {
                refreshRichSelect(select);
            });

            searchInput.addEventListener('input', function () {
                state.query = searchInput.value || '';
                refreshRichSelect(select);
            });

            searchInput.addEventListener('keydown', function (event) {
                event.stopPropagation();
                if (event.key === 'Escape') {
                    closeRichSelect(state);
                    button.focus();
                }
            });
        });
    }

    function applyMarketConstraints() {
        const marketKind = selectedMarketKind();
        const config = selectedMarketConfig();
        const symbol = currentSymbolValue();
        const allowedSymbols = selectedAccountAllowedSymbols();

        marketRequirementsTitle.textContent = config.requirementsTitle;
        marketRequirementsText.textContent = config.requirementsText;
        botTypeHelp.textContent = config.botTypeHelp;
        investmentValueLabel.textContent = config.investmentLabel;
        investmentValueHelp.textContent = buildInvestmentHelp(marketKind === 'spot');
        leverageHelp.textContent = config.leverageHelp;
        if (orderSizeLabel) {
            orderSizeLabel.textContent = config.orderSizeLabel || '';
        }
        if (orderSizeHelp) {
            orderSizeHelp.textContent = config.orderSizeHelp || '';
        }
        exposureHelp.textContent = config.exposureHelp;
        if (symbolAvailabilityHelp) {
            symbolAvailabilityHelp.textContent = allowedSymbols.length === 0
                ? 'This API key can trade any symbol enabled by admin settings.'
                : `This API key can only trade: ${allowedSymbols.join(', ')}.`;
        }
        renderChecklist(config.checklist(symbol, isEditMode));

        if (openAlertExamples) {
            openAlertExamples.value = config.openExamples(symbol).join('\n\n');
        }

        if (closeAlertExamples) {
            closeAlertExamples.value = config.closeExamples(symbol).join('\n\n');
        }

        if (marketKind === 'spot') {
            leverageSection.style.display = 'none';
            leverageInput.value = 1;
            leverageInput.removeAttribute('required');
            setBotChoiceDisabled('reversal', true);

            if (marginModeSection) {
                marginModeSection.style.display = 'none';
            }

            if (marginModeInput) {
                if (marginModeEditable) {
                    marginModeInput.disabled = false;
                    marginModeInput.value = '';
                }

                marginModeInput.removeAttribute('required');
            }

            const currentBotType = document.querySelector('input[name="bot_type"]:checked');
            if (!currentBotType || currentBotType.value !== 'oneway') {
                const onewayInput = document.querySelector('input[name="bot_type"][value="oneway"]');
                if (onewayInput) {
                    onewayInput.checked = true;
                }
            }
        } else {
            leverageSection.style.display = '';
            leverageInput.setAttribute('required', 'required');
            setBotChoiceDisabled('reversal', false);

            if (marginModeSection) {
                marginModeSection.style.display = '';
            }

            if (marginModeInput) {
                if (marginModeEditable) {
                    marginModeInput.disabled = false;
                    marginModeInput.setAttribute('required', 'required');

                    if (!marginModeInput.value) {
                        marginModeInput.value = selectedMarginModeFallback || 'isolated';
                    }
                } else {
                    marginModeInput.disabled = true;
                    marginModeInput.removeAttribute('required');
                }
            }

            if (marginModeHelp) {
                marginModeHelp.textContent = marginModeEditable
                    ? 'Choose how this futures bot manages margin on the exchange.'
                    : (marginModeLockedMessage || 'Margin mode can only be changed when the bot is flat.');
            }
        }

        const investmentType = document.querySelector('input[name="investment_type"]:checked, [name="investment_type"]')?.value || 'Fixed';
        const compoundingMode = investmentType === 'Compounding';

        if (compoundingPercentageSection) {
            compoundingPercentageSection.style.display = compoundingMode ? '' : 'none';
        }

        if (compoundingPercentageInput) {
            if (compoundingMode) {
                compoundingPercentageInput.setAttribute('required', 'required');
                if (compoundingPercentageInput.value === '') {
                    compoundingPercentageInput.value = '100';
                }
            } else {
                compoundingPercentageInput.removeAttribute('required');
                compoundingPercentageInput.value = '0';
            }
        }

        if (compoundingPercentageHelp) {
            compoundingPercentageHelp.textContent = compoundingMode
                ? '100% applies full realized PnL to the next margin size. Example: 50% applies half of realized PnL.'
                : 'Compounding is disabled in Fixed mode.';
        }

        applyScaleInConstraints(marketKind);
    }

    function applyScaleInConstraints(marketKind) {
        if (!scaleInSection || !scaleInEnabled || !scaleInConfig) {
            return;
        }

        const isSpot = marketKind === 'spot';
        scaleInSection.style.display = '';
        scaleInEnabled.disabled = false;

        if (scaleInMode) {
            const percentageOption = scaleInMode.querySelector('option[value="percentage"]');
            const fixedOption = scaleInMode.querySelector('option[value="fixed"]');
            const multiplierOption = scaleInMode.querySelector('option[value="multiplier"]');

            if (isSpot) {
                scaleInMode.value = 'percentage';
            }

            Array.from(scaleInMode.options).forEach(function (option) {
                const futuresOnly = option.value !== 'percentage';
                option.disabled = isSpot && futuresOnly;
                option.hidden = isSpot && futuresOnly;
            });

            if (percentageOption) {
                percentageOption.textContent = isSpot
                    ? 'Percentage of Current Investment'
                    : 'Percentage of Initial Margin';
            }
            if (fixedOption) {
                fixedOption.textContent = 'Fixed USDT';
            }
            if (multiplierOption) {
                multiplierOption.textContent = 'Initial Margin Multiplier';
            }
        }

        const enabled = scaleInEnabled.checked;
        scaleInConfig.style.display = enabled ? '' : 'none';

        [scaleInMode, scaleInValue, maxScaleIns, maxPositionMargin, scaleInDistance, scaleInCooldown]
            .filter(Boolean)
            .forEach(function (field) {
                field.disabled = !enabled;
            });

        [scaleInMode, scaleInValue, maxScaleIns, maxPositionMargin]
            .filter(Boolean)
            .forEach(function (field) {
                if (enabled) {
                    field.setAttribute('required', 'required');
                } else {
                    field.removeAttribute('required');
                }
            });

        const mode = scaleInMode?.value || 'fixed';
        if (scaleInValue) {
            scaleInValue.max = mode === 'percentage' ? '100' : (mode === 'multiplier' ? '10' : '1000000');
        }

        if (scaleInDescription) {
            scaleInDescription.textContent = isSpot
                ? 'Allow a repeated same-side TradingView entry to buy more of the currently held Spot asset.'
                : 'Allow a repeated same-side TradingView entry to increase an open Futures position.';
        }

        if (scaleInModeLabel) {
            scaleInModeLabel.textContent = isSpot ? 'Scale-In Basis' : 'Scale-In Mode';
        }

        if (scaleInValueLabel) {
            scaleInValueLabel.textContent = mode === 'percentage'
                ? 'Scale-In Percentage'
                : (mode === 'multiplier' ? 'Scale-In Multiplier' : 'Scale-In Amount');
        }

        if (scaleInValueHelp) {
            scaleInValueHelp.textContent = isSpot
                ? 'Percentage of the current Spot position investment used for each additional BUY.'
                : (mode === 'percentage'
                    ? 'Percentage of the bot initial margin used for each Scale-In.'
                    : (mode === 'multiplier'
                        ? 'Initial margin multiplied by this value for each Scale-In.'
                        : 'Additional margin used for each Scale-In.'));
        }

        if (maxPositionMarginLabel) {
            maxPositionMarginLabel.textContent = isSpot
                ? 'Maximum Position Investment'
                : 'Maximum Position Margin';
        }

        syncMaxPositionMarginConstraint();
    }

    function stepMeta(step) {
        const button = links[step];
        return {
            title: button ? button.dataset.title : '',
            subtitle: button ? button.dataset.subtitle : '',
        };
    }

    function showStep(step) {
        currentStep = Math.max(0, Math.min(step, panels.length - 1));

        links.forEach(function (link) {
            const active = Number(link.dataset.step) === currentStep;
            link.classList.toggle('active', active);
            link.setAttribute('aria-current', active ? 'step' : 'false');
        });

        panels.forEach(function (panel) {
            panel.classList.toggle('active', Number(panel.dataset.stepPanel) === currentStep);
        });

        const meta = stepMeta(currentStep);
        stepTitle.textContent = meta.title;
        stepSubtitle.textContent = meta.subtitle;
        stepCounter.textContent = `Step ${currentStep + 1} of ${panels.length}`;
        progress.style.width = `${((currentStep + 1) / panels.length) * 100}%`;
        prev.disabled = currentStep === 0;
        next.classList.toggle('d-none', currentStep === panels.length - 1);
        submit.classList.toggle('d-none', currentStep !== panels.length - 1);
    }

    function validatePanel(index, report = true) {
        const panel = panels[index];
        const fields = panel.querySelectorAll('input, select, textarea');

        for (const field of fields) {
            if (field.disabled || field.type === 'hidden') {
                continue;
            }

            if (!field.checkValidity()) {
                if (field.classList.contains('bot-native-rich-select')) {
                    field.classList.add('is-invalid');
                    refreshRichSelect(field);

                    if (report) {
                        const state = richSelects.find(function (item) {
                            return item.select === field;
                        });

                        state?.button.focus();
                    }

                    return false;
                }

                if (report) {
                    field.reportValidity();
                }

                return false;
            }
        }

        return true;
    }

    function formatMoney(value) {
        return Number.isFinite(value)
            ? value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : '--';
    }

    function selectedInvestmentCards() {
        const firstId = String(accountSelect?.value || '');
        const selectedIds = new Set(firstId ? [firstId] : []);
        targetCheckboxes.forEach(function (checkbox) {
            if (checkbox.checked && !checkbox.disabled) {
                selectedIds.add(String(checkbox.value));
            }
        });
        return targetInvestmentCards.filter(function (card) {
            return isEditMode ? card.dataset.configured === 'true' : selectedIds.has(String(card.dataset.accountId));
        });
    }

    function refreshAllocationSummary(cards = selectedInvestmentCards()) {
        const count = cards.length;
        let margin = 0;
        let notional = 0;
        let complete = count > 0;
        cards.forEach(function (card) {
            const investment = Number.parseFloat(card.querySelector('[data-target-investment-value]')?.value || '');
            const spot = card.dataset.marketKind === 'spot';
            const leverage = spot ? 1 : Number.parseFloat(card.querySelector('[data-target-leverage-input]')?.value || '');
            if (!Number.isFinite(investment) || investment < 1 || !Number.isFinite(leverage) || leverage < 1) {
                complete = false;
                return;
            }
            margin += investment;
            notional += investment * leverage;
        });
        const allSpot = count > 0 && cards.every(function (card) { return card.dataset.marketKind === 'spot'; });
        const label = allSpot ? 'Combined initial quote spend' : 'Combined initial margin';
        const money = function (value) { return `${formatMoney(value)} USDT`; };
        const update = function (selector, value) {
            const node = document.querySelector(selector);
            if (node) node.textContent = value;
        };
        update('[data-allocation-count]', `${count} ${count === 1 ? 'account' : 'accounts'}`);
        update('[data-review-target-count]', `${count} ${count === 1 ? 'account' : 'accounts'}`);
        update('[data-allocation-margin-label]', label);
        update('[data-review-margin-label]', label);
        update('[data-allocation-margin]', complete ? money(margin) : 'Enter valid amounts');
        update('[data-allocation-notional]', complete ? money(notional) : 'Enter valid amounts');
        update('[data-review-margin]', complete ? money(margin) : 'Enter valid amounts');
        update('[data-review-notional]', complete ? money(notional) : 'Enter valid amounts');
    }

    function refreshExecutionTargetReview() {
        const reviewTargets = document.querySelector('[data-review-targets]');
        if (!reviewTargets) return;

        const primaryId = String(accountSelect?.value || '');
        const selectedCards = selectedInvestmentCards();
        const primaryCard = selectedCards.find(function (card) { return String(card.dataset.accountId) === primaryId; });
        const orderedCards = primaryCard
            ? [primaryCard].concat(selectedCards.filter(function (card) { return card !== primaryCard; }))
            : selectedCards;

        // Render the comparison using textContent, never exchange-derived HTML.
        const table = document.createElement('table');
        table.className = 'bot-review-accounts-table';
        const caption = document.createElement('caption');
        caption.className = 'visually-hidden';
        caption.textContent = 'Configured exchange accounts and initial trade allocations';
        table.appendChild(caption);
        const thead = document.createElement('thead');
        const header = document.createElement('tr');
        ['Exchange account', 'Investment', 'Leverage', 'Entry notional'].forEach(function (label) {
            const th = document.createElement('th');
            th.scope = 'col';
            th.textContent = label;
            header.appendChild(th);
        });
        thead.appendChild(header);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');

        orderedCards.forEach(function (card) {
            const type = card.querySelector('[data-target-investment-type]')?.value || 'Fixed';
            const investment = Number.parseFloat(card.querySelector('[data-target-investment-value]')?.value || '');
            const percentage = Number.parseFloat(card.querySelector('[data-target-compounding-percentage]')?.value || '');
            const isSpot = card.dataset.marketKind === 'spot';
            const leverage = isSpot ? 1 : Number.parseFloat(card.querySelector('[data-target-leverage-input]')?.value || '');
            const valid = Number.isFinite(investment) && investment >= 1 && Number.isFinite(leverage) && leverage >= 1;
            const row = document.createElement('tr');
            const cell = function (heading, main, secondary) {
                const td = document.createElement('td');
                td.dataset.label = heading;
                const strong = document.createElement('strong');
                strong.textContent = main;
                td.appendChild(strong);
                if (secondary) {
                    const small = document.createElement('small');
                    small.textContent = secondary;
                    td.appendChild(small);
                }
                row.appendChild(td);
            };
            cell('Exchange account', card.dataset.accountLabel || '—',
                `${card.dataset.marketLabel || '—'} · ${card.dataset.environment || '—'}`);
            cell('Investment', valid ? `${formatMoney(investment)} USDT` : 'Check amount',
                type === 'Compounding' ? `Compounding · ${Number.isFinite(percentage) ? formatMoney(percentage) : '—'}%` : 'Fixed');
            cell('Leverage', Number.isFinite(leverage) && leverage >= 1 ? `${formatMoney(leverage).replace(/\.00$/, '')}x` : '—');
            cell('Entry notional', valid ? `${formatMoney(investment * leverage)} USDT` : 'Check values');
            tbody.appendChild(row);
        });
        table.appendChild(tbody);
        reviewTargets.replaceChildren(table);
        refreshAllocationSummary(orderedCards);
    }

    function updatePreview() {
        const marketKind = selectedMarketKind();
        const config = selectedMarketConfig();
        const investment = Number.parseFloat(fieldValue('[name="investment_value"]', '0'));
        const leverage = marketKind === 'spot'
            ? 1
            : Number.parseFloat(fieldValue('[name="leverage"]', '0')) || 1;
        const exposure = investment * leverage;
        const symbol = fieldValue('[name="symbol"]', selectedSymbolFallback);
        const behaviorField = document.querySelector('[name="bot_type"]:checked');
        const marginModeValue = fieldValue('[name="margin_mode"]', '');
        let behavior = behaviorField ? behaviorField.value.replace('_', ' ') : '--';
        const marginModeLabel = marketKind === 'spot'
            ? 'Spot / N/A'
            : (marginModeValue === 'cross'
                ? 'Cross'
                : (marginModeValue === 'isolated' ? 'Isolated' : 'Needs review'));

        if (marketKind === 'spot' && behavior !== '--') {
            behavior += ' (long-only)';
        }

        exposurePreview.textContent = config.exposurePreview(investment, leverage);

        if (orderSizeInput) {
            orderSizeInput.value = Number.isFinite(exposure) ? exposure.toFixed(2) : '';
        }

        const reviewName = document.querySelector('[data-review="name"]');
        if (reviewName) {
            reviewName.textContent = fieldValue('[name="name"]', '').trim() || '—';
        }
        document.querySelector('[data-review="symbol"]').textContent = symbol;
        document.querySelector('[data-review="behavior"]').textContent = behavior.replace(/\b\w/g, function (letter) {
            return letter.toUpperCase();
        });
        document.querySelector('[data-review="margin-mode"]').textContent = marginModeLabel;
        refreshExecutionTargetReview();
        const scaleReview = document.querySelector('[data-review="scale-in"]');
        if (scaleReview) {
            if (!scaleInEnabled?.checked) {
                scaleReview.textContent = 'Disabled';
            } else {
                const mode = scaleInMode?.value || 'fixed';
                const rawValue = Number.parseFloat(scaleInValue?.value || '0');
                const scaleAmount = marketKind === 'spot'
                    ? investment * (rawValue / 100)
                    : (mode === 'percentage'
                        ? investment * (rawValue / 100)
                        : (mode === 'multiplier' ? investment * rawValue : rawValue));
                const modeLabel = marketKind === 'spot'
                    ? `${formatMoney(rawValue)}% of current investment`
                    : (mode === 'percentage'
                        ? `${formatMoney(rawValue)}%`
                        : (mode === 'multiplier' ? `${formatMoney(rawValue)}x` : `${formatMoney(rawValue)} USDT`));
                const capLabel = marketKind === 'spot' ? 'investment cap' : 'margin cap';
                scaleReview.textContent = `${modeLabel} (${formatMoney(scaleAmount)} USDT first Scale-In), max ${maxScaleIns?.value || '--'}, ${capLabel} ${formatMoney(Number.parseFloat(maxPositionMargin?.value || '0'))} USDT`;
            }
        }
    }

    function setFormProcessing() {
        form.dataset.isSubmitting = 'true';

        if (submit) {
            submit.disabled = true;
            submit.textContent = submitProcessingText;
            submit.setAttribute('aria-busy', 'true');
        }

        prev.disabled = true;
        next.disabled = true;
        links.forEach(function (link) {
            link.disabled = true;
            link.setAttribute('aria-disabled', 'true');
        });
    }

    if (accountSelect) {
        syncSymbols();
        applyMarketConstraints();
        refreshExecutionTargetCompatibility();
        accountSelect.addEventListener('change', function () {
            syncSymbols();
            applyMarketConstraints();
            refreshExecutionTargetCompatibility();
            updatePreview();
            refreshRichSelect(accountSelect);
        });
    }

    links.forEach(function (link) {
        link.addEventListener('click', function () {
            const target = Number(this.dataset.step);

            if (target > currentStep) {
                for (let index = 0; index < target; index++) {
                    if (!validatePanel(index, false)) {
                        showStep(index);
                        validatePanel(index, true);
                        return;
                    }
                }
            }

            showStep(target);
        });
    });

    prev.addEventListener('click', function () {
        showStep(currentStep - 1);
    });

    next.addEventListener('click', function () {
        if (validatePanel(currentStep)) {
            showStep(currentStep + 1);
        }
    });

    form.addEventListener('submit', function (event) {
        if (form.dataset.isSubmitting === 'true') {
            event.preventDefault();
            return;
        }

        for (let index = 0; index < panels.length; index++) {
            if (!validatePanel(index, false)) {
                event.preventDefault();
                showStep(index);
                window.setTimeout(function () {
                    validatePanel(index, true);
                }, 50);
                return;
            }
        }

        setFormProcessing();
    });

    symbolSelect?.addEventListener('change', function () {
        symbolSelect.classList.remove('is-invalid');
        applyMarketConstraints();
        updatePreview();
        refreshRichSelect(symbolSelect);
    });

    maxPositionMarginAuto?.addEventListener('click', function () {
        const recommendedMargin = Number.parseFloat(maxPositionMarginAuto.dataset.recommended || '');

        if (!maxPositionMargin || !Number.isFinite(recommendedMargin)) {
            return;
        }

        maxPositionMargin.value = recommendedMargin.toFixed(2);
        maxPositionMargin.dispatchEvent(new Event('input', { bubbles: true }));
        maxPositionMargin.focus();
    });

    form.addEventListener('input', function () {
        syncTargetInvestmentCards();
        syncMaxPositionMarginConstraint();
        updatePreview();
    });
    form.addEventListener('change', function (event) {
        if (event.target?.classList?.contains('bot-native-rich-select')) {
            event.target.classList.remove('is-invalid');
            refreshRichSelect(event.target);
        }

        syncTargetInvestmentCards();
        applyMarketConstraints();
        syncTargetInvestmentCards();
        updatePreview();
    });

    syncTargetInvestmentCards();
    applyMarketConstraints();
    syncTargetInvestmentCards();
    initRichSelects();
    updatePreview();
    showStep(0);

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bot-rich-select-ui') && !event.target.closest('.bot-rich-select-menu')) {
            closeRichSelects();
        }
    });

    window.addEventListener('resize', function () { positionOpenRichSelectMenus(richSelects); });
    window.addEventListener('scroll', function () { positionOpenRichSelectMenus(richSelects); }, true);
}

onReady(initBotCreateWizard);
