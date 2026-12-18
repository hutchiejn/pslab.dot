function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
        return;
    }

    callback();
}

function copyText(value) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(value);
    }

    return Promise.reject(new Error('Clipboard API unavailable'));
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
    const resolvedGrid = document.getElementById('resolvedGrid');
    const messageSection = document.getElementById('messageSection');
    const detailsMessage = document.getElementById('detailsMessage');
    const payloadLabel = document.getElementById('payloadLabel');

    document.addEventListener('click', function (event) {
        const detailsButton = event.target.closest('.btn-details');

        if (detailsButton) {
            const title = detailsButton.getAttribute('data-title') || '';
            const rawData = detailsButton.getAttribute('data-json') || '';
            const detailMessage = detailsButton.getAttribute('data-message') || '';
            const resolvedDataRaw = detailsButton.getAttribute('data-resolved');

            if (modalTitle) {
                modalTitle.textContent = title;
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

            if (resolvedSection && resolvedGrid && payloadLabel) {
                if (resolvedDataRaw) {
                    const resolved = JSON.parse(resolvedDataRaw);

                    resolvedGrid.innerHTML = Object.entries(resolved).map(function ([key, value]) {
                        let valueClass = 'bot-panel-title';
                        const lowerValue = String(value).toLowerCase();

                        if (lowerValue === 'long' || lowerValue === 'buy') {
                            valueClass = 'text-success';
                        }

                        if (lowerValue === 'short' || lowerValue === 'sell') {
                            valueClass = 'text-danger';
                        }

                        if (lowerValue === 'open') {
                            valueClass = 'text-accent';
                        }

                        return `
                            <div class="col-6 col-md-3">
                                <div class="text-muted small mb-1" style="text-transform: uppercase; letter-spacing: 0.5px; font-size: 10px;">${key}</div>
                                <div class="fw-bold ${valueClass}">${value || 'N/A'}</div>
                            </div>
                        `;
                    }).join('');

                    resolvedSection.classList.remove('d-none');
                    payloadLabel.textContent = 'Incoming Payload (Source)';
                } else {
                    resolvedSection.classList.add('d-none');
                    payloadLabel.textContent = 'Technical Response Data';
                }
            }

            if (modalCode) {
                if (rawData.trim() === '') {
                    modalCode.textContent = 'No technical payload captured for this event.';
                } else {
                    try {
                        const data = JSON.parse(rawData);
                        modalCode.textContent = JSON.stringify(data, null, 4);
                    } catch (error) {
                        modalCode.textContent = rawData;
                    }
                }
            }

            modal.show();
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

    new window.Chart(chartCanvas.getContext('2d'), {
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
}

function initBotCharts() {
    if (window.pslBotChartsReady) {
        return;
    }

    window.pslBotChartsReady = true;

    initHistoryChart('botClosedPnlChart');
    initHistoryChart('botCumulativePnlChart');
    initHistoryChart('botInitialMarginChart');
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
    const panes = Array.from(document.querySelectorAll('.bot-tab-content .tab-pane'));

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
        });
    });
}

function initBotPerformanceBreakdownTabs() {
    if (window.pslBotPerformanceBreakdownTabsReady) {
        return;
    }

    const performancePane = document.getElementById('bot-performance-breakdown-pane');
    const breakdownNav = document.getElementById('botBreakdownTabNav');
    const breakdownContent = document.getElementById('botBreakdownTabContent');

    if (!performancePane || !breakdownNav || !breakdownContent) {
        return;
    }

    const triggers = Array.from(breakdownNav.querySelectorAll('[data-bs-toggle="tab"]'));
    const panes = Array.from(breakdownContent.querySelectorAll('.tab-pane'));

    if (triggers.length === 0 || panes.length === 0) {
        return;
    }

    window.pslBotPerformanceBreakdownTabsReady = true;

    function refreshLoaders() {
        if (typeof window.initializeTableLoaders === 'function') {
            window.initializeTableLoaders();
        }

        if (typeof window.initializePerformanceTableLoaders === 'function') {
            window.initializePerformanceTableLoaders();
        }
    }

    function syncActiveBreakdownPane(preferredTrigger) {
        const activeTrigger = preferredTrigger || triggers.find(function (trigger) {
            return trigger.classList.contains('active');
        }) || triggers[0];

        const targetSelector = activeTrigger.getAttribute('data-bs-target') || '';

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

        window.requestAnimationFrame(refreshLoaders);
    }

    syncActiveBreakdownPane();

    const performanceTrigger = document.querySelector('[data-bs-target="#bot-performance-breakdown-pane"]');

    if (performanceTrigger) {
        performanceTrigger.addEventListener('shown.bs.tab', function () {
            window.requestAnimationFrame(function () {
                syncActiveBreakdownPane();
            });
        });
    }

    triggers.forEach(function (trigger) {
        trigger.addEventListener('shown.bs.tab', function () {
            syncActiveBreakdownPane(trigger);
        });
    });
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

function initBotStatusConfirmAction() {
    if (window.pslBotStatusConfirmReady) {
        return;
    }

    const submitButton = document.querySelector('[data-bot-status-submit="true"]');
    const targetFormId = submitButton ? submitButton.getAttribute('form') : '';
    const targetForm = targetFormId ? document.getElementById(targetFormId) : null;

    if (!submitButton || !targetForm) {
        return;
    }

    window.pslBotStatusConfirmReady = true;

    targetForm.addEventListener('submit', function (event) {
        if (targetForm.dataset.isSubmitting === 'true') {
            event.preventDefault();
            return;
        }

        targetForm.dataset.isSubmitting = 'true';
        submitButton.disabled = true;
        submitButton.setAttribute('aria-disabled', 'true');

        const processingText = submitButton.getAttribute('data-processing-text');

        if (processingText) {
            submitButton.textContent = processingText;
        }
    });
}

function initBotClosePositionAction() {
    if (window.pslBotClosePositionReady) {
        return;
    }

    const submitButton = document.querySelector('[data-bot-close-position-submit="true"]');
    const triggerButtons = Array.from(document.querySelectorAll('[data-bot-close-position-trigger="true"]'));
    const targetFormId = submitButton ? submitButton.getAttribute('form') : '';
    const targetForm = targetFormId ? document.getElementById(targetFormId) : null;

    if (!submitButton || !targetForm) {
        return;
    }

    window.pslBotClosePositionReady = true;

    targetForm.addEventListener('submit', function (event) {
        if (targetForm.dataset.isSubmitting === 'true') {
            event.preventDefault();
            return;
        }

        targetForm.dataset.isSubmitting = 'true';
        submitButton.disabled = true;
        submitButton.setAttribute('aria-disabled', 'true');

        const processingText = submitButton.getAttribute('data-processing-text') || 'Processing...';
        submitButton.textContent = processingText;

        triggerButtons.forEach(function (triggerButton) {
            triggerButton.disabled = true;
            triggerButton.setAttribute('aria-disabled', 'true');
            triggerButton.textContent = triggerButton.getAttribute('data-processing-text') || processingText;
        });
    });
}

onReady(function () {
    initBotDetailsModal();
    initBotTabs();
    initBotPerformanceBreakdownTabs();
    initBotCharts();
    initBotMoreMetricsToggle();
    initBotStatusConfirmAction();
    initBotClosePositionAction();
});
