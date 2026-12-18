function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
        return;
    }

    callback();
}

const botHistoryCharts = {};

function legacyCopy(value) {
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

    return successful;
}

async function copyText(value) {
    // The async Clipboard API is authoritative where available (secure
    // contexts): it resolves only when the text was actually written.
    // execCommand is only a fallback for insecure (HTTP) contexts where
    // navigator.clipboard does not exist, and running it before the async API
    // can make execCommand lie about success while leaving the clipboard empty.
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(value);
        return;
    }

    if (!legacyCopy(value)) {
        throw new Error('Copy command failed');
    }
}

function initBotDetailsModal() {
    if (window.pslBotDetailsModalReady) {
        return;
    }

    const modalElement = document.getElementById('detailsModal');
    const BootstrapModal = window.bootstrap && window.bootstrap.Modal;

    if (!modalElement || !BootstrapModal) {
        return;
    }

    window.pslBotDetailsModalReady = true;

    const modal = new BootstrapModal(modalElement);
    const modalTitle = document.getElementById('detailsModalTitle');
    const modalCode = document.getElementById('detailsJson');
    const resolvedSection = document.getElementById('resolvedSection');
    const resolvedSectionLabel = document.getElementById('resolvedSectionLabel');
    const resolvedSectionBadge = document.getElementById('resolvedSectionBadge');
    const resolvedGrid = document.getElementById('resolvedGrid');
    const messageSection = document.getElementById('messageSection');
    const messageLabel = document.getElementById('messageLabel');
    const detailsMessage = document.getElementById('detailsMessage');
    const payloadSection = document.getElementById('payloadSection');
    const payloadLabel = document.getElementById('payloadLabel');
    const copyDetailsButton = document.getElementById('copyDetails');
    let activeDetailsButton = null;

    const restoreDetailsButton = function () {
        if (!activeDetailsButton) {
            return;
        }

        activeDetailsButton.disabled = false;
        activeDetailsButton.removeAttribute('aria-busy');
        activeDetailsButton = null;
    };

    const buildResolvedItem = function (key, value) {
        const item = document.createElement('div');
        const itemLabel = document.createElement('div');
        const itemValue = document.createElement('div');
        const normalizedValue = value === null || value === undefined ? 'N/A' : String(value);
        const lowerValue = normalizedValue.toLowerCase();
        let valueClass = 'bot-panel-title';

        if (lowerValue === 'long' || lowerValue === 'buy') {
            valueClass = 'text-success';
        } else if (lowerValue === 'short' || lowerValue === 'sell') {
            valueClass = 'text-danger';
        } else if (lowerValue === 'open') {
            valueClass = 'text-accent';
        }

        item.className = 'col-6 col-md-3';
        itemLabel.className = 'text-muted small mb-1 bot-log-detail-label';
        itemLabel.textContent = key;
        itemValue.className = `fw-bold ${valueClass}`;
        itemValue.textContent = normalizedValue;
        item.append(itemLabel, itemValue);

        return item;
    };

    modalElement.addEventListener('shown.bs.modal', restoreDetailsButton);
    modalElement.addEventListener('hidden.bs.modal', restoreDetailsButton);

    document.addEventListener('click', function (event) {
        const detailsButton = event.target.closest('.btn-details');

        if (detailsButton) {
            event.preventDefault();
            restoreDetailsButton();

            activeDetailsButton = detailsButton;
            detailsButton.disabled = true;
            detailsButton.setAttribute('aria-busy', 'true');

            const title = detailsButton.getAttribute('data-title') || '';
            const rawData = detailsButton.getAttribute('data-json') || '';
            const detailMessage = detailsButton.getAttribute('data-message') || '';
            const resolvedDataRaw = detailsButton.getAttribute('data-resolved');
            const resolvedLabelText = detailsButton.getAttribute('data-resolved-label') || 'Interpretation';
            const resolvedBadgeText = detailsButton.getAttribute('data-resolved-badge') || 'System resolved';
            const messageLabelText = detailsButton.getAttribute('data-message-label') || 'Reason';
            const emptyPayloadMessage = detailsButton.getAttribute('data-empty-payload-message') || 'No technical payload captured for this event.';
            const showEmptyPayload = detailsButton.hasAttribute('data-empty-payload-message');
            let hasPayload = false;
            let formattedPayload = '';

            if (rawData.trim() !== '') {
                try {
                    const data = JSON.parse(rawData);
                    hasPayload = data !== null;
                    formattedPayload = hasPayload ? JSON.stringify(data, null, 4) : '';
                } catch (error) {
                    hasPayload = true;
                    formattedPayload = rawData;
                }
            }

            if (modalTitle) {
                modalTitle.textContent = title;
            }

            if (resolvedSectionLabel) {
                resolvedSectionLabel.textContent = resolvedLabelText;
            }

            if (resolvedSectionBadge) {
                resolvedSectionBadge.textContent = resolvedBadgeText;
            }

            if (messageLabel) {
                messageLabel.textContent = messageLabelText;
            }

            if (messageSection && detailsMessage) {
                if (detailMessage.trim() !== '') {
                    detailsMessage.textContent = detailMessage;
                    messageSection.classList.remove('d-none');
                } else {
                    detailsMessage.textContent = '';
                    messageSection.classList.add('d-none');
                }
            }

            if (resolvedSection && resolvedGrid) {
                let hasResolvedData = false;

                if (resolvedDataRaw) {
                    try {
                        const resolved = JSON.parse(resolvedDataRaw);

                        if (resolved && typeof resolved === 'object' && !Array.isArray(resolved)) {
                            resolvedGrid.replaceChildren(...Object.entries(resolved).map(function ([key, value]) {
                                return buildResolvedItem(key, value);
                            }));
                            hasResolvedData = true;
                        }
                    } catch (error) {
                        resolvedGrid.replaceChildren();
                    }
                }

                if (hasResolvedData) {
                    resolvedSection.classList.remove('d-none');
                } else {
                    resolvedSection.classList.add('d-none');
                }
            }

            if (payloadLabel) {
                payloadLabel.textContent = detailsButton.getAttribute('data-payload-label')
                    || (resolvedDataRaw ? 'Incoming Payload (Source)' : 'Technical Response Data');
            }

            if (payloadSection) {
                payloadSection.classList.toggle('d-none', !hasPayload && !showEmptyPayload);
            }

            if (modalCode) {
                modalCode.textContent = hasPayload ? formattedPayload : emptyPayloadMessage;
            }

            copyDetailsButton?.classList.toggle('d-none', !hasPayload);

            try {
                modal.show();
            } catch (error) {
                restoreDetailsButton();
                throw error;
            }
            return;
        }

        const copyButton = event.target.closest('#copyDetails');

        if (!copyButton || !modalCode) {
            return;
        }

        copyText(modalCode.textContent).then(function () {
            const originalHtml = copyButton.innerHTML;
            copyButton.innerHTML = '<i class="fas fa-check text-success mr-1"></i> Copied!';

            window.setTimeout(function () {
                copyButton.innerHTML = originalHtml;
            }, 2000);

            if (typeof toastr !== 'undefined') {
                toastr.success('Copied to clipboard.');
            }
        }).catch(function () {
            if (typeof toastr !== 'undefined') {
                toastr.error('Copy failed. Select the text and copy it manually.');
            }
        });
    });
}

function parseChartDataset(chartCanvas) {
    let labels = [];
    let values = [];

    try {
        labels = JSON.parse(chartCanvas.getAttribute('data-chart-labels') || '[]');
        values = JSON.parse(chartCanvas.getAttribute('data-chart-values') || '[]');
    } catch (error) {
        return null;
    }

    if (!Array.isArray(labels) || !Array.isArray(values) || values.length === 0) {
        return null;
    }

    return { labels, values };
}

function formatChartValue(value, precision, suffix) {
    const numericValue = Number(value || 0);
    const safePrecision = Number.isFinite(precision) ? precision : 2;
    const formattedValue = numericValue.toFixed(safePrecision);

    return suffix ? `${formattedValue}${suffix}` : formattedValue;
}

function buildZeroSegmentedDatasets(values, label, positiveColor, negativeColor) {
    const numericValues = values.map(function (value) {
        return Number(value || 0);
    });

    function resolveColor(value) {
        return value < 0 ? negativeColor : positiveColor;
    }

    function makePoint(x, y, synthetic = false, originalIndex = null) {
        return { x, y, synthetic, originalIndex };
    }

    function makeDataset(points, color) {
        return {
            label,
            data: points,
            borderColor: color,
            backgroundColor: 'transparent',
            fill: false,
            tension: 0,
            pointRadius: function (context) {
                return context.raw?.synthetic ? 0 : 3;
            },
            pointHoverRadius: function (context) {
                return context.raw?.synthetic ? 0 : 4;
            },
            pointBackgroundColor: function (context) {
                return context.raw?.synthetic ? 'transparent' : color;
            },
            pointBorderWidth: 0,
        };
    }

    if (numericValues.length === 1) {
        return [
            makeDataset([makePoint(0, numericValues[0], false, 0)], resolveColor(numericValues[0])),
        ];
    }

    const datasets = [];

    for (let index = 0; index < numericValues.length - 1; index++) {
        const startValue = numericValues[index];
        const endValue = numericValues[index + 1];
        const startPoint = makePoint(index, startValue, false, index);
        const endPoint = makePoint(index + 1, endValue, false, index + 1);

        if ((startValue >= 0 && endValue >= 0) || (startValue <= 0 && endValue <= 0)) {
            const color = (startValue < 0 || endValue < 0) ? negativeColor : positiveColor;
            datasets.push(makeDataset([startPoint, endPoint], color));
            continue;
        }

        const zeroCrossingX = index + ((0 - startValue) / (endValue - startValue));
        const zeroCrossingPoint = makePoint(zeroCrossingX, 0, true);

        datasets.push(makeDataset([startPoint, zeroCrossingPoint], resolveColor(startValue)));
        datasets.push(makeDataset([zeroCrossingPoint, endPoint], resolveColor(endValue)));
    }

    return datasets;
}

function initHistoryChart(chartId) {
    const chartCanvas = document.getElementById(chartId);

    if (!chartCanvas || typeof window.Chart === 'undefined') {
        return;
    }

    const dataset = parseChartDataset(chartCanvas);

    if (!dataset) {
        return;
    }

    const textColor = getComputedStyle(document.documentElement).getPropertyValue('--darkModeTextColor').trim() || '#a5acb9';
    const gridColor = 'rgba(148, 163, 184, 0.14)';
    const label = chartCanvas.getAttribute('data-chart-label') || 'History';
    const suffix = chartCanvas.getAttribute('data-chart-suffix') || '';
    const precision = Number.parseInt(chartCanvas.getAttribute('data-chart-precision') || '2', 10);
    const segmentByZero = chartCanvas.getAttribute('data-chart-segment-by-zero') === 'true';
    const defaultBorderColor = chartCanvas.getAttribute('data-chart-border-color') || 'rgba(88, 166, 255, 0.95)';
    const defaultFillColor = chartCanvas.getAttribute('data-chart-fill-color') || 'rgba(88, 166, 255, 0.16)';
    const negativeBorderColor = chartCanvas.getAttribute('data-chart-negative-border-color') || 'rgba(239, 68, 68, 0.95)';
    const negativeFillColor = chartCanvas.getAttribute('data-chart-negative-fill-color') || 'rgba(239, 68, 68, 0.16)';
    const zeroLineColor = chartCanvas.getAttribute('data-chart-zero-line-color') || 'rgba(148, 163, 184, 0.65)';
    const hasNegativeValue = dataset.values.some(function (value) {
        return Number(value) < 0;
    });
    const borderColor = hasNegativeValue ? negativeBorderColor : defaultBorderColor;
    const fillColor = hasNegativeValue ? negativeFillColor : defaultFillColor;
    const chartEdgePadding = segmentByZero ? 0.15 : 0;
    const datasetsConfig = segmentByZero
        ? buildZeroSegmentedDatasets(dataset.values, label, defaultBorderColor, negativeBorderColor)
        : [{
            label,
            data: dataset.values,
            borderColor,
            backgroundColor: fillColor,
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 4,
            pointBackgroundColor: borderColor,
            pointBorderWidth: 0,
        }];

    const chart = new window.Chart(chartCanvas.getContext('2d'), {
        type: 'line',
        data: {
            labels: segmentByZero ? undefined : dataset.labels,
            datasets: datasetsConfig,
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    filter(tooltipItem, index, tooltipItems) {
                        if (!segmentByZero) {
                            return true;
                        }

                        if (tooltipItem.raw?.synthetic) {
                            return false;
                        }

                        return tooltipItems.findIndex(function (candidate) {
                            return !candidate.raw?.synthetic
                                && candidate.raw?.originalIndex === tooltipItem.raw?.originalIndex;
                        }) === index;
                    },
                    callbacks: {
                        title() {
                            return '';
                        },
                        label(context) {
                            const tooltipValue = segmentByZero ? context.parsed?.y : context.raw;
                            return `${label}: ${formatChartValue(tooltipValue, precision, suffix)}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    type: segmentByZero ? 'linear' : 'category',
                    min: segmentByZero ? 0 - chartEdgePadding : undefined,
                    max: segmentByZero ? Math.max(dataset.labels.length - 1, 0) + chartEdgePadding : undefined,
                    grid: {
                        color: gridColor,
                    },
                    ticks: {
                        display: false,
                        color: textColor,
                        maxRotation: 0,
                        autoSkip: true,
                        stepSize: segmentByZero ? 1 : undefined,
                        callback(value) {
                            if (!segmentByZero) {
                                return value;
                            }

                            const labelIndex = Number(value);

                            if (!Number.isInteger(labelIndex) || !dataset.labels[labelIndex]) {
                                return '';
                            }

                            return dataset.labels[labelIndex];
                        },
                    },
                },
                y: {
                    position: 'right',
                    beginAtZero: false,
                    grid: {
                        color: function (context) {
                            if (segmentByZero && Number(context.tick?.value) === 0) {
                                return zeroLineColor;
                            }

                            return gridColor;
                        },
                    },
                    ticks: {
                        display: true,
                        color: textColor,
                        padding: 10,
                        callback(value) {
                            return formatChartValue(value, precision, suffix);
                        },
                    },
                },
            },
        },
    });

    botHistoryCharts[chartId] = chart;

    return chart;
}

function resizeBotHistoryCharts() {
    Object.values(botHistoryCharts).forEach(function (chart) {
        if (chart && typeof chart.resize === 'function') {
            chart.resize();
        }
    });
}

function initBotCharts() {
    if (window.pslBotChartsReady) {
        return;
    }

    window.pslBotChartsReady = true;

    initHistoryChart('botClosedPnlChart');
    initHistoryChart('botCumulativePnlChart');
    initHistoryChart('botInitialMarginChart');
    initHistoryChart('botCompoundingMarginChart');
    initHistoryChart('botLeverageChart');
}

function initBotTabs() {
    if (window.pslBotTabsReady) {
        return;
    }

    const tabList = document.getElementById('botDetailTabs');

    if (!tabList) {
        return;
    }

    const triggers = Array.from(tabList.querySelectorAll('.bot-tab-trigger'));
    const panes = Array.from(document.querySelectorAll('.bot-tab-content > .tab-pane'));

    if (triggers.length === 0 || panes.length === 0) {
        return;
    }

    window.pslBotTabsReady = true;

    function syncActiveState(activeTrigger) {
        const targetSelector = activeTrigger?.getAttribute('data-bs-target') || '';

        triggers.forEach(function (trigger) {
            const isActive = trigger === activeTrigger;
            trigger.classList.toggle('active', isActive);
            trigger.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        panes.forEach(function (pane) {
            const isActive = targetSelector !== '' && ('#' + pane.id) === targetSelector;
            pane.classList.toggle('active', isActive);
            pane.classList.toggle('show', isActive);
        });
    }

    const initialTrigger = triggers.find(function (trigger) {
        return trigger.classList.contains('active');
    }) || triggers[0];

    syncActiveState(initialTrigger);

    triggers.forEach(function (trigger) {
        trigger.addEventListener('shown.bs.tab', function () {
            syncActiveState(trigger);
            window.requestAnimationFrame(resizeBotHistoryCharts);
        });
    });
}

function initBotChartTabs() {
    if (window.pslBotChartTabsReady) {
        return;
    }

    const chartTabs = document.getElementById('botChartTabs');

    if (!chartTabs) {
        return;
    }

    const triggers = Array.from(chartTabs.querySelectorAll('[data-bs-toggle="tab"]'));

    if (triggers.length === 0) {
        return;
    }

    window.pslBotChartTabsReady = true;

    triggers.forEach(function (trigger) {
        trigger.addEventListener('shown.bs.tab', function () {
            window.requestAnimationFrame(resizeBotHistoryCharts);
        });
    });
}

function initBotPerformanceBreakdownTabs() {
    const performancePane = document.getElementById('bot-performance-breakdown-pane');
    if (!performancePane || window.pslBotPerformanceBreakdownTabsReady) {
        return;
    }

    window.pslBotPerformanceBreakdownTabsReady = true;

    function refreshTables() {
        if (!performancePane.classList.contains('active')) return;

        window.requestAnimationFrame(function () {
            const activeTablePane = performancePane.querySelector('.bot-breakdown-section .tab-pane.active:not(.bot-exchange-scope[hidden] *)');
            if (!activeTablePane) return;

            window.PerformanceTables?.initFromDataAttributes(activeTablePane);
        });
    }

    const scopeSelect = performancePane.querySelector('#botBreakdownExchangeSelect');
    if (scopeSelect) {
        const scopes = performancePane.querySelectorAll('[data-bot-breakdown-scope]');
        const applyScope = function () {
            scopes.forEach(function (scope) {
                scope.hidden = scope.dataset.botBreakdownScope !== scopeSelect.value;
            });
            refreshTables();
        };
        scopeSelect.addEventListener('change', applyScope);
        applyScope();
    }

    document.getElementById('bot-performance-breakdown-tab')?.addEventListener('shown.bs.tab', refreshTables);
    performancePane.addEventListener('shown.bs.tab', refreshTables);
    refreshTables();
}

// One coordinated navigation owner for parent Bot Details tabs and nested Charts tabs.
// A chart deep-link must reveal its parent Charts panel before selecting the chart.
function initBotDetailTabNavigation() {
    if (window.pslBotDetailTabNavigationReady) return;

    const mainNav = document.getElementById('botDetailTabs');
    const chartsNav = document.getElementById('botChartTabs');
    const BootstrapTab = window.bootstrap?.Tab;
    if (!mainNav || !BootstrapTab || typeof BootstrapTab.getOrCreateInstance !== 'function') return;

    const mainTabs = Array.from(mainNav.querySelectorAll('[data-bs-toggle="tab"]'));
    const chartTabs = chartsNav ? Array.from(chartsNav.querySelectorAll('[data-bs-toggle="tab"]')) : [];
    const chartsParent = mainTabs.find((tab) => tab.getAttribute('data-bs-target') === '#bot-charts-pane');
    const storageKey = 'bot-active-tab-' + window.location.pathname;

    if (!mainTabs.length) return;
    window.pslBotDetailTabNavigationReady = true;

    function readSavedTab() {
        try { return window.localStorage.getItem(storageKey); } catch (_) { return null; }
    }

    function saveTab(trigger) {
        try { window.localStorage.setItem(storageKey, '#' + trigger.id); } catch (_) {
            // Tab navigation must work even when browser storage is unavailable.
        }
    }

    function show(trigger) {
        if (trigger) BootstrapTab.getOrCreateInstance(trigger).show();
    }

    function rememberHash(trigger) {
        const pane = trigger.getAttribute('data-bs-target');
        if (!pane || pane.charAt(0) !== '#') return;
        const nextUrl = window.location.pathname + window.location.search + pane;
        try { window.history.replaceState(null, '', nextUrl); } catch (_) {
            // Browser navigation still works when history replacement is restricted.
        }
    }

    mainTabs.forEach((trigger) => {
        trigger.addEventListener('shown.bs.tab', () => {
            saveTab(trigger);
            rememberHash(trigger);
        });
    });
    chartTabs.forEach((trigger) => {
        trigger.addEventListener('shown.bs.tab', () => rememberHash(trigger));
    });

    function revealHash(hash) {
        if (!hash || hash.charAt(0) !== '#') return false;
        const main = mainTabs.find((tab) => tab.getAttribute('data-bs-target') === hash);
        if (main) { show(main); return true; }

        const nestedChart = chartTabs.find((tab) => tab.getAttribute('data-bs-target') === hash);
        if (!nestedChart || !chartsParent) return false;
        if (chartsParent.classList.contains('active')) {
            show(nestedChart);
        } else {
            // Wait for the parent transition: otherwise the parent may overwrite
            // the nested hash and the chart can remain hidden on a direct link.
            chartsParent.addEventListener('shown.bs.tab', () => show(nestedChart), { once: true });
            show(chartsParent);
        }
        return true;
    }

    // An explicit URL hash takes precedence over a previously saved tab.
    if (!revealHash(window.location.hash)) {
        const saved = readSavedTab();
        const matching = mainTabs.find((tab) => '#' + tab.id === saved);
        if (matching) show(matching);
    }

    // Deep links entered after the initial load must also reveal their parent.
    window.addEventListener('hashchange', () => revealHash(window.location.hash));
}

function initBotMoreMetricsToggle() {
    if (window.pslBotMoreMetricsToggleReady) {
        return;
    }

    const toggleButton = document.getElementById('botMoreMetricsToggle');
    const metricsPanel = document.getElementById('botMoreMetricsPanel');

    if (!toggleButton || !metricsPanel) {
        return;
    }

    window.pslBotMoreMetricsToggleReady = true;

    const collapsedText = toggleButton.getAttribute('data-collapsed-text') || 'Show More Metrics';
    const expandedText = toggleButton.getAttribute('data-expanded-text') || 'Hide More Metrics';

    function syncToggleLabel(isExpanded) {
        toggleButton.textContent = isExpanded ? expandedText : collapsedText;
        toggleButton.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
    }

    syncToggleLabel(metricsPanel.classList.contains('show'));

    metricsPanel.addEventListener('show.bs.collapse', function () {
        syncToggleLabel(true);
    });

    metricsPanel.addEventListener('hide.bs.collapse', function () {
        syncToggleLabel(false);
    });
}

onReady(function () {
    initBotDetailsModal();
    initBotTabs();
    initBotPerformanceBreakdownTabs();
    initBotCharts();
    initBotChartTabs();
    initBotDetailTabNavigation();
    initBotMoreMetricsToggle();
    initBotExecutionRuleConfirmation();
    initBotTableDropdowns();
    initBotScheduledActionCancellation();
    initBotScheduledActions();
});

function initBotTableDropdowns() {
    const Dropdown = window.bootstrap?.Dropdown;
    if (!Dropdown) return;
    document.querySelectorAll('#bot-shares-pane .table-responsive [data-bs-toggle="dropdown"]').forEach(function (button) {
        Dropdown.getOrCreateInstance(button, {
            popperConfig: config => ({ ...config, strategy: 'fixed' }),
        });
    });
}

function initBotExecutionRuleConfirmation() {
    const modal = document.getElementById('botExecutionRuleConfirmModal');
    const BootstrapModal = window.bootstrap?.Modal;
    if (!modal || !BootstrapModal || modal.dataset.ruleConfirmReady) return;
    modal.dataset.ruleConfirmReady = 'true';

    const confirm = modal.querySelector('[data-rule-confirm-submit]');
    // Delegate to the live form; the details panel may be replaced after a
    // refresh. The first submit is always a preview, never a mutation.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form.matches('#bot-execution-rules .bot-rule-form')) return;
        if (event.submitter === confirm && modal.classList.contains('show')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const field = form.querySelector('select[name], input[name]:not([type="hidden"])');
        modal.querySelector('[data-rule-confirm-label]').textContent = form.querySelector('label').textContent;
        modal.querySelector('[data-rule-confirm-value]').textContent = field.selectedOptions
            ? field.selectedOptions[0].textContent
            : (field.value || (field.type === 'date' ? 'No cutoff' : 'Unlimited'));
        modal.querySelector('[data-rule-confirm-help]').textContent = document.getElementById(field.getAttribute('aria-describedby')).textContent;
        confirm.setAttribute('form', form.id);
        BootstrapModal.getOrCreateInstance(modal).show();
    }, true);
}

function initBotScheduledActionCancellation() {
    if (window.pslBotScheduledActionCancellationReady) {
        return;
    }

    const modal = document.getElementById('botScheduledActionCancelModal');

    if (!modal) {
        return;
    }

    const actionLabel = modal.querySelector('[data-scheduled-action-cancel-label]');
    const confirmButton = modal.querySelector('[data-scheduled-action-cancel-confirm]');

    if (!confirmButton) {
        return;
    }

    window.pslBotScheduledActionCancellationReady = true;

    function resetConfirmation() {
        confirmButton.removeAttribute('form');
        confirmButton.disabled = true;

        if (actionLabel) {
            actionLabel.textContent = 'scheduled action';
        }
    }

    modal.addEventListener('show.bs.modal', function (event) {
        const trigger = event.relatedTarget?.closest('[data-scheduled-action-cancel-trigger]');
        const formId = trigger?.getAttribute('data-form-id')?.trim() || '';
        const form = formId ? document.getElementById(formId) : null;

        if (!form?.matches('[data-scheduled-action-cancel-form][data-ajax-submit]')) {
            event.preventDefault();
            resetConfirmation();
            return;
        }

        confirmButton.setAttribute('form', formId);
        confirmButton.disabled = false;

        if (actionLabel) {
            actionLabel.textContent = trigger.getAttribute('data-action-label') || 'scheduled action';
        }
    });

    modal.addEventListener('hidden.bs.modal', resetConfirmation);
}

function initBotScheduledActions() {
    if (window.pslBotScheduledActionsReady) {
        return;
    }

    const form = document.querySelector('[data-scheduled-action-form]');
    const modal = document.getElementById('botScheduleActionModal');

    if (!form || !modal) {
        return;
    }

    window.pslBotScheduledActionsReady = true;

    const scopeSelect = form.querySelector('[data-scheduled-scope-select]');
    const scopeChoices = form.querySelector('[data-scheduled-target-choices]');
    const scopeCheckboxes = Array.from(form.querySelectorAll('[data-scheduled-target-choice]'));
    const scopeCount = form.querySelector('[data-scheduled-target-count]');
    const scopeGuidance = form.querySelector('[data-scheduled-scope-guidance]');
    const accountSearch = form.querySelector('[data-scheduled-account-search]');
    const accountRows = Array.from(form.querySelectorAll('[data-scheduled-target-item]'));
    const searchEmpty = form.querySelector('[data-scheduled-search-empty]');
    const selectShown = form.querySelector('[data-scheduled-select-all]');
    const clearAll = form.querySelector('[data-scheduled-clear-all]');
    const liveWarning = form.querySelector('[data-scheduled-live-warning]');
    const footerScope = modal.querySelector('[data-scheduled-footer-scope]');
    const positionBindingNote = form.querySelector('[data-scheduled-position-binding-note]');
    const accountPanel = form.querySelector('[data-scheduled-target-scope]');
    const eligibilityNote = form.querySelector('[data-scheduled-action-eligibility-note]');
    const submitButton = modal.querySelector('button[type="submit"][form="botScheduleActionForm"]');
    const canScheduleOpen = accountPanel?.getAttribute('data-scheduled-can-open') === '1';
    const legacyCloseEligible = accountPanel?.getAttribute('data-scheduled-legacy-close-eligible') === '1';
    const allScopeOption = scopeSelect?.querySelector('option[value="all"]');
    const action = document.getElementById('botScheduledAction');
    const actionSection = form.querySelector('[data-scheduled-action-field]');
    const positionTypeSection = form.querySelector('[data-scheduled-position-type]');
    const positionType = document.getElementById('botScheduledPositionType');
    const triggerType = document.getElementById('botScheduledTriggerType');
    const percentageSection = form.querySelector('[data-scheduled-percentage]');
    const percentage = document.getElementById('botScheduledPercentage');
    const percentageLabel = form.querySelector('[data-scheduled-percentage-label]');
    const percentageGuidanceSection = form.querySelector('[data-scheduled-percentage-guidance-section]');
    const percentageGuidance = form.querySelector('[data-scheduled-percentage-guidance]');
    const targetSection = form.querySelector('[data-scheduled-target-price]');
    const targetPrice = document.getElementById('botScheduledTargetPrice');
    const datetimeSection = form.querySelector('[data-scheduled-datetime]');
    const scheduledFor = document.getElementById('botScheduledFor');
    const currentPriceSection = form.querySelector('[data-scheduled-current-price]');
    const currentPriceValue = form.querySelector('[data-scheduled-current-price-value]');
    const previewBox = form.querySelector('.bot-scheduled-preview');
    const previewText = form.querySelector('[data-scheduled-preview-text]');
    const slTpSection = form.querySelector('[data-scheduled-sl-tp-section]');
    const slTpFields = form.querySelector('[data-scheduled-sl-tp-fields]');
    const slTpEnabled = document.getElementById('botScheduledSlTpEnabled');
    const stopLossPercentage = document.getElementById('botScheduledStopLossPercentage');
    const takeProfitPercentage = document.getElementById('botScheduledTakeProfitPercentage');
    const slTpPreviewText = form.querySelector('[data-scheduled-sl-tp-preview]');
    const slTpPreviewBox = slTpPreviewText?.closest('.bot-scheduled-protection-preview');
    const priceUrl = form.getAttribute('data-price-url') || '';
    const symbol = form.getAttribute('data-symbol') || '';
    const isSpot = form.getAttribute('data-is-spot') === '1';
    // SCHEDULED_ACTION_BROWSER_TIMEZONE_V2
    const timezoneInput = document.getElementById('botScheduledTimezone');
    const timezoneLabel = form.querySelector('[data-scheduled-timezone-label]');
    let timezone = form.getAttribute('data-timezone') || 'UTC';

    try {
        const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (browserTimezone) {
            timezone = browserTimezone;
        }
    } catch (error) {
        // Keep the server/account timezone as the fallback.
    }

    if (timezoneInput) {
        timezoneInput.value = timezone;
    }
    if (timezoneLabel) {
        timezoneLabel.textContent = timezone;
    }
    form.setAttribute('data-timezone', timezone);
    let currentPrice = null;
    let priceLoading = false;

    function isPriceTrigger() {
        return triggerType && triggerType.value !== 'datetime';
    }

    function formatPrice(value) {
        if (!Number.isFinite(value)) {
            return '--';
        }

        return value.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 8,
        });
    }

    function selectedActionLabel() {
        if (!action) {
            return 'Action';
        }

        if (action.value === 'close') {
            return 'Close position';
        }

        if (isSpot) {
            return 'Open position';
        }

        return `Open ${positionType?.value || 'long'}`;
    }

    function percentageTriggerState() {
        const trigger = triggerType?.value || '';
        const applies = trigger === 'price_increase_percentage' || trigger === 'price_decrease_percentage';
        const isDecrease = trigger === 'price_decrease_percentage';
        const raw = percentage?.value?.trim() || '';
        const value = Number.parseFloat(raw);
        const label = isDecrease ? 'Price fall (%)' : 'Price rise (%)';
        const guidance = isDecrease
            ? 'Enter 1 for a 1% fall. The number must be below 100.'
            : 'Enter 1 for a 1% rise. Maximum: 1,000%. To use a price such as 80,000, choose “When the price reaches a target”.';

        if (!applies) {
            return { applies, valid: true, value: null, label, guidance, max: 1000, message: '' };
        }

        if (raw === '' || !Number.isFinite(value)) {
            return {
                applies,
                valid: false,
                value: null,
                label,
                guidance,
                max: isDecrease ? 99.9999 : 1000,
                message: `Enter how much the price should ${isDecrease ? 'fall' : 'rise'}.`,
            };
        }

        if (value <= 0) {
            return { applies, valid: false, value, label, guidance, max: isDecrease ? 99.9999 : 1000, message: 'Enter a number greater than 0.' };
        }

        if (isDecrease && value >= 100) {
            return {
                applies,
                valid: false,
                value,
                label,
                guidance,
                max: 99.9999,
                message: 'A price cannot fall by 100% or more. Enter a number below 100.',
            };
        }

        if (!isDecrease && value > 1000) {
            return {
                applies,
                valid: false,
                value,
                label,
                guidance,
                max: 1000,
                message: 'This is above the 1,000% limit. If you meant a price such as 80,000, choose “When the price reaches a target”.',
            };
        }

        return { applies, valid: true, value, label, guidance, max: isDecrease ? 99.9999 : 1000, message: '' };
    }

    function syncPercentageField(state) {
        if (!percentage) {
            return;
        }

        percentage.max = String(state.max);
        percentage.setCustomValidity(state.applies && !state.valid ? state.message : '');
        percentage.classList.toggle('is-invalid', state.applies && !state.valid);
        percentage.setAttribute('aria-invalid', state.applies && !state.valid ? 'true' : 'false');

        if (percentageLabel) {
            percentageLabel.textContent = state.label;
        }
        if (percentageGuidance) {
            percentageGuidance.textContent = state.applies && !state.valid ? state.message : state.guidance;
            percentageGuidance.classList.toggle('is-error', state.applies && !state.valid);
        }
    }

    function estimatedScheduledEntryPrice() {
        const trigger = triggerType?.value || '';

        if (trigger === 'target_price') {
            const target = Number.parseFloat(targetPrice?.value || '');
            return Number.isFinite(target) && target > 0 ? target : null;
        }

        if (trigger !== 'price_increase_percentage' && trigger !== 'price_decrease_percentage') {
            return null;
        }

        const percentageState = percentageTriggerState();
        if (!Number.isFinite(currentPrice) || !percentageState.valid || percentageState.value === null) {
            return null;
        }

        const pct = percentageState.value;
        const multiplier = trigger === 'price_increase_percentage'
            ? 1 + (pct / 100)
            : 1 - (pct / 100);
        const target = currentPrice * multiplier;

        return target > 0 ? target : null;
    }

    function updateSlTpPreview() {
        if (!slTpPreviewText) {
            return;
        }

        const stopLossRaw = stopLossPercentage?.value?.trim() || '';
        const takeProfitRaw = takeProfitPercentage?.value?.trim() || '';
        const stopLoss = Number.parseFloat(stopLossRaw);
        const takeProfit = Number.parseFloat(takeProfitRaw);
        const hasValidStopLoss = Number.isFinite(stopLoss) && stopLoss > 0 && stopLoss < 100;
        const hasValidTakeProfit = Number.isFinite(takeProfit) && takeProfit > 0 && takeProfit <= 1000;
        const isLong = isSpot || (positionType?.value || 'long') !== 'short';

        function show(message, isError = false) {
            slTpPreviewText.textContent = message;
            slTpPreviewBox?.classList.toggle('is-error', isError);
        }

        if ((stopLossRaw && !hasValidStopLoss) || (takeProfitRaw && !hasValidTakeProfit)) {
            show('Stop-Loss must be below 100%. Take-Profit can be up to 1,000%.', true);
            return;
        }

        if (!hasValidStopLoss && !hasValidTakeProfit) {
            show('Enter one or both values to see the protection prices.');
            return;
        }

        if (!isLong && hasValidTakeProfit && takeProfit >= 100) {
            show('For a Short position, Take-Profit must be below 100% so the target price stays above zero.', true);
            return;
        }

        const entryEstimate = estimatedScheduledEntryPrice();
        const levels = [];

        // Presentation-only estimate. BotSlTpService calculates the authoritative
        // protection levels from the position's actual exchange fill.
        if (hasValidStopLoss) {
            const direction = isLong ? 'below' : 'above';
            const price = entryEstimate === null
                ? null
                : entryEstimate * (isLong ? 1 - (stopLoss / 100) : 1 + (stopLoss / 100));
            levels.push(price === null
                ? `Stop-Loss ${stopLoss}% ${direction} entry`
                : `Stop-Loss: ${formatPrice(price)} (${stopLoss}% ${direction} entry)`);
        }

        if (hasValidTakeProfit) {
            const direction = isLong ? 'above' : 'below';
            const price = entryEstimate === null
                ? null
                : entryEstimate * (isLong ? 1 + (takeProfit / 100) : 1 - (takeProfit / 100));
            levels.push(price === null
                ? `Take-Profit ${takeProfit}% ${direction} entry`
                : `Take-Profit: ${formatPrice(price)} (${takeProfit}% ${direction} entry)`);
        }

        const basis = entryEstimate === null
            ? `For a ${isLong ? 'Long' : 'Short'} position: `
            : `Based on an estimated entry of ${formatPrice(entryEstimate)}: `;
        show(`${basis}${levels.join(' · ')}. Final prices use the actual fill; a blank field stays off.`);
    }

    function eligibleAccountBoxes() {
        return scopeCheckboxes.filter((checkbox) =>
            action?.value !== 'close' || checkbox.getAttribute('data-scheduled-close-eligible') === '1');
    }

    function filterAccountRows() {
        const query = (accountSearch?.value || '').trim().toLocaleLowerCase();
        let visible = 0;
        accountRows.forEach((row) => {
            const checkbox = row.querySelector?.('[data-scheduled-target-choice]')
                || scopeCheckboxes.find((box) => box.closest('[data-scheduled-target-item]') === row);
            const allowed = !checkbox || action?.value !== 'close'
                || checkbox.getAttribute('data-scheduled-close-eligible') === '1';
            const matches = allowed && (!query || row.textContent.toLocaleLowerCase().includes(query));
            row.classList.toggle('d-none', !matches);
            if (matches) visible++;
        });
        searchEmpty?.classList.toggle('d-none', visible !== 0);
        if (searchEmpty) searchEmpty.textContent = visible === 0
            ? (query ? 'No eligible accounts match your search.' : 'No eligible accounts for this action.')
            : '';
    }

    function syncScope() {
        const selected = scopeSelect?.value === 'selected';
        const isClose = action?.value === 'close';
        const eligibleBoxes = eligibleAccountBoxes();
        const eligibleSet = new Set(eligibleBoxes);
        scopeChoices?.classList.toggle('d-none', !selected);
        scopeCheckboxes.forEach((checkbox) => {
            const eligible = eligibleSet.has(checkbox);
            if (!eligible) checkbox.checked = false;
            checkbox.disabled = !selected || !eligible;
        });
        filterAccountRows();
        const count = selected ? eligibleBoxes.filter((box) => box.checked).length : eligibleBoxes.length;
        const total = eligibleBoxes.length;
        const legacyAccount = scopeCheckboxes.length === 0;
        const maySubmit = legacyAccount ? (isClose ? legacyCloseEligible : canScheduleOpen)
            : total > 0 && (!selected || count > 0) && (!isClose ? canScheduleOpen : true);
        if (scopeCount) scopeCount.textContent = scopeCheckboxes.length === 0
            ? 'Legacy account'
            : `${count} of ${total} ${isClose ? 'open' : 'enabled'} account${total === 1 ? '' : 's'}`;
        scopeSelect?.setCustomValidity(selected && count === 0 ? 'Select at least one eligible execution account.' : '');
        if (allScopeOption) allScopeOption.textContent = isClose ? 'All accounts with open positions' : 'All enabled accounts';
        if (scopeGuidance) scopeGuidance.textContent = isClose
            ? 'Only accounts with eligible open positions can be scheduled to CLOSE. Original positions are bound when saved.'
            : selected
                ? 'Only checked accounts execute. The entire bot must be flat before scheduled OPEN.'
                : 'All enabled accounts execute when the entire bot is flat. The account list freezes on save.';
        if (footerScope) footerScope.textContent = scopeCheckboxes.length === 0
            ? 'Connected account · one-time action'
            : selected
                ? `${count} selected of ${total} eligible accounts`
                : `${total} ${isClose ? 'open' : 'enabled'} account${total === 1 ? '' : 's'} · all included`;
        if (liveWarning && total > 0) {
            const hasLive = eligibleBoxes.some((checkbox) =>
                (!selected || checkbox.checked) && checkbox.getAttribute('data-scheduled-target-live') === '1');
            liveWarning.classList.toggle('d-none', !hasLive);
        }
        if (positionBindingNote) positionBindingNote.classList.toggle('d-none', !isClose);
        if (eligibilityNote) eligibilityNote.textContent = isClose
            ? (total > 0 || (legacyAccount && legacyCloseEligible) ? `CLOSE is available for ${total} account${total === 1 ? '' : 's'} with eligible open positions.` : 'No eligible open positions are available to schedule for CLOSE.')
            : (canScheduleOpen ? 'The bot is flat. Schedule OPEN on one or more enabled accounts.' : 'Scheduled OPEN is blocked until every bot position is closed and all pending orders/reconciliation are resolved.');
        if (submitButton) submitButton.disabled = !maySubmit;
    }

    function updatePreview() {
        syncScope();
        const trigger = triggerType?.value || '';

        const isCloseAction = action?.value === 'close';
        const hidesDirection = isSpot || isCloseAction;

        if (positionTypeSection) {
            positionTypeSection.classList.toggle('d-none', hidesDirection);
        }

        slTpSection?.classList.toggle('d-none', isCloseAction);
        if (slTpEnabled) {
            slTpEnabled.disabled = isCloseAction;
        }

        const protectionEnabled = !isCloseAction && Boolean(slTpEnabled?.checked);
        slTpFields?.classList.toggle('d-none', !protectionEnabled);
        if (stopLossPercentage) {
            stopLossPercentage.disabled = !protectionEnabled;
        }
        if (takeProfitPercentage) {
            takeProfitPercentage.disabled = !protectionEnabled;
        }

        updateSlTpPreview();

        // SCHEDULED_ACTION_UI_POLISH_V3
        // Keep the modal grid balanced when Close Position hides Direction.
        if (actionSection) {
            actionSection.classList.toggle('col-12', hidesDirection);
            actionSection.classList.toggle('col-md-6', !hidesDirection);
        }

        const percentageTrigger = trigger === 'price_increase_percentage' || trigger === 'price_decrease_percentage';
        const percentageState = percentageTriggerState();
        percentageSection?.classList.toggle('d-none', !percentageTrigger);
        percentageGuidanceSection?.classList.toggle('d-none', !percentageTrigger);
        targetSection?.classList.toggle('d-none', trigger !== 'target_price');
        datetimeSection?.classList.toggle('d-none', trigger !== 'datetime');
        currentPriceSection?.classList.toggle('d-none', trigger === 'datetime');

        if (percentage) {
            percentage.required = percentageTrigger;
            percentage.disabled = !percentageTrigger;
        }
        syncPercentageField(percentageState);
        if (targetPrice) {
            targetPrice.required = trigger === 'target_price';
            targetPrice.disabled = trigger !== 'target_price';
        }
        if (scheduledFor) {
            scheduledFor.required = trigger === 'datetime';
            scheduledFor.disabled = trigger !== 'datetime';
        }
        if (positionType) {
            positionType.required = !isSpot && action?.value === 'open';
        }

        if (!previewText) {
            return;
        }

        previewBox?.classList.remove('is-error');

        if (trigger === 'datetime') {
            previewText.textContent = scheduledFor?.value
                ? `${selectedActionLabel()} at ${scheduledFor.value.replace('T', ' ')} (${timezone}).`
                : `Choose a future date and time in ${timezone}.`;
            return;
        }

        if (percentageTrigger && !percentageState.valid) {
            previewBox?.classList.add('is-error');
            previewText.textContent = percentageState.message;
            return;
        }

        if (!Number.isFinite(currentPrice)) {
            previewText.textContent = priceLoading
                ? 'Loading the current price from the configured exchange…'
                : 'Current exchange price is unavailable.';
            return;
        }

        if (trigger === 'target_price') {
            const target = Number.parseFloat(targetPrice?.value || '');
            previewText.textContent = Number.isFinite(target) && target > 0
                ? `${selectedActionLabel()} when ${symbol} reaches or crosses ${formatPrice(target)}. Current: ${formatPrice(currentPrice)}.`
                : 'Enter a target price different from the current market price.';
            return;
        }

        const pct = percentageState.value;

        const multiplier = trigger === 'price_increase_percentage'
            ? 1 + (pct / 100)
            : 1 - (pct / 100);
        const target = currentPrice * multiplier;
        const direction = trigger === 'price_increase_percentage' ? 'rises' : 'falls';

        previewText.textContent = `${selectedActionLabel()} when ${symbol} ${direction} ${pct}% from ${formatPrice(currentPrice)} to ${formatPrice(target)}.`;
    }

    async function refreshPrice() {
        if (!priceUrl || priceLoading || !isPriceTrigger()) {
            updatePreview();
            return;
        }

        priceLoading = true;
        currentPrice = null;
        if (currentPriceValue) {
            currentPriceValue.textContent = 'Loading…';
        }
        updatePreview();

        try {
            const response = await fetch(priceUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const payload = await response.json();

            if (!response.ok || payload.success !== true) {
                throw new Error(payload.message || 'Unable to read current price.');
            }

            const parsedPrice = Number.parseFloat(payload.price);
            currentPrice = Number.isFinite(parsedPrice) && parsedPrice > 0 ? parsedPrice : null;

            if (currentPriceValue) {
                currentPriceValue.textContent = currentPrice
                    ? `${formatPrice(currentPrice)} (${payload.mode || ''})`
                    : 'Unavailable';
            }
        } catch (error) {
            currentPrice = null;
            if (currentPriceValue) {
                currentPriceValue.textContent = 'Unavailable';
            }
            if (typeof toastr !== 'undefined') {
                toastr.error(error.message || 'Unable to read the current exchange price.');
            }
        } finally {
            priceLoading = false;
            updatePreview();
        }
    }

    [action, scopeSelect, ...scopeCheckboxes, positionType, triggerType, percentage, targetPrice, scheduledFor, slTpEnabled, stopLossPercentage, takeProfitPercentage].forEach(function (element) {
        element?.addEventListener('input', updatePreview);
        element?.addEventListener('change', function () {
            updatePreview();

            if (element === triggerType && isPriceTrigger() && !Number.isFinite(currentPrice)) {
                refreshPrice();
            }
        });
    });

    accountSearch?.addEventListener('input', filterAccountRows);
    selectShown?.addEventListener('click', function () {
        scopeCheckboxes.forEach((checkbox) => {
            if (!checkbox.closest('[data-scheduled-target-item]')?.classList.contains('d-none')) {
                checkbox.checked = true;
            }
        });
        updatePreview();
    });
    clearAll?.addEventListener('click', function () {
        scopeCheckboxes.forEach((checkbox) => { checkbox.checked = false; });
        updatePreview();
    });

    modal.addEventListener('shown.bs.modal', function () {
        updatePreview();
        refreshPrice();
    });

    updatePreview();
}
