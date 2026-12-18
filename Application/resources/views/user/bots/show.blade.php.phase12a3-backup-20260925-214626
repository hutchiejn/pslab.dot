@extends('user.layouts.app')

@php
    $botTimezoneService = app(\App\Services\UserTimezoneService::class);
    $formatBotDate = function ($date) use ($botTimezoneService) {
        return $botTimezoneService->formatDateForUser($date, authUser()) ?? '--';
    };

    if ($bot->status) {
        $statusClass = 'bot-badge-active';
        $statusLabel = 'Active';
    } else {
        $statusClass = 'bot-badge-paused';
        $statusLabel = 'Paused';
    }
    $summaryCumulativePnl = (float) ($botPerformanceBreakdown['summary_cumulative_pnl'] ?? $bot->cumulative_pnl);
    $summaryTotalTrades = (int) ($botPerformanceBreakdown['summary_total_trades'] ?? $bot->total_trades);
    $summaryTotalWins = (int) ($botPerformanceBreakdown['summary_total_wins'] ?? $bot->total_wins);
    $summaryTotalLosses = (int) ($botPerformanceBreakdown['summary_total_losses'] ?? $bot->total_losses);
    $summaryWinRate = array_key_exists('summary_win_rate', $botPerformanceBreakdown)
        ? $botPerformanceBreakdown['summary_win_rate']
        : ($summaryTotalTrades > 0 ? (($summaryTotalWins / $summaryTotalTrades) * 100) : null);
    $pnlColor = $summaryCumulativePnl > 0 ? 'text-success' : ($summaryCumulativePnl < 0 ? 'text-danger' : '');
    $isSpotBot = \App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($bot);
    $isAwaitingFlatSync = $bot->position_sync_state === \App\Models\Bot::POSITION_SYNC_AWAITING_FLAT;
    $awaitingFlatLabel = $bot->inherited_position_type
        ? ' for inherited ' . $bot->inherited_position_type . ' position'
        : '';
    $closeButtonLabel = $isSpotBot ? 'Sell Full Spot Balance' : 'Close Position';
    $closeConfirmText = $isSpotBot
        ? 'Sell the full available base balance for ' . $bot->symbol . ' on the connected Spot account?'
        : 'Force close the current open position on the exchange?';
    $closeConfirmTitle = $isSpotBot ? 'Sell Full Spot Balance?' : 'Close Position?';
    $closeConfirmButtonText = $isSpotBot ? 'Yes, Sell Full Balance' : 'Yes, Close Position';
    $hasReviewedMarginMode = $bot->hasReviewedMarginMode();
    $marginModeLabel = $bot->usesCrossMargin()
        ? 'Cross'
        : ($bot->usesIsolatedMargin() ? 'Isolated' : null);
    $scaleInDirection = strtolower((string) $bot->activePosition?->type);
    $scaleInDirectionLabel = ucfirst($scaleInDirection ?: 'position');
    $scaleInDirectionClass = $scaleInDirection === 'short' ? 'bot-direction-short' : 'bot-direction-long';
    $statusActionLabel = $bot->status ? 'Pause' : 'Resume';
    $statusActionRoute = $bot->status ? route('user.bots.pause', $bot) : route('user.bots.resume', $bot);
    $statusActionFormId = $bot->status ? 'pauseBotForm' : 'resumeBotForm';
    $statusActionButtonClass = $bot->status ? 'btn btn-warning btn-sm' : 'btn btn-success btn-sm';
    $pauseWillClosePosition = $pauseWillClosePosition ?? ($bot->status && ($bot->activePosition || $isAwaitingFlatSync));
    $statusActionConfirmTitle = $bot->status ? 'Pause Bot?' : 'Resume Bot?';
    $statusActionConfirmBody = $bot->status
        ? ($pauseWillClosePosition
            ? 'Pause this bot now? It currently has an open position. Continuing will close that position first, then pause the bot. TradingView alerts will stop being processed until you resume it again.'
            : 'Pause this bot now? TradingView alerts will stop being processed until you resume it again.')
        : 'Resume this bot now? TradingView alerts can be processed again as soon as activation checks finish.';
    $statusActionConfirmButtonClass = 'btn btn-primary';
    $statusActionConfirmButtonText = $bot->status
        ? ($pauseWillClosePosition ? 'Yes, Close Position and Pause' : 'Yes, Pause Bot')
        : 'Yes, Resume Bot';
    $botModeLabel = $bot->is_live ? 'Live' : 'Testnet';
    $botModeBadgeClass = $bot->is_live ? 'bot-badge-active' : 'bot-badge-draft';
    $positionSize = (float) $bot->order_size;
    $effectiveMarginUsed = $isSpotBot ? $positionSize : ($positionSize / max(1, (int) $bot->leverage));
    $marginUsed = isset($manualInitialMargin)
        ? (float) $manualInitialMargin
        : $effectiveMarginUsed;
    $isCompounding = strtolower((string) $bot->investment_type) === 'compounding';
    $compoundingPercentage = max(0, min(100, (float) ($bot->compounding_percentage ?? 0)));
    $compoundingRate = $compoundingPercentage / 100;
    $samplePositiveNetPnl = 10.0;
    $sampleNegativeNetPnl = -8.0;
    $nextMarginPositive = $marginUsed + ($samplePositiveNetPnl * $compoundingRate);
    $nextMarginNegative = $marginUsed + ($sampleNegativeNetPnl * $compoundingRate);
    $nextPositionSizePositive = $isSpotBot
        ? $nextMarginPositive
        : ($nextMarginPositive * max(1, (int) $bot->leverage));
    $nextPositionSizeNegative = $isSpotBot
        ? $nextMarginNegative
        : ($nextMarginNegative * max(1, (int) $bot->leverage));
    $closedPnlChartLabels = $closedPnlHistory['labels'] ?? [];
    $closedPnlChartValues = $closedPnlHistory['values'] ?? [];
    $cumulativePnlChartValues = $closedPnlHistory['cumulative_values'] ?? [];
    $closedPnlEntries = $closedPnlHistory['entries'] ?? [];
    $initialMarginLabels = $initialMarginChart['labels'] ?? [];
    $initialMarginValues = $initialMarginChart['values'] ?? [];
    $compoundingMarginLabels = $compoundingMarginChart['labels'] ?? [];
    $compoundingMarginValues = $compoundingMarginChart['values'] ?? [];
    $leverageChartLabels = $leverageChart['labels'] ?? [];
    $leverageChartValues = $leverageChart['values'] ?? [];
    $activePnlSnapshot = $botDetailSnapshot['active_position'] ?? null;
    $trackedPnlHistory = $botDetailSnapshot['pnl_history'] ?? [];
    $hasTrackedActivePosition = (bool) ($botDetailSnapshot['has_active_position'] ?? false);
    $calculatedAt = $activePnlSnapshot['calculated_at'] ?? null;
    $currentUnrealizedPnl = (float) ($activePnlSnapshot['unrealized_pnl'] ?? 0);
    $currentUnrealizedPnlTone = $currentUnrealizedPnl > 0 ? 'text-success' : ($currentUnrealizedPnl < 0 ? 'text-danger' : 'bot-muted');
    $currentUnrealizedRoi = isset($activePnlSnapshot['unrealized_roi_percentage'])
        ? (float) $activePnlSnapshot['unrealized_roi_percentage']
        : null;
    $currentUnrealizedRoiTone = $currentUnrealizedRoi > 0 ? 'text-success' : ($currentUnrealizedRoi < 0 ? 'text-danger' : 'bot-muted');
@endphp

@section('title', $bot->name)
@section('back', route('user.bots.index'))

@section('content')
    <div class="bot-ui">
        @php
            $botExchange = $bot->exchangeApiKey->exchange ?? null;
            $botExchangeName = $botExchange->name ?? 'Unknown Exchange';
        @endphp
        <div class="bot-hero">
            <div class="d-flex align-items-center gap-3">
                <div class="symbol-icon-wrapper flex-shrink-0">
                    @if($botSymbolInfo && $botSymbolInfo->logo_url)
                        <img src="{{ $botSymbolInfo->logo_url }}" alt="{{ $bot->symbol }}" class="bot-symbol-logo rounded-circle shadow-sm" width="44" height="44">
                    @else
                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 44px; height: 44px; font-size: 16px; font-weight: 700;">
                            {{ substr($bot->symbol, 0, 1) }}
                        </div>
                    @endif
                </div>
                <div>
                    <span class="bot-eyebrow">
                        <i class="fas fa-robot"></i> {{ $bot->symbol }}
                        <span class="d-inline-flex align-items-center gap-2">
                            <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i>
                            @if($botExchange && $botExchange->logo_url)
                                <img src="{{ $botExchange->logo_url }}" alt="{{ $botExchangeName }}" class="rounded-circle shadow-sm" width="18" height="18">
                            @else
                                <span class="rounded-circle bg-secondary d-inline-flex align-items-center justify-content-center text-white shadow-sm" style="width: 18px; height: 18px; font-size: 10px; font-weight: 700;">
                                    {{ substr($botExchangeName, 0, 1) }}
                                </span>
                            @endif
                            <span>{{ $botExchangeName }}</span>
                        </span>
                    </span>
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                        <h5 class="mb-0">{{ $bot->name }}</h5>
                        <span class="bot-badge {{ $botModeBadgeClass }}">{{ $botModeLabel }}</span>
                    </div>
                    <p class="mb-0">Review webhook setup, recent bot activity, and position history for this bot.</p>
                </div>
            </div>
            <div class="bot-card-actions">
                <a href="{{ route('user.operations.index', ['bot' => $bot->hash]) }}" class="btn btn-light btn-sm">
                    <i class="fas fa-tasks me-1"></i>Operations
                </a>
                <span class="bot-badge {{ $statusClass }}">{{ $statusLabel }}</span>
                <form id="{{ $statusActionFormId }}" action="{{ $statusActionRoute }}" method="POST" data-ajax-submit>
                    @csrf
                    <button
                        type="button"
                        class="{{ $statusActionButtonClass }}"
                        data-bs-toggle="modal"
                        data-bs-target="#botStatusConfirmModal">{{ $statusActionLabel }}</button>
                </form>
                @if ($canOpenPosition)
                    <button
                        type="button"
                        class="btn btn-success btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#botOpenPositionModal">Open Position</button>
                @endif
                @if ($canClosePosition)
                    <form
                        id="botClosePositionForm"
                        action="{{ route('user.bots.close-position', $bot) }}"
                        method="POST"
                        data-bot-close-position-form="true" data-ajax-submit>
                        @csrf
                        <button
                            type="button"
                            class="btn btn-danger btn-sm"
                            data-bot-close-position-trigger="true"
                            data-bs-toggle="modal"
                            data-bs-target="#botClosePositionConfirmModal"
                            data-processing-text="Processing...">{{ $closeButtonLabel }}</button>
                    </form>
                @endif
                @if ($showScaleInAction ?? $canScaleIn)
                    <form
                        id="botScaleInForm"
                        action="{{ route('user.bots.scale-in', $bot) }}"
                        method="POST" data-ajax-submit>
                        @csrf
                        <input type="hidden" name="scale_in_request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        @if ($scaleInProtectionLocked ?? false)
                            <span
                                class="d-inline-block"
                                title="Scale-In is temporarily locked while SL/TP protection is being reconciled.">
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    disabled
                                    aria-disabled="true">Scale In</button>
                            </span>
                        @else
                            <button
                                type="button"
                                class="btn btn-outline-primary btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#botScaleInModal">Scale In</button>
                        @endif
                    </form>
                @endif
                @if ($canScheduleActions ?? false)
                    {{-- SCHEDULED_ACTION_UI_POLISH_V3 --}}
                    <button
                        type="button"
                        class="btn btn-scheduled-action btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#botScheduleActionModal">Schedule Action</button>
                @endif
                <div class="dropdown">
                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="botActionsDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        Actions
                    </button>
                    <div class="dropdown-menu dropdown-menu-dark dropdown-menu-end" aria-labelledby="botActionsDropdown">
                        <a href="{{ route('user.bots.logs', $bot) }}" class="dropdown-item">View Logs</a>
                        @if (!$bot->is_child_bot && ($canShareBots ?? false))
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#botDuplicateConfirmModal">
                                Duplicate
                            </button>
                        @endif
                        <a href="{{ route('user.bots.edit', $bot) }}" class="dropdown-item">Edit</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="bot-panel bot-scheduled-actions-panel mt-3 mb-4">
            <div class="bot-panel-header bot-scheduled-actions-header">
                <button
                    type="button"
                    class="bot-scheduled-actions-toggle"
                    data-bs-toggle="collapse"
                    data-bs-target="#botScheduledActionsCollapse"
                    aria-expanded="true"
                    aria-controls="botScheduledActionsCollapse">
                    <span>
                        <span class="bot-panel-title d-block mb-1">Scheduled Actions</span>
                        <span class="bot-panel-subtitle d-block">One-time open or close actions waiting for a date/time or market-price trigger.</span>
                    </span>
                    <i class="fas fa-chevron-up bot-scheduled-actions-chevron" aria-hidden="true"></i>
                </button>
                <span class="bot-badge bot-badge-draft bot-scheduled-actions-count">{{ ($pendingScheduledActions ?? collect())->count() }} pending</span>
            </div>
            <div class="collapse show" id="botScheduledActionsCollapse">
                <div class="bot-panel-body">

                    @include('user.bots.partials.scheduled-action-list', [
                        'scheduleItems' => $pendingScheduledActions ?? collect(),
                        'allowCancellation' => true,
                        'showHistoryTime' => false,
                        'emptyTitle' => 'No pending scheduled actions',
                        'emptyMessage' => 'Use Schedule Action to create a one-time open or close trigger.',
                    ])
                </div>
            </div>
        </div>

        @if (!empty($botPerformanceBreakdown['trade_breakdown']))
            <div class="bot-more-metrics-toggle-row d-flex justify-content-end">
                <button
                    id="botMoreMetricsToggle"
                    type="button"
                    class="btn btn-link btn-sm px-0 py-0"
                    data-bs-toggle="collapse"
                    data-bs-target="#botMoreMetricsPanel"
                    aria-expanded="false"
                    aria-controls="botMoreMetricsPanel"
                    data-collapsed-text="Show More Metrics"
                    data-expanded-text="Hide More Metrics">
                    Show More Metrics
                </button>
            </div>
        @endif

        <div class="bot-metric-grid">
            <div class="bot-metric">
                <span class="bot-metric-label">Cumulative P&amp;L</span>
                <span class="bot-metric-value {{ $pnlColor }}">
                    {{ $summaryCumulativePnl > 0 ? '+' : '' }}{{ number_format($summaryCumulativePnl, 2) }} USDT
                </span>
            </div>
            <div class="bot-metric">
                <span class="bot-metric-label">Win Rate</span>
                <span class="bot-metric-value">
                    @if(!is_null($summaryWinRate))
                        {{ number_format((float) $summaryWinRate, 1) }}%
                    @else
                        --
                    @endif
                </span>
            </div>
            <div class="bot-metric">
                <span class="bot-metric-label">Trades</span>
                <span class="bot-metric-value">{{ $summaryTotalTrades }} ({{ $summaryTotalWins }}W / {{ $summaryTotalLosses }}L)</span>
            </div>
        </div>

        @if (!empty($botPerformanceBreakdown['trade_breakdown']))
            <div class="collapse bot-more-metrics-panel" id="botMoreMetricsPanel">
                @include('user.bots.partials.extra-metrics', ['metrics' => $botPerformanceBreakdown, 'formatBotDate' => $formatBotDate])
            </div>
        @endif

        @if ($isAwaitingFlatSync)
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-clock-rotate-left mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Awaiting flat confirmation</strong>
                    <span>This bot was activated while the exchange already had an open position{{ $awaitingFlatLabel }}. New entry alerts stay blocked until that position closes or the account confirms the symbol is flat again.</span>
                    <form action="{{ route('user.bots.confirm-exchange-flat', $bot) }}" method="POST" class="mt-3" data-ajax-submit>
                        @csrf
                        <button type="submit" class="btn btn-outline-warning btn-sm" data-processing-submit data-processing-text="Checking exchange...">
                            Confirm exchange is flat
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if (!$isSpotBot && !$hasReviewedMarginMode)
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Margin mode review required</strong>
                    <span>This futures bot was created before margin mode was required. Open Edit Bot, choose isolated or cross, then save before it can place new entry or reversal trades.</span>
                </div>
            </div>
        @endif

        @if (!empty($exchangeRetirementContext) && ($exchangeRetirementContext['state'] ?? 'active') !== 'active')
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    @if (($exchangeRetirementContext['state'] ?? '') === 'creation_blocked')
                        <strong class="d-block mb-1">{{ $botExchangeName }} retirement countdown</strong>
                        <span>
                            New API keys and bots are disabled for this exchange.
                            @if (!is_null($exchangeRetirementContext['countdown_days'] ?? null))
                                Existing bots can execute for {{ max(0, (int) $exchangeRetirementContext['countdown_days']) }} more day(s).
                            @endif
                        </span>
                    @elseif (($exchangeRetirementContext['state'] ?? '') === 'retired')
                        <strong class="d-block mb-1">{{ $botExchangeName }} is retired</strong>
                        <span>Trading execution is disabled for this exchange. Close any remaining positions manually on the exchange account if needed.</span>
                    @endif
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-xl-4">
                <div class="bot-sidebar-stack">
                    <div class="bot-panel">
                        <div class="bot-panel-header">
                            <div>
                                <h6 class="bot-panel-title mb-1">Bot Setup</h6>
                                <p class="bot-panel-subtitle mb-0">Saved trading rules for this bot.</p>
                            </div>
                        </div>
                        <div class="bot-panel-body">
                            <dl class="bot-kv">
                                <dt>Exchange API</dt>
                                <dd>{{ optional($bot->exchangeApiKey)->name ?: 'Missing API Key' }}</dd>
                                <dt>Behavior</dt>
                                <dd>{{ ucfirst($bot->bot_type) }}</dd>
                                <dt>Investment Type</dt>
                                <dd>{{ $bot->investment_type }}</dd>
                                @if ($isCompounding)
                                    <dt>Compounding Rate</dt>
                                    <dd>{{ number_format($compoundingPercentage, 2) }}%</dd>
                                @endif
                                @if (!$isSpotBot)
                                    <dt>Margin Mode</dt>
                                    <dd>
                                        @if ($hasReviewedMarginMode)
                                            {{ $marginModeLabel }}
                                        @else
                                            <span class="text-warning">Needs review</span>
                                        @endif
                                    </dd>
                                @endif
                                <dt>Margin</dt>
                                <dd>{{ number_format($marginUsed, 2) }} USDT</dd>
                                @if ($isCompounding)
                                    <dt>Compounded Margin</dt>
                                    <dd>{{ number_format($effectiveMarginUsed, 2) }} USDT</dd>
                                @endif
                                <dt>Leverage</dt>
                                <dd>{{ $bot->leverage }}x</dd>
                                <dt>Trading Days</dt>
                                <dd>{{ $tradingDays }} {{ $tradingDays === 1 ? 'Day' : 'Days' }}</dd>
                            </dl>
                            @if ($isCompounding)
                                <div class="bot-callout mt-4" id="compoundingPreviewPanel">
                                    <i class="fas fa-chart-line mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1">Compounding Preview</strong>
                                        <span class="d-block">Based on manual initial margin {{ number_format($marginUsed, 2) }} USDT and compounding rate {{ number_format($compoundingPercentage, 2) }}%.</span>
                                        <span class="d-block mt-1">
                                            If net PnL is +{{ number_format($samplePositiveNetPnl, 2) }}:
                                            next margin = {{ number_format($nextMarginPositive, 2) }} USDT,
                                            next exposure = {{ number_format($nextPositionSizePositive, 2) }} USDT.
                                        </span>
                                        <span class="d-block">
                                            If net PnL is {{ number_format($sampleNegativeNetPnl, 2) }}:
                                            next margin = {{ number_format($nextMarginNegative, 2) }} USDT,
                                            next exposure = {{ number_format($nextPositionSizeNegative, 2) }} USDT.
                                        </span>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    @unless ($bot->is_child_bot)
                    <div class="bot-panel mt-3" id="webhook-setup">
                        <div class="bot-panel-header">
                            <div>
                                <h6 class="bot-panel-title mb-1">TradingView Webhook</h6>
                                <p class="bot-panel-subtitle mb-0">Copy URL and templates, then paste them into TradingView alerts.</p>
                            </div>
                        </div>
                        <div class="bot-panel-body">
                            <form id="rotateWebhookTokenForm" action="{{ route('user.bots.rotate-webhook-token', $bot) }}" method="POST" class="mb-3" data-ajax-submit>
                                @csrf
                                <button type="button"
                                        class="btn btn-bot-details btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#rotateWebhookTokenConfirmModal">
                                    <i class="fas fa-sync-alt me-1"></i>Rotate Webhook Token
                                </button>
                            </form>
                            <div class="form-text mb-3">Rotating the token invalidates the previous webhook URL immediately, so update the webhook in TradingView before sending more alerts.</div>
                            @include('partials.trading-bots.webhook-setup', [
                                'bot' => $bot,
                                'manualTestPayloadsEnabled' => $manualTestPayloadsEnabled,
                            ])
                            @if ($isSpotBot)
                                <div class="bot-callout mt-4">
                                    <i class="fas fa-wallet mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1">Spot close behavior</strong>
                                        <span class="d-block">The manual close button sells the full available base balance for <code>{{ $bot->symbol }}</code>. Spot bots only accept long-entry and long-exit signals.</span>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                    @endunless

                </div>
            </div>

            <div class="col-xl-8">
                <div class="bot-tabs-shell">
                    <div class="bot-tab-list nav" id="botDetailTabs" role="tablist">
                        <button class="bot-tab-trigger active" id="bot-positions-tab" data-bs-toggle="tab" data-bs-target="#bot-positions-pane" type="button" role="tab" aria-controls="bot-positions-pane" aria-selected="true">
                            <span class="bot-tab-icon"><i class="fas fa-layer-group"></i></span>
                            <span>
                                <strong>Positions</strong>
                                <small>Trade history and current state</small>
                            </span>
                        </button>
                        <button class="bot-tab-trigger" id="bot-performance-breakdown-tab" data-bs-toggle="tab" data-bs-target="#bot-performance-breakdown-pane" type="button" role="tab" aria-controls="bot-performance-breakdown-pane" aria-selected="false">
                            <span class="bot-tab-icon"><i class="fas fa-table"></i></span>
                            <span>
                                <strong>Performance Breakdown</strong>
                                <small>Peak, monthly, and yearly trade stats</small>
                            </span>
                        </button>
                        <button class="bot-tab-trigger" id="bot-activity-tab" data-bs-toggle="tab" data-bs-target="#bot-activity-pane" type="button" role="tab" aria-controls="bot-activity-pane" aria-selected="false">
                            <span class="bot-tab-icon"><i class="fas fa-stream"></i></span>
                            <span>
                                <strong>Activity</strong>
                                <small>Webhook and trade events</small>
                            </span>
                        </button>
                        <button class="bot-tab-trigger" id="bot-charts-tab" data-bs-toggle="tab" data-bs-target="#bot-charts-pane" type="button" role="tab" aria-controls="bot-charts-pane" aria-selected="false">
                            <span class="bot-tab-icon"><i class="fas fa-chart-area"></i></span>
                            <span>
                                <strong>Charts</strong>
                                <small>Profit, capital, and leverage history</small>
                            </span>
                        </button>
                        @if (!$bot->is_child_bot)
                            <button class="bot-tab-trigger" id="bot-shares-tab" data-bs-toggle="tab" data-bs-target="#bot-shares-pane" type="button" role="tab" aria-controls="bot-shares-pane" aria-selected="false">
                                <span class="bot-tab-icon"><i class="fas fa-share-nodes"></i></span>
                                <span>
                                    <strong>Shares &amp; Copiers</strong>
                                    <small>{{ $bot->active_copiers_count ?? 0 }} active copier(s)</small>
                                </span>
                            </button>
                            <button class="bot-tab-trigger" id="bot-sltp-tab" data-bs-toggle="tab" data-bs-target="#bot-sltp-pane" type="button" role="tab" aria-controls="bot-sltp-pane" aria-selected="false">
                                <span class="bot-tab-icon"><i class="fas fa-shield-halved"></i></span>
                                <span>
                                    <strong>SL/TP</strong>
                                    <small>Stop-loss and take-profit</small>
                                </span>
                            </button>
                            <button class="bot-tab-trigger" id="bot-schedule-history-tab" data-bs-toggle="tab" data-bs-target="#bot-schedule-history-pane" type="button" role="tab" aria-controls="bot-schedule-history-pane" aria-selected="false">
                                <span class="bot-tab-icon"><i class="fas fa-history"></i></span>
                                <span>
                                    <strong>Schedule History</strong>
                                    <small>{{ $scheduledActionHistory->total() }} past action{{ $scheduledActionHistory->total() === 1 ? '' : 's' }}</small>
                                </span>
                            </button>
                        @endif
                    </div>

                    <div class="tab-content bot-tab-content">
                        <div class="tab-pane fade show active" id="bot-positions-pane" role="tabpanel" aria-labelledby="bot-positions-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Positions</h6>
                                        <p class="bot-panel-subtitle mb-0">Historical and active trading positions.</p>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table bot-table align-middle mb-0" style="table-layout: fixed; width: 100%;">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>{{ $isSpotBot ? 'Price / Quantity' : 'Price / Contracts' }}</th>
                                                <th>Status</th>
                                                <th>Open/Close</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($positions as $position)
                                                @php
                                                    $isPendingExchangeSync = $position->close_status === \App\Models\BotPosition::CLOSE_STATUS_PENDING_SYNC;
                                                    $isCloseSyncFailed = $position->close_status === \App\Models\BotPosition::CLOSE_STATUS_SYNC_FAILED;
                                                    $isUnfinalizedManualClose = $position->close_source === \App\Models\BotPosition::CLOSE_SOURCE_MANUAL_UI
                                                        && is_null($position->close_status)
                                                        && is_null($position->price_exit);
                                                    $isClosed = !$isUnfinalizedManualClose && (!is_null($position->price_exit) || !is_null($position->close_source));
                                                    $isExchangeReconciled = in_array($position->close_source, ['exchange_auto_closed', 'exchange_liquidated'], true) && is_null($position->price_exit);
                                                    $isActivePosition = !$isClosed
                                                        && (int) $position->id === (int) $bot->activePosition?->id;
                                                    $isTrackedOpenPosition = !$isClosed && (int) ($activePnlSnapshot['id'] ?? 0) === (int) $position->id;
                                                    $openPositionPnl = $isTrackedOpenPosition
                                                        ? (float) ($activePnlSnapshot['unrealized_pnl'] ?? $position->pnl)
                                                        : (float) $position->pnl;
                                                    $openPositionPnlTone = $openPositionPnl > 0 ? 'text-success' : ($openPositionPnl < 0 ? 'text-danger' : 'bot-muted');
                                                    $positionDirectionClass = strtolower((string) $position->type) === 'short'
                                                        ? 'bot-direction-short'
                                                        : 'bot-direction-long';
                                                    $closeLabel = $isPendingExchangeSync
                                                        ? 'Awaiting exchange sync'
                                                            : ($isCloseSyncFailed
                                                                ? 'Exchange sync failed'
                                                                : match ($position->close_source) {
                                                                    'manual_ui' => $isUnfinalizedManualClose ? 'Manual close requested' : 'Manual close',
                                                                'exchange_auto_closed' => 'Exchange auto-closed',
                                                                'exchange_liquidated' => 'Exchange liquidated',
                                                                'bot_signal' => 'Bot closed',
                                                                default => $isClosed ? 'Closed' : 'Open',
                                                            });
                                                @endphp
                                                <tr data-bot-position-id="{{ $position->id }}">
                                                    <td>
                                                        <span class="bot-direction-badge {{ $positionDirectionClass }}">{{ ucfirst($position->type) }}</span>
                                                    </td>
                                                    <td>
                                                        <div class="text-nowrap">Entry: {{ rtrim(rtrim(number_format($position->price_entry, 6, '.', ''), '0'), '.') }}</div>
                                                        @if(!is_null($position->price_exit))
                                                            <div class="text-nowrap">Exit: {{ rtrim(rtrim(number_format($position->price_exit, 6, '.', ''), '0'), '.') }}</div>
                                                        @elseif($isPendingExchangeSync)
                                                            <div class="bot-row-meta">Exit: syncing from exchange</div>
                                                        @elseif($isClosed)
                                                            <div class="bot-row-meta">Exit: unavailable</div>
                                                        @endif
                                                        <div class="bot-row-meta">{{ $isSpotBot ? 'Quantity' : 'Contracts' }}: {{ rtrim(rtrim(number_format($position->contracts, 6, '.', ''), '0'), '.') }}</div>
                                                        @if($isActivePosition && !is_null($currentPositionMargin ?? null))
                                                            <div class="text-nowrap mt-1">
                                                                <span class="bot-row-meta">Current margin:</span>
                                                                <span class="bot-row-value small">{{ number_format($currentPositionMargin, 2) }} USDT</span>
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div data-bot-position-status>{{ $closeLabel }}</div>
                                                        @if($isClosed)
                                                            @if($isPendingExchangeSync)
                                                                <div class="bot-row-meta">Final P&amp;L syncing from exchange</div>
                                                            @elseif($isCloseSyncFailed)
                                                                <div class="bot-row-meta">Exchange close sync failed</div>
                                                                @if ($position->close_sync_error)
                                                                    <div class="bot-row-meta">{{ $position->close_sync_error }}</div>
                                                                @endif
                                                            @elseif($isExchangeReconciled)
                                                                <div class="bot-row-meta">P&amp;L unavailable</div>
                                                            @else
                                                                <div class="{{ $position->pnl > 0 ? 'text-success' : ($position->pnl < 0 ? 'text-danger' : 'bot-muted') }}">
                                                                    {{ number_format($position->pnl, 2) }} USDT
                                                                </div>
                                                                @if(!is_null($position->closed_pnl) || !is_null($position->close_fee_amount))
                                                                    <button type="button" class="btn btn-link btn-sm p-0 bot-muted text-decoration-none" style="font-size:0.8rem;" onclick="this.closest('tr').nextElementSibling.classList.toggle('d-none')">
                                                                        <i class="fas fa-receipt me-1"></i>Details
                                                                    </button>
                                                                @endif
                                                            @endif
                                                        @else
                                                            <div class="{{ $openPositionPnlTone }}" data-bot-position-pnl>
                                                                {{ $openPositionPnl > 0 ? '+' : '' }}{{ number_format($openPositionPnl, 2) }} USDT
                                                            </div>
                                                            <div class="bot-row-meta" data-bot-position-pnl-meta>
                                                                @if ($isTrackedOpenPosition && $calculatedAt)
                                                                <div>Live unrealized P&amp;L</div>
                                                                    <div>Refreshed {{ $formatBotDate($calculatedAt) }}</div>
                                                                @else
                                                                Live unrealized P&amp;L
                                                                @endif
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td style="font-size: 0.85rem;">
                                                        <div>Opened {{ $formatBotDate($position->created_at) }}</div>
                                                        @if($isClosed)
                                                            <div class="bot-row-meta">Closed {{ $formatBotDate($position->updated_at) }}</div>
                                                        @endif
                                                    </td>
                                                </tr>
                                                @if($isClosed && !$isPendingExchangeSync && !$isExchangeReconciled && (!is_null($position->closed_pnl) || !is_null($position->close_fee_amount)))
                                                    @php
                                                        $tdClosedPnl = $position->closed_pnl;
                                                        $tdFeeAmount = $position->close_fee_amount;
                                                        $tdFunding = data_get($position->closing_data, 'funding_fee_total');
                                                        $tdRealizedPnl = $position->pnl;
                                                        $formatPnl = fn ($val) => is_null($val) ? '—' : ($val >= 0 ? '+' : '') . number_format($val, 2) . ' USDT';
                                                    @endphp
                                                    <tr class="bot-trading-details-row d-none" style="background: rgba(255,255,255,0.02);">
                                                        <td colspan="4" class="py-2 px-3" style="font-size: 0.82rem;">
                                                            <div class="d-flex flex-wrap gap-4">
                                                                <div>
                                                                    <div class="bot-muted mb-1">Closed PNL</div>
                                                                    <div class="{{ ($tdClosedPnl ?? 0) >= 0 ? 'text-success' : 'text-danger' }}">{{ $formatPnl($tdClosedPnl) }}</div>
                                                                </div>
                                                                <div>
                                                                    <div class="bot-muted mb-1">Trading Fee</div>
                                                                    <div class="text-danger">{{ $formatPnl($tdFeeAmount !== null ? -abs($tdFeeAmount) : null) }}</div>
                                                                </div>
                                                                <div>
                                                                    <div class="bot-muted mb-1">Funding</div>
                                                                    <div class="{{ ($tdFunding ?? 0) >= 0 ? 'text-success' : 'text-danger' }}">{{ $formatPnl($tdFunding) }}</div>
                                                                </div>
                                                                <div>
                                                                    <div class="bot-muted mb-1">Realized PNL</div>
                                                                    <div class="{{ ($tdRealizedPnl ?? 0) >= 0 ? 'text-success' : 'text-danger' }} fw-bold">{{ $formatPnl($tdRealizedPnl) }}</div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endif
                                            @empty
                                                <tr>
                                                    <td colspan="4">
                                                        <div class="bot-empty">
                                                            <span class="bot-empty-icon"><i class="fas fa-chart-pie"></i></span>
                                                            <h6 class="bot-card-title mb-2">No positions yet</h6>
                                                            <p class="bot-muted mb-0">Positions appear here after the bot enters a trade.</p>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                @if ($positions->hasPages())
                                    <div class="p-3 border-top border-secondary">
                                        {{ $positions->links() }}
                                    </div>
                                @endif
                            </div>

                            @if ($hasTrackedActivePosition)
                                <div class="bot-panel mt-4">
                                    <div class="bot-panel-header">
                                        <div>
                                        <h6 class="bot-panel-title mb-1">Unrealized P&amp;L Tracker</h6>
                                            <p class="bot-panel-subtitle mb-0">Track the current open position without leaving the positions view.</p>
                                        </div>
                                    </div>
                                    <div class="bot-panel-body">
                                        <div data-bot-pnl-details>
                                            <div class="bot-metric-grid mb-4">
                                                <div class="bot-metric">
                                                    <span class="bot-metric-label">Current Unrealized P&amp;L</span>
                                                    <span class="bot-metric-value {{ $currentUnrealizedPnlTone }}">
                                                        {{ $currentUnrealizedPnl > 0 ? '+' : '' }}{{ number_format($currentUnrealizedPnl, 2) }} USDT
                                                    </span>
                                                </div>
                                                <div class="bot-metric">
                                                    <span class="bot-metric-label">Current ROI</span>
                                                    <span class="bot-metric-value {{ $currentUnrealizedRoiTone }}" data-bot-active-roi>
                                                        @if (!is_null($currentUnrealizedRoi))
                                                            {{ $currentUnrealizedRoi > 0 ? '+' : '' }}{{ number_format($currentUnrealizedRoi, 2) }}%
                                                        @else
                                                            --
                                                        @endif
                                                    </span>
                                                </div>
                                                <div class="bot-metric">
                                                    <span class="bot-metric-label">Snapshot Time</span>
                                                    <span class="bot-metric-value">
                                                        @if ($calculatedAt)
                                                            {{ $formatBotDate($calculatedAt) }}
                                                        @else
                                                            --
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="row g-3">
                                                <div class="col-sm-6 col-lg-3">
                                                    <span class="bot-row-meta d-block mb-1">Position</span>
                                                    <strong data-bot-active-type>{{ strtoupper((string) ($activePnlSnapshot['type'] ?? '--')) }}</strong>
                                                </div>
                                                <div class="col-sm-6 col-lg-3">
                                                    <span class="bot-row-meta d-block mb-1">Weighted Entry Price</span>
                                                    <strong data-bot-active-entry>
                                                        {{ rtrim(rtrim(number_format($activePnlSnapshot['entry_price'] ?? 0, 6, '.', ''), '0'), '.') }}
                                                    </strong>
                                                </div>
                                                <div class="col-sm-6 col-lg-3">
                                                    <span class="bot-row-meta d-block mb-1">{{ $isSpotBot ? 'Quantity' : 'Contracts' }}</span>
                                                    <strong data-bot-active-contracts>
                                                        {{ rtrim(rtrim(number_format($activePnlSnapshot['contracts'] ?? 0, 6, '.', ''), '0'), '.') }}
                                                    </strong>
                                                </div>
                                                <div class="col-sm-6 col-lg-3">
                                                    <span class="bot-row-meta d-block mb-1">Live Refresh</span>
                                                    <strong data-bot-active-updated-at>
                                                        @if ($calculatedAt)
                                                            {{ $formatBotDate($calculatedAt) }}
                                                        @else
                                                            --
                                                        @endif
                                                    </strong>
                                                </div>
                                            </div>

                                            <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
                                                <span class="bot-row-meta">Recent tracking points</span>
                                                <span class="bot-row-meta">Saved every minute while the position stays open.</span>
                                            </div>
                                            <div data-bot-pnl-history>
                                                @forelse ($trackedPnlHistory as $point)
                                                    @php
                                                        $pointAmount = (float) ($point['amount'] ?? 0);
                                                        $pointTone = $pointAmount > 0 ? 'text-success' : ($pointAmount < 0 ? 'text-danger' : 'bot-muted');
                                                    @endphp
                                                    <div class="d-flex align-items-center justify-content-between py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                                                        <span class="bot-row-meta">{{ $formatBotDate($point['recorded_at'] ?? null) }}</span>
                                                        <strong class="{{ $pointTone }}">
                                                            {{ $pointAmount > 0 ? '+' : '' }}{{ number_format($pointAmount, 2) }} USDT
                                                        </strong>
                                                    </div>
                                                @empty
                                                    <div class="d-flex align-items-center justify-content-between py-2">
                                                        <span class="bot-row-meta">
                                                            @if ($calculatedAt)
                                                                {{ $formatBotDate($calculatedAt) }}
                                                            @else
                                                                Current snapshot
                                                            @endif
                                                        </span>
                                                        <strong class="{{ $currentUnrealizedPnlTone }}">
                                                            {{ $currentUnrealizedPnl > 0 ? '+' : '' }}{{ number_format($currentUnrealizedPnl, 2) }} USDT
                                                        </strong>
                                                    </div>
                                                    <p class="bot-muted mb-0 mt-2">Historical tracking points will appear after the next scheduler update.</p>
                                                @endforelse
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="tab-pane fade" id="bot-performance-breakdown-pane" role="tabpanel" aria-labelledby="bot-performance-breakdown-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Performance Breakdown</h6>
                                        <p class="bot-panel-subtitle mb-0">Review peak drawdown plus monthly and yearly results from closed bot trades.</p>
                                    </div>
                                </div>
                                <div class="bot-panel-body">
                                    @include('user.bots.partials.performance-breakdown', ['metrics' => $botPerformanceBreakdown])
                                </div>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="bot-activity-pane" role="tabpanel" aria-labelledby="bot-activity-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Recent Activity</h6>
                                        <p class="bot-panel-subtitle mb-0">Latest 5 consolidated trade, alert, and bot status events.</p>
                                    </div>
                                    <a href="{{ route('user.bots.logs', $bot) }}" class="btn btn-light btn-sm">View All Logs</a>
                                </div>
                                <div class="table-responsive">
                                    <table class="table bot-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Time</th>
                                                <th>Category</th>
                                                <th>Event</th>
                                                <th>Result</th>
                                                <th>Details</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                                @forelse ($recentActivityLogs as $activity)
                                                @php
                                                    $isAlertActivity = $activity->type === 'alert';
                                                    $isStatusActivity = $activity->type === 'status';
                                                    $detailContext = $activity->detail_context ?? [];
                                                    $categoryLabel = $isAlertActivity ? 'Alert' : ($isStatusActivity ? 'Bot' : 'Trade');
                                                     $categoryBadgeClass = $isAlertActivity
                                                         ? 'bot-badge-category-alert'
                                                         : ($isStatusActivity ? 'bot-badge-category-bot' : 'bot-badge-category-trade');
                                                     $resultContext = $activity->result_context ?? [];
                                                     $resultLabel = $resultContext['label'] ?? '--';
                                                     $resultTone = $resultContext['tone'] ?? 'bot-muted';
                                                     $eventTone = $resultContext['event_tone'] ?? 'bot-row-value';
                                                 @endphp
                                                <tr>
                                                    <td>{{ $formatBotDate($activity->created_at) }}</td>
                                                    <td>
                                                        <span class="bot-badge {{ $categoryBadgeClass }}">
                                                            {{ $categoryLabel }}
                                                        </span>
                                                    </td>
                                                    <td><strong class="{{ $eventTone }}">{{ $isStatusActivity ? str_replace('_', ' ', ucwords($activity->name, '_')) : str_replace('_', ' ', ucfirst($activity->name)) }}</strong>
                                                        @if(($detailContext['close_reason'] ?? null) === 'take_profit')
                                                            <span class="bot-badge bot-badge-active ms-2" style="font-size: 10px;">TP</span>
                                                        @elseif(($detailContext['close_reason'] ?? null) === 'stop_loss')
                                                            <span class="bot-badge bot-badge-error ms-2" style="font-size: 10px;">SL</span>
                                                        @endif
                                                    </td>
                                                    <td><span class="{{ $resultTone }}">{{ $resultLabel }}</span></td>
                                                    <td>
                                                        @if($detailContext['has_details'] ?? false)
                                                             <button class="btn btn-bot-details btn-xs btn-details"
                                                                     data-title="{{ $detailContext['title'] ?? 'Details' }}"
                                                                     data-json="{{ !is_null($detailContext['technical_data'] ?? null) ? json_encode($detailContext['technical_data']) : '' }}"
                                                                     data-message="{{ $detailContext['message'] ?? '' }}"
                                                                     @if(!empty($detailContext['resolved_data'])) data-resolved="{{ json_encode($detailContext['resolved_data']) }}" @endif>
                                                                 Details
                                                             </button>
                                                        @else
                                                            <span class="bot-muted">--</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="5">
                                                        <div class="bot-empty">
                                                            <span class="bot-empty-icon"><i class="fas fa-receipt"></i></span>
                                                            <h6 class="bot-card-title mb-2">No activity logs yet</h6>
                                                            <p class="bot-muted mb-0">Logs appear here after webhook attempts or trade execution.</p>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                <div class="p-3 border-top border-secondary d-flex justify-content-end">
                                    <a href="{{ route('user.bots.logs', $bot) }}" class="btn btn-light btn-sm">View All Logs</a>
                                </div>
                            </div>
                        </div>

                        @if (!$bot->is_child_bot)
                            <div class="tab-pane fade" id="bot-schedule-history-pane" role="tabpanel" aria-labelledby="bot-schedule-history-tab" tabindex="0">
                                <div class="bot-panel">
                                    <div class="bot-panel-header">
                                        <div>
                                            <h6 class="bot-panel-title mb-1">Schedule History</h6>
                                            <p class="bot-panel-subtitle mb-0">Completed, cancelled, failed, and skipped scheduled actions.</p>
                                        </div>
                                    </div>
                                    <div class="bot-panel-body bot-schedule-history-scroll p-0" role="region" aria-label="Schedule history entries" tabindex="0">
                                        @include('user.bots.partials.scheduled-action-list', [
                                            'scheduleItems' => $scheduledActionHistory,
                                            'allowCancellation' => false,
                                            'showHistoryTime' => true,
                                            'emptyTitle' => 'No schedule history yet',
                                            'emptyMessage' => 'Past scheduled-action outcomes will appear here.',
                                        ])
                                    </div>
                                    @if ($scheduledActionHistory->hasPages())
                                        <div class="p-3 border-top border-secondary">
                                            {{ $scheduledActionHistory->links() }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <div class="tab-pane fade" id="bot-charts-pane" role="tabpanel" aria-labelledby="bot-charts-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Charts</h6>
                                        <p class="bot-panel-subtitle mb-0">Track realized profit, cumulative profit movement, leverage updates, and allocated capital.</p>
                                    </div>
                                </div>
                                <div class="bot-panel-body">
                                    <div class="bot-chart-tabs">
                                        <div class="bot-chart-tab-list nav" id="botChartTabs" role="tablist" aria-label="Chart views">
                                            <button class="bot-chart-tab-trigger active" id="bot-closed-pnl-chart-tab" data-bs-toggle="tab" data-bs-target="#bot-closed-pnl-chart-pane" type="button" role="tab" aria-controls="bot-closed-pnl-chart-pane" aria-selected="true">
                                                <span class="bot-chart-tab-icon"><i class="fas fa-sack-dollar"></i></span>
                                                <span>
                                                    <strong>Closed P&amp;L</strong>
                                                    <small>Realized close results</small>
                                                </span>
                                            </button>
                                            <button class="bot-chart-tab-trigger" id="bot-cumulative-pnl-chart-tab" data-bs-toggle="tab" data-bs-target="#bot-cumulative-pnl-chart-pane" type="button" role="tab" aria-controls="bot-cumulative-pnl-chart-pane" aria-selected="false">
                                                <span class="bot-chart-tab-icon"><i class="fas fa-chart-line"></i></span>
                                                <span>
                                                    <strong>Cumulative Profit</strong>
                                                    <small>Profit journey over time</small>
                                                </span>
                                            </button>
                                            <button class="bot-chart-tab-trigger" id="bot-initial-margin-chart-tab" data-bs-toggle="tab" data-bs-target="#bot-initial-margin-chart-pane" type="button" role="tab" aria-controls="bot-initial-margin-chart-pane" aria-selected="false">
                                                <span class="bot-chart-tab-icon"><i class="fas fa-wallet"></i></span>
                                                <span>
                                                    <strong>Initial Margin</strong>
                                                    <small>Allocated capital history</small>
                                                </span>
                                            </button>
                                            <button class="bot-chart-tab-trigger" id="bot-leverage-chart-tab" data-bs-toggle="tab" data-bs-target="#bot-leverage-chart-pane" type="button" role="tab" aria-controls="bot-leverage-chart-pane" aria-selected="false">
                                                <span class="bot-chart-tab-icon"><i class="fas fa-sliders-h"></i></span>
                                                <span>
                                                    <strong>Leverage</strong>
                                                    <small>Saved leverage changes</small>
                                                </span>
                                            </button>
                                        </div>

                                        <div class="tab-content bot-chart-tab-content" id="botChartTabContent">
                                            <div class="tab-pane fade show active" id="bot-closed-pnl-chart-pane" role="tabpanel" aria-labelledby="bot-closed-pnl-chart-tab" tabindex="0">
                                                <div class="bot-chart-pane-shell">
                                                    <div class="bot-chart-pane-header">
                                                        <div>
                                                            <h6 class="bot-panel-title mb-1">Closed P&amp;L History</h6>
                                                            <p class="bot-panel-subtitle mb-0">Track realized P&amp;L for each finished trade and review the latest close results below.</p>
                                                        </div>
                                                    </div>
                                                    <div class="bot-chart-pane-body">
                                                        @if (!empty($closedPnlChartValues))
                                                            <div class="bot-chart-shell mb-4">
                                                                <canvas
                                                                    id="botClosedPnlChart"
                                                                    data-chart-label="Closed P&amp;L"
                                                                    data-chart-labels="{{ json_encode($closedPnlChartLabels) }}"
                                                                    data-chart-values="{{ json_encode($closedPnlChartValues) }}"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-segment-by-zero="true"
                                                                    data-chart-zero-line-color="rgba(148, 163, 184, 0.65)"
                                                                    data-chart-border-color="rgba(34, 197, 94, 0.95)"
                                                                    data-chart-fill-color="rgba(34, 197, 94, 0.16)"
                                                                    data-chart-negative-border-color="rgba(239, 68, 68, 0.95)"
                                                                    data-chart-negative-fill-color="rgba(239, 68, 68, 0.16)"></canvas>
                                                            </div>

                                                            <div class="table-responsive">
                                                                <table class="table bot-table align-middle mb-0">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Time</th>
                                                                            <th>Event</th>
                                                                            <th class="text-end">Realized P&amp;L</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        @foreach ($closedPnlEntries as $entry)
                                                                            @php
                                                                                $entryPnl = (float) ($entry['pnl'] ?? 0);
                                                                                $entryTone = $entryPnl > 0 ? 'text-success' : ($entryPnl < 0 ? 'text-danger' : 'bot-muted');
                                                                            @endphp
                                                                            <tr>
                                                                                <td class="text-nowrap">{{ $formatBotDate($entry['recorded_at'] ?? null) }}</td>
                                                                                <td>{{ $entry['label'] ?? 'Close' }}</td>
                                                                                <td class="text-end">
                                                                                    <strong class="{{ $entryTone }}">
                                                                                        {{ $entryPnl > 0 ? '+' : '' }}{{ number_format($entryPnl, 2) }} USDT
                                                                                    </strong>
                                                                                </td>
                                                                            </tr>
                                                                        @endforeach
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        @else
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-sack-dollar"></i></span>
                                                                <h6 class="bot-card-title mb-2">No closed P&amp;L history yet</h6>
                                                                <p class="bot-muted mb-0">Finished-trade realized P&amp;L will appear here after the bot closes and syncs a trade successfully.</p>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="tab-pane fade" id="bot-cumulative-pnl-chart-pane" role="tabpanel" aria-labelledby="bot-cumulative-pnl-chart-tab" tabindex="0">
                                                <div class="bot-chart-pane-shell">
                                                    <div class="bot-chart-pane-header">
                                                        <div>
                                                            <h6 class="bot-panel-title mb-1">Cumulative Profit Journey</h6>
                                                            <p class="bot-panel-subtitle mb-0">Track how realized profit compounds across each closed bot trade.</p>
                                                        </div>
                                                    </div>
                                                    <div class="bot-chart-pane-body">
                                                        @if (!empty($cumulativePnlChartValues))
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botCumulativePnlChart"
                                                                    data-chart-label="Cumulative Profit"
                                                                    data-chart-labels="{{ json_encode($closedPnlChartLabels) }}"
                                                                    data-chart-values="{{ json_encode($cumulativePnlChartValues) }}"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-segment-by-zero="true"
                                                                    data-chart-zero-line-color="rgba(148, 163, 184, 0.65)"
                                                                    data-chart-border-color="rgba(34, 197, 94, 0.95)"
                                                                    data-chart-fill-color="rgba(34, 197, 94, 0.16)"
                                                                    data-chart-negative-border-color="rgba(239, 68, 68, 0.95)"
                                                                    data-chart-negative-fill-color="rgba(239, 68, 68, 0.16)"></canvas>
                                                            </div>
                                                        @else
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-chart-line"></i></span>
                                                                <h6 class="bot-card-title mb-2">No cumulative profit history yet</h6>
                                                                <p class="bot-muted mb-0">The cumulative profit journey will appear here after the bot closes and syncs trades successfully.</p>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="tab-pane fade" id="bot-initial-margin-chart-pane" role="tabpanel" aria-labelledby="bot-initial-margin-chart-tab" tabindex="0">
                                                <div class="bot-chart-pane-shell">
                                                    <div class="bot-chart-pane-header">
                                                        <div>
                                                            <h6 class="bot-panel-title mb-1">Initial Margin History</h6>
                                                            <p class="bot-panel-subtitle mb-0">Track manual changes to the capital allocated before leverage is applied.</p>
                                                        </div>
                                                    </div>
                                                    <div class="bot-chart-pane-body">
                                                        @if (!empty($initialMarginValues))
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botInitialMarginChart"
                                                                    data-chart-label="Initial Margin"
                                                                    data-chart-labels="{{ json_encode($initialMarginLabels) }}"
                                                                    data-chart-values="{{ json_encode($initialMarginValues) }}"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-border-color="rgba(88, 166, 255, 0.95)"
                                                                    data-chart-fill-color="rgba(88, 166, 255, 0.16)"></canvas>
                                                            </div>
                                                        @else
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-chart-area"></i></span>
                                                                <h6 class="bot-card-title mb-2">No initial margin history yet</h6>
                                                                <p class="bot-muted mb-0">Initial margin changes will be charted here after the bot is created or updated.</p>
                                                            </div>
                                                        @endif
                                                        @if ($isCompounding)
                                                            <div class="bot-chart-pane-header mt-4">
                                                                <div>
                                                                    <h6 class="bot-panel-title mb-1">Compounding Margin Journey</h6>
                                                                    <p class="bot-panel-subtitle mb-0">Track how realized P&amp;L adjusts the effective next margin size.</p>
                                                                </div>
                                                            </div>
                                                            @if (!empty($compoundingMarginValues))
                                                                <div class="bot-chart-shell">
                                                                    <canvas
                                                                        id="botCompoundingMarginChart"
                                                                        data-chart-label="Compounding Margin"
                                                                        data-chart-labels="{{ json_encode($compoundingMarginLabels) }}"
                                                                        data-chart-values="{{ json_encode($compoundingMarginValues) }}"
                                                                        data-chart-suffix=" USDT"
                                                                        data-chart-precision="2"
                                                                        data-chart-border-color="rgba(45, 212, 191, 0.95)"
                                                                        data-chart-fill-color="rgba(45, 212, 191, 0.16)"></canvas>
                                                                </div>
                                                            @else
                                                                <div class="bot-empty py-3">
                                                                    <span class="bot-empty-icon"><i class="fas fa-chart-line"></i></span>
                                                                    <h6 class="bot-card-title mb-2">No compounding margin movement yet</h6>
                                                                    <p class="bot-muted mb-0">Compounding movement will appear here after realized P&amp;L changes the next margin size.</p>
                                                                </div>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="tab-pane fade" id="bot-leverage-chart-pane" role="tabpanel" aria-labelledby="bot-leverage-chart-tab" tabindex="0">
                                                <div class="bot-chart-pane-shell">
                                                    <div class="bot-chart-pane-header">
                                                        <div>
                                                            <h6 class="bot-panel-title mb-1">Leverage History</h6>
                                                            <p class="bot-panel-subtitle mb-0">Track changes to the leverage value saved for this bot.</p>
                                                        </div>
                                                    </div>
                                                    <div class="bot-chart-pane-body">
                                                        @if (!empty($leverageChartValues))
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botLeverageChart"
                                                                    data-chart-label="Leverage"
                                                                    data-chart-labels="{{ json_encode($leverageChartLabels) }}"
                                                                    data-chart-values="{{ json_encode($leverageChartValues) }}"
                                                                    data-chart-suffix="x"
                                                                    data-chart-precision="0"
                                                                    data-chart-border-color="rgba(245, 158, 11, 0.95)"
                                                                    data-chart-fill-color="rgba(245, 158, 11, 0.16)"></canvas>
                                                            </div>
                                                        @else
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-sliders-h"></i></span>
                                                                <h6 class="bot-card-title mb-2">No leverage history yet</h6>
                                                                <p class="bot-muted mb-0">Leverage changes will be charted here after the bot is created or updated.</p>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @if (!$bot->is_child_bot)
                        <div class="tab-pane fade" id="bot-shares-pane" role="tabpanel" aria-labelledby="bot-shares-tab" tabindex="0">
                            <div class="bot-panel bot-panel-with-actions">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Copy Trading</h6>
                                        <p class="bot-panel-subtitle mb-0">Share this bot so others can copy its trades.</p>
                                     </div>
                                     <div class="bot-card-actions">
                                         @if ($canShareBots ?? false)
                                             <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createShareModal">
                                                 <i class="fas fa-plus me-1"></i>Create Share Link
                                             </button>
                                         @else
                                             <button class="btn btn-secondary btn-sm" disabled>
                                                 <i class="fas fa-lock me-1"></i>Upgrade to Share
                                             </button>
                                         @endif
                                     </div>
                                 </div>
                                 @if (!($canShareBots ?? false))
                                     <div class="alert alert-warning m-3">Your current plan does not include bot sharing. Upgrade your plan to invite copiers.</div>
                                 @endif
                                 <div class="table-responsive bot-list-table-wrapper">
                                    <table class="table bot-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Share Code</th>
                                                <th>Invited Email</th>
                                                <th>Copiers</th>
                                                <th>Max Copiers</th>
                                                <th>Expires</th>
                                                <th>Status</th>
                                                <th class="text-end">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($bot->shares as $share)
                                                <tr>
                                                <td>
                                                    <code>{{ $share->share_code }}</code>
                                                </td>
                                                 <td>{{ $share->email ? \App\Models\User::maskEmail($share->email) : 'Anyone with link' }}</td>
                                                <td>{{ $share->active_copiers_count ?? $share->activeCopiers()->count() }}</td>
                                                <td>{{ $share->max_copiers ?? 'Unlimited' }}</td>
                                                <td>{{ $share->expires_at ? $formatBotDate($share->expires_at) : 'Never' }}</td>
                                                <td>
                                                    @if ($share->isExpired())
                                                        <span class="bot-badge bot-badge-draft">Expired</span>
                                                    @else
                                                        <span class="bot-badge bot-badge-active">Active</span>
                                                    @endif
                                                 </td>
                                                 <td class="text-end">
                                                     <div class="dropdown d-inline-block">
                                                         <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                                             Actions
                                                         </button>
                                                         <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                                             @if ($canShareBots ?? false)
                                                                 <li>
                                                                     <button type="button" class="dropdown-item py-2" onclick="copyShareLink('{{ route('copy-trade.show', $share->share_code) }}', this)">
                                                                         <i class="fas fa-copy me-2 text-info"></i>Copy Link
                                                                     </button>
                                                                 </li>
                                                             @endif
                                                              <li>
                                                                  <button type="button" class="dropdown-item py-2"
                                                                      data-share-delete="{{ $share->id }}" data-share-delete-url="{{ route('user.bots.shares.destroy', [$bot, $share]) }}"
                                                                      data-share-email="{{ $share->email ? \App\Models\User::maskEmail($share->email) : 'this link' }}"
                                                                      data-bs-toggle="modal"
                                                                      data-bs-target="#shareDeleteModal">
                                                                      <i class="fas fa-trash-alt me-2 text-danger"></i>Delete
                                                                  </button>
                                                              </li>
                                                         </ul>
                                                     </div>
                                                </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="7" class="text-center bot-muted py-4">No share links created yet. Click "Create Share Link" to invite copiers.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            @php
                                $copierData = app(\App\Services\TradingBots\BotCopierDisplayService::class)->copiersForParent($bot);
                            @endphp
                            <div class="bot-panel bot-panel-with-actions mt-3">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Active Copiers ({{ $bot->active_copiers_count ?? $copierData->total() }})</h6>
                                        <p class="bot-panel-subtitle mb-0">Users currently copying this bot's trades.</p>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table bot-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                 <th>User</th>
                                                 <th>Bot</th>
                                                 <th>Margin / Profit</th>
                                                 <th>Market / Lev</th>
                                                 <th>Started / Days</th>
                                                 <th>Status</th>
                                                 <th class="text-end">Actions</th>
                                             </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($copierData as $entry)
                                                <tr>
                                                     <td class="text-break">
                                                         @if (!empty($entry['copier_name']))
                                                             <div class="fw-semibold">{{ $entry['copier_name'] }}</div>
                                                         @endif
                                                         <small class="text-muted">{{ \App\Models\User::maskEmail($entry['copier_email']) }}</small>
                                                     </td>
                                                    <td class="text-break">
                                                        @if ($entry['child_bot_hash'])
                                                            <span>{{ $entry['child_bot_name'] ?? 'Bot #' . $entry['child_bot_id'] }}</span>
                                                        @else
                                                            <span class="bot-muted">N/A</span>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div>{{ number_format($entry['investment_value'] ?? 0, 2) }} USDT</div>
                                                        <small class="text-muted">{{ number_format($entry['total_copied_pnl'] ?? 0, 2) }} USDT</small>
                                                    </td>
                                                    <td>
                                                        <div>{{ !empty($entry['is_spot']) ? 'Spot' : 'Futures' }}</div>
                                                        <small class="text-muted">{{ $entry['leverage'] ?? 1 }}x</small>
                                                    </td>
                                                    <td>
                                                        <div>{{ isset($entry['started_at']) ? $formatBotDate($entry['started_at']) : 'N/A' }}</div>
                                                        <small class="text-muted">{{ $entry['days_copied'] ?? 0 }} days</small>
                                                    </td>
                                                     <td>
                                                         @if (($entry['status'] ?? '') === 'active')
                                                             <span class="bot-badge bot-badge-active">Active</span>
                                                         @elseif (($entry['status'] ?? '') === 'paused')
                                                             <span class="bot-badge bot-badge-paused">Disabled</span>
                                                         @else
                                                             <span class="bot-badge bot-badge-draft">{{ ucfirst($entry['status'] ?? 'inactive') }}</span>
                                                         @endif
                                                     </td>
                                                     <td class="text-end">
                                                         <div class="dropdown d-inline-block">
                                                             <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                                                 Actions
                                                             </button>
                                                             <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                                                 @if (($entry['status'] ?? '') !== 'stopped')
                                                                     <li>
                                                                         <button type="button" class="dropdown-item py-2"
                                                                             data-copier-toggle="{{ $entry['id'] }}" data-copier-toggle-url="{{ route('user.bots.shares.copier.toggle', [$bot, $entry['id']]) }}"
                                                                             data-copier-email="{{ \App\Models\User::maskEmail($entry['copier_email']) }}"
                                                                             data-copier-status="{{ $entry['status'] ?? 'active' }}"
                                                                             data-bs-toggle="modal"
                                                                             data-bs-target="#copierToggleModal">
                                                                             <i class="fas {{ ($entry['status'] ?? '') === 'active' ? 'fa-ban me-2 text-danger' : 'fa-check-circle me-2 text-success' }}"></i>{{ ($entry['status'] ?? '') === 'active' ? 'Disable' : 'Enable' }}
                                                                         </button>
                                                                     </li>
                                                                 @endif
                                                                 <li>
                                                                     <button type="button" class="dropdown-item py-2" data-bs-toggle="modal" data-bs-target="#copierDetailModal{{ $entry['id'] }}">
                                                                         <i class="fas fa-info-circle me-2 text-info"></i>Details
                                                                     </button>
                                                                 </li>
                                                             </ul>
                                                          </div>
                                                      </td>
                                                 </tr>
                                             @empty
                                                 <tr>
                                                    <td colspan="7" class="text-center bot-muted py-4">No one is copying this bot yet. Create a share link above to invite copiers.</td>
                                                 </tr>
                                             @endforelse
                                         </tbody>
                                     </table>
                                 </div>
                                 @foreach ($copierData as $entry)
                                     <x-modal id="copierDetailModal{{ $entry['id'] }}" theme="dark">
                                         <div class="row g-3">
                                             <div class="col-sm-6"><small class="text-muted d-block">Copier</small><span class="bot-row-value">{{ !empty($entry['copier_name']) ? $entry['copier_name'] : \App\Models\User::maskEmail($entry['copier_email']) }}</span><br><small class="text-muted">{{ \App\Models\User::maskEmail($entry['copier_email']) }}</small></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Child Bot</small><span class="bot-row-value">{{ $entry['child_bot_name'] ?? 'N/A' }}</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Margin</small><span class="bot-row-value">{{ number_format($entry['investment_value'] ?? 0, 2) }} USDT</span></div>
                                              <div class="col-sm-6"><small class="text-muted d-block">Cumulative PNL</small><span class="{{ ($entry['total_copied_pnl'] ?? 0) >= 0 ? 'text-success' : 'text-danger' }}">{{ number_format($entry['total_copied_pnl'] ?? 0, 2) }} USDT</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Market</small><span class="bot-row-value">{{ !empty($entry['is_spot']) ? 'Spot' : 'Futures' }}</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Leverage</small><span class="bot-row-value">{{ $entry['leverage'] ?? 1 }}x</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Status</small><span class="bot-row-value">{{ ucfirst($entry['status'] ?? 'inactive') }}</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Days Copied</small><span class="bot-row-value">{{ $entry['days_copied'] ?? 0 }}</span></div>
                                             <div class="col-12"><small class="text-muted d-block">Started</small><span class="bot-row-value">{{ isset($entry['started_at']) ? $formatBotDate($entry['started_at']) : 'N/A' }}</span></div>
                                         </div>

                                         <x-slot:footer>
                                             <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
                                         </x-slot:footer>
                                     </x-modal>
                                 @endforeach

                                 <form id="copierToggleForm" action="" method="POST" class="d-none" data-ajax-submit>
                                     @csrf
                                 </form>

                                 <x-modal id="copierToggleModal" theme="dark" footerAlign="end">
                                     <h5 class="text-white mb-0" id="copierToggleTitle">Disable Copier?</h5>
                                     <p class="bot-muted mb-0 mt-2" id="copierToggleBody">Are you sure you want to disable copying for this copier?</p>

                                     <x-slot:footer>
                                         <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                         <button type="submit" form="copierToggleForm"
                                                 class="btn btn-primary btn-sm px-4"
                                                 id="copierToggleSubmit"
                                                 data-processing-submit
                                                 data-processing-text="Processing...">
                                             Disable Copier
                                         </button>
                                     </x-slot:footer>
                                 </x-modal>

                                   <form id="shareDeleteForm" action="" method="POST" class="d-none" data-ajax-submit>
                                      @csrf
                                      @method('DELETE')
                                  </form>

                                   <x-modal id="shareDeleteModal" theme="dark" footerAlign="end">
                                       <h5 class="text-white mb-0" id="shareDeleteTitle">Delete Share Link?</h5>
                                       <p class="bot-muted mb-0 mt-2" id="shareDeleteBody">Delete this share link? Future copied trades will stop for copiers linked to it. This does not close positions already open on copier accounts.</p>

                                       <x-slot:footer>
                                           <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" form="shareDeleteForm"
                                                    class="btn btn-primary btn-sm px-4"
                                                    id="shareDeleteSubmit"
                                                   data-processing-submit
                                                   data-processing-text="Deleting...">
                                               Delete Link
                                           </button>
                                       </x-slot:footer>
                                   </x-modal>
                              </div>
                          </div>

                        <div class="tab-pane fade" id="bot-sltp-pane" role="tabpanel" aria-labelledby="bot-sltp-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Stop-Loss &amp; Take-Profit</h6>
                                        <p class="bot-panel-subtitle mb-0">Set Stop-Loss and Take-Profit protection for this bot. SL/TP settings are evaluated against the currently tracked position (when one is open) and are also used for future positions.</p>
                                    </div>
                                </div>
                                <div class="bot-panel-body">
                                    <form
                                        action="{{ route('user.bots.sl-tp', $bot) }}"
                                        method="POST"
                                        id="botSlTpForm"
                                        data-ajax-submit
                                        data-position-size="{{ $positionSize }}"
                                        data-position-contracts="{{ $hasTrackedActivePosition ? (float) ($activePnlSnapshot['contracts'] ?? 0) : 0 }}"
                                        data-margin="{{ $hasTrackedActivePosition ? (float) ($activePnlSnapshot['position_initial_margin'] ?? $marginUsed) : $marginUsed }}"
                                    >
                                        @csrf
                                        @method('PUT')

                                        @if ($hasTrackedActivePosition)
                                        <input type="hidden" id="slTpEstimateEntry" value="{{ (float) ($activePnlSnapshot['entry_price'] ?? 0) }}">
                                        <input type="hidden" id="slTpEstimateSide" value="{{ strtolower((string) ($activePnlSnapshot['side'] ?? 'buy')) !== 'sell' ? 'long' : 'short' }}">
                                        @else
                                        <div class="row g-3 mb-4">
                                            <div class="col-md-6">
                                                <label class="form-label bot-label small" for="slTpEstimateEntry">Reference Entry Price</label>
                                                <input
                                                    type="number"
                                                    class="form-control"
                                                    id="slTpEstimateEntry"
                                                    min="0"
                                                    step="any"
                                                    inputmode="decimal"
                                                    placeholder="Enter expected entry price"
                                                >
                                                <small class="text-muted">Used only for this live preview; it is not saved.</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label bot-label small" for="slTpEstimateSide">Reference Position Side</label>
                                                <select class="form-control" id="slTpEstimateSide">
                                                    <option value="long">Long</option>
                                                    <option value="short">Short</option>
                                                </select>
                                                <small class="text-muted">Choose the direction of the future position preview.</small>
                                            </div>
                                        </div>
                                        @endif

                                        <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom border-secondary">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" name="sl_tp_active" id="slTpActive" value="1" {{ $bot->sl_tp_active ? 'checked' : '' }}>
                                                <label class="form-check-label bot-label fw-semibold mb-0" for="slTpActive">Enable Stop-Loss &amp; Take-Profit</label>
                                            </div>
                                        </div>

                                        @if ($hasTrackedActivePosition)
                                        <div class="row g-3 mb-4">
                                            <div class="col-md-6">
                                                <label class="form-label bot-label small">Position Entry Price</label>
                                                <input
                                                    type="text"
                                                    class="form-control"
                                                    readonly
                                                    value="{{ (float) ($activePnlSnapshot['entry_price'] ?? 0) > 0 ? rtrim(rtrim(number_format($activePnlSnapshot['entry_price'], 8, '.', ''), '0'), '.') : '--' }}"
                                                >
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label bot-label small">Position Side</label>
                                                <input
                                                    type="text"
                                                    class="form-control"
                                                    readonly
                                                    value="{{ strtolower((string) ($activePnlSnapshot['side'] ?? 'buy')) !== 'sell' ? 'Long' : 'Short' }}"
                                                >
                                            </div>
                                        </div>
                                        @endif

                                        <div class="row g-4">
                                            <div class="col-lg-6">
                                                <div class="border border-secondary rounded-3 p-3 h-100" style="background: rgba(255,255,255,0.02);">
                                                    <h6 class="bot-panel-title mb-3" style="font-size: 0.85rem; font-weight: 600;">
                                                        <i class="fas fa-circle-minus text-danger me-2"></i>Stop-Loss
                                                    </h6>
                                                    <div class="mb-3">
                                                        <label class="form-label bot-label small">Type</label>
                                                        <select name="stop_loss_type" class="form-control">
                                                            <option value="">-- Disabled --</option>
                                                            <option value="percentage" {{ $bot->stop_loss_type === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                                                            <option value="fixed_usdt" {{ $bot->stop_loss_type === 'fixed_usdt' ? 'selected' : '' }}>Fixed USDT</option>
                                                            <option value="target_price" {{ $bot->stop_loss_type === 'target_price' ? 'selected' : '' }}>Target Price</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-0">
                                                        <label class="form-label bot-label small">Value</label>
                                                        <input type="number" name="stop_loss_value" class="form-control" placeholder="e.g. 5" value="{{ $bot->stop_loss_value }}" min="0" step="any">
                                                        <small class="text-muted">Percentage, USDT amount, or target price.</small>
                                                        <div class="border border-secondary rounded-3 p-3 mt-3">
                                                            <small class="text-muted d-block">Estimated Stop Price</small>
                                                            <strong class="d-block mb-2" data-sltp-output="stop-price">--</strong>
                                                            <small class="text-muted d-block">Estimated Loss</small>
                                                            <strong class="text-danger" data-sltp-output="stop-pnl">--</strong>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-lg-6">
                                                <div class="border border-secondary rounded-3 p-3 h-100" style="background: rgba(255,255,255,0.02);">
                                                    <h6 class="bot-panel-title mb-3" style="font-size: 0.85rem; font-weight: 600;">
                                                        <i class="fas fa-circle-plus text-success me-2"></i>Take-Profit
                                                    </h6>
                                                    <div class="mb-3">
                                                        <label class="form-label bot-label small">Type</label>
                                                        <select name="take_profit_type" class="form-control">
                                                            <option value="">-- Disabled --</option>
                                                            <option value="percentage" {{ $bot->take_profit_type === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                                                            <option value="fixed_usdt" {{ $bot->take_profit_type === 'fixed_usdt' ? 'selected' : '' }}>Fixed USDT</option>
                                                            <option value="target_price" {{ $bot->take_profit_type === 'target_price' ? 'selected' : '' }}>Target Price</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-0">
                                                        <label class="form-label bot-label small">Value</label>
                                                        <input type="number" name="take_profit_value" class="form-control" placeholder="e.g. 10" value="{{ $bot->take_profit_value }}" min="0" step="any">
                                                        <small class="text-muted">Percentage, USDT amount, or target price.</small>
                                                        <div class="border border-secondary rounded-3 p-3 mt-3">
                                                            <small class="text-muted d-block">Estimated Take-Profit Price</small>
                                                            <strong class="d-block mb-2" data-sltp-output="take-profit-price">--</strong>
                                                            <small class="text-muted d-block">Estimated Profit</small>
                                                            <strong class="text-success" data-sltp-output="take-profit-pnl">--</strong>
                                                        </div>
                                                    </div>
                                                </div>
                                             </div>
                                         </div>

                                        <p class="text-muted small mt-3 mb-1">
                                            Estimates exclude fees, funding, slippage, and exchange quantity rounding.
                                        </p>
                                        <p class="text-muted small mb-0">
                                            Target Price direction: Long Stop Loss must be below entry and Take Profit above entry. Short Stop Loss must be above entry and Take Profit below entry. If there is no active position yet, the saved Target Price is checked again against the actual entry when a position opens.
                                        </p>

                                        <div class="alert alert-warning small mt-3 mb-0" role="alert">
                                            <strong>Target Price is one-time.</strong>
                                            When a Target Price Stop Loss or Take Profit closes the current position, SL/TP turns off automatically so the same absolute price cannot affect the next position. Set a new target and re-enable SL/TP before the next position.
                                        </div>

                                        <div class="mt-4 text-end">
                                            <button type="submit" class="btn btn-primary px-4" data-processing-submit>Save SL/TP Settings</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
@endsection

@push('modals')
    {{-- Event/log detail viewer — lg, p-0 body --}}
    <x-modal id="detailsModal" theme="dark" size="lg" bodyClass="p-0" footerAlign="end">
        <x-slot:header>
            <h5 id="detailsModalTitle" class="modal-title text-white">Details</h5>
        </x-slot:header>

        <div id="resolvedSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 id="resolvedSectionLabel" class="bot-panel-title mb-0" style="font-size: 0.9rem; font-weight: 600;">Interpretation</h6>
                <span id="resolvedSectionBadge" class="badge bot-log-system-badge px-2" style="font-size: 10px;">SYSTEM RESOLVED</span>
            </div>
            <div id="resolvedGrid" class="row g-3">
                <!-- Populated by JS -->
            </div>
        </div>
        <div id="messageSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <h6 id="messageLabel" class="bot-panel-title mb-2" style="font-size: 0.9rem; font-weight: 600;">Reason</h6>
            <p id="detailsMessage" class="bot-muted mb-0"></p>
        </div>
        <div id="payloadSection" class="p-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h6 id="payloadLabel" class="bot-panel-title mb-0" style="font-size: 0.9rem; font-weight: 600;">Technical Data</h6>
                <button class="btn btn-link btn-xs text-muted p-0 text-decoration-none" id="copyDetails">
                    <i class="far fa-copy me-1"></i> Copy JSON
                </button>
            </div>
            <div class="bot-code-container mt-2">
                <pre id="detailsJson" class="bot-code-box mb-0" style="max-height: 400px; overflow-y: auto; font-size: 0.82rem; border: none; background: #0c0d10; color: #a5acb9; padding: 16px; border-radius: 8px;"></pre>
            </div>
        </div>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
        </x-slot:footer>
    </x-modal>

    {{-- Pause/resume confirmation --}}
    <x-modal id="botStatusConfirmModal" theme="dark" footerAlign="end">
        <h5 class="text-white mb-0">{{ $statusActionConfirmTitle }}</h5>
        <p class="bot-muted mb-0 mt-2">{{ $statusActionConfirmBody }}</p>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button
                type="submit"
                form="{{ $statusActionFormId }}"
                class="{{ $statusActionConfirmButtonClass }} btn-sm px-4"
                data-processing-submit
                data-processing-text="{{ $bot->status ? 'Processing pause...' : 'Processing resume...' }}">
                {{ $statusActionConfirmButtonText }}
            </button>
        </x-slot:footer>
    </x-modal>

    {{-- Webhook token rotation confirmation --}}
    <x-modal id="rotateWebhookTokenConfirmModal" theme="dark" footerAlign="end">
        <h5 class="text-white mb-0">Rotate Webhook Token</h5>
        <p class="bot-muted mb-0 mt-2">The previous webhook URL will stop working immediately. Update your TradingView alerts with the new URL before sending more trading alerts.</p>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button
                type="submit"
                form="rotateWebhookTokenForm"
                class="btn btn-primary btn-sm px-4"
                data-processing-submit
                data-processing-text="Processing...">
                Rotate
            </button>
        </x-slot:footer>
    </x-modal>

    @if (!$bot->is_child_bot)
        {{-- Target Price one-time behavior acknowledgement --}}
        <x-modal
            id="botTargetPriceNoticeModal"
            title="Target Price is one-time"
            theme="dark"
            footerAlign="end"
            backdrop="static"
            :keyboard="false"
            :showCloseButton="false">
            <p class="mb-2">
                You selected <strong data-sltp-target-price-context>Target Price</strong>.
            </p>
            <p class="bot-muted mb-2">
                If this Target Price closes the current position, SL/TP turns off automatically so the same absolute price cannot affect the next position.
            </p>
            <p class="bot-muted small mb-0">
                Before the next position, set a new target and re-enable SL/TP. This selection is not saved until you click <strong>Save SL/TP Settings</strong>.
            </p>

            <x-slot:footer>
                <button type="button" class="btn btn-primary btn-sm px-4" data-bs-dismiss="modal">
                    I understand
                </button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Create share link --}}
    @if ($canShareBots ?? false)
    <x-modal id="createShareModal" theme="dark" footerAlign="end">
        <form action="{{ route('user.bots.shares.store', $bot) }}" method="POST" data-ajax-submit>
            @csrf
            <div class="mb-3">
                <label class="form-label">Invite by Email (optional)</label>
                <input type="email" name="email" class="form-control" placeholder="copier@example.com">
                <small class="text-muted">Leave empty to allow anyone with the link to copy.</small>
            </div>
            <div class="mb-3">
                <label class="form-label">Max Copiers (optional)</label>
                <input type="number" name="max_copiers" class="form-control" placeholder="e.g. 10" min="1">
                <small class="text-muted">Maximum number of copiers allowed. Leave empty for unlimited.</small>
            </div>
            <div class="mb-3">
                <label class="form-label">Expires In (days, optional)</label>
                <input type="number" name="expires_in_days" class="form-control" placeholder="e.g. 30" min="1" max="365">
                <small class="text-muted">Link will expire after this many days. Leave empty for no expiry.</small>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit>Create Link</button>
            </div>
        </form>
    </x-modal>
    @endif

    {{-- Close position confirmation --}}
    @if ($canClosePosition)
        <x-modal id="botClosePositionConfirmModal" theme="dark" footerAlign="end">
            <h5 class="text-white mb-0">{{ $closeConfirmTitle }}</h5>
            <p class="bot-muted mb-0 mt-2">{{ $closeConfirmText }}</p>

            <x-slot:footer>
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button
                    type="submit"
                    form="botClosePositionForm"
                    class="btn btn-primary btn-sm px-4"
                    data-processing-submit
                    data-processing-text="Processing...">
                    {{ $closeConfirmButtonText }}
                </button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Open position form --}}
    @if ($canOpenPosition)
        <x-modal id="botOpenPositionModal" theme="dark" footerAlign="end">
            <form action="{{ route('user.bots.open-position', $bot) }}" method="POST" data-ajax-submit>
                @csrf
                @if ($isSpotBot)
                    <input type="hidden" name="position_type" value="long">
                    <p class="bot-muted mb-0">Open a long position for {{ $bot->symbol }} using this bot's saved order size. Active copiers will mirror the successful parent action through queued jobs.</p>
                @else
                    <label class="form-label text-white" for="botOpenPositionType">Direction</label>
                    <select id="botOpenPositionType" name="position_type" class="form-select" required>
                        <option value="long">Long</option>
                        <option value="short">Short</option>
                    </select>
                    <p class="bot-muted small mt-3 mb-0">The parent order runs first. Active copiers will mirror a successful open through queued jobs.</p>
                @endif
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit>Open Position</button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Scheduled action cancellation confirmation --}}
    <x-modal
        id="botScheduledActionCancelModal"
        title="Cancel scheduled action?"
        theme="dark"
        footerAlign="end"
        backdrop="static"
        :keyboard="false">
        <p class="mb-2">
            The pending <strong data-scheduled-action-cancel-label>scheduled action</strong> will be cancelled and will not run when its trigger is reached.
        </p>
        <p class="bot-muted small mb-0">
            Your bot and any currently open position will stay unchanged. The action will remain in Schedule History as Cancelled.
        </p>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Keep action</button>
            <button
                type="submit"
                form=""
                class="btn btn-danger btn-sm px-4"
                data-processing-submit
                data-processing-text="Processing..."
                data-scheduled-action-cancel-confirm
                disabled>
                Yes, cancel action
            </button>
        </x-slot:footer>
    </x-modal>

    {{-- Schedule action form --}}
    @if ($canScheduleActions ?? false)
        <x-modal id="botScheduleActionModal" title="Schedule Action" size="lg" theme="dark" footerAlign="end">
            <form
                id="botScheduleActionForm"
                action="{{ route('user.bots.scheduled-actions.store', $bot) }}"
                method="POST"
                data-ajax-submit
                data-scheduled-action-form
                data-price-url="{{ route('user.bots.scheduled-actions.price', $bot) }}"
                data-symbol="{{ $bot->symbol }}"
                data-timezone="{{ $scheduledActionTimezone ?? 'UTC' }}"
                data-is-spot="{{ $isSpotBot ? '1' : '0' }}">
                @csrf
                {{-- SCHEDULED_ACTION_BROWSER_TIMEZONE_V2 --}}
                <input
                    id="botScheduledTimezone"
                    name="scheduled_timezone"
                    type="hidden"
                    value="{{ $scheduledActionTimezone ?? 'UTC' }}">

                <div class="row bot-scheduled-form-grid">
                    <div class="{{ $isSpotBot ? 'col-12' : 'col-md-6' }}" data-scheduled-action-field>
                        <label class="form-label text-white" for="botScheduledAction">Action</label>
                        <select id="botScheduledAction" name="action" class="form-select" required>
                            <option value="open" {{ !$canOpenPosition ? 'disabled' : '' }}>Open Position</option>
                            <option value="close">Close Position</option>
                        </select>
                    </div>
                    @if ($isSpotBot)
                        <input id="botScheduledPositionType" name="position_type" type="hidden" value="long">
                    @else
                        <div class="col-md-6" data-scheduled-position-type>
                            <label class="form-label text-white" for="botScheduledPositionType">Direction</label>
                            <select id="botScheduledPositionType" name="position_type" class="form-select">
                                <option value="long">Long</option>
                                <option value="short">Short</option>
                            </select>
                        </div>
                    @endif
                    @if (!$canClosePosition)
                        <div class="col-12 bot-muted small bot-scheduled-action-context">No position is open now. A scheduled close will apply to the position that is open when the trigger fires.</div>
                    @endif
                    <div class="col-12" data-scheduled-sl-tp-section>
                        <div class="bot-subpanel bot-scheduled-protection">
                            <input type="hidden" name="sl_tp_enabled" value="0">
                            <div class="bot-scheduled-protection-summary">
                                <div class="form-check form-switch">
                                    <input
                                        id="botScheduledSlTpEnabled"
                                        name="sl_tp_enabled"
                                        class="form-check-input"
                                        type="checkbox"
                                        value="1">
                                    <label class="form-check-label text-white" for="botScheduledSlTpEnabled">
                                        Add Stop-Loss / Take-Profit protection
                                    </label>
                                </div>
                                <div class="bot-muted small bot-scheduled-protection-copy">
                                    Choose how far the price may move after this position opens. These settings apply only to this scheduled position, not the bot's main SL/TP settings.
                                </div>
                            </div>
                            <div class="bot-scheduled-protection-fields d-none" data-scheduled-sl-tp-fields>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label text-white" for="botScheduledStopLossPercentage">Stop-Loss price move (%)</label>
                                        <div class="input-group">
                                            <input
                                                id="botScheduledStopLossPercentage"
                                                name="stop_loss_percentage"
                                                type="number"
                                                class="form-control"
                                                min="0.0001"
                                                max="99.9999"
                                                step="0.0001"
                                                placeholder="e.g. 5">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label text-white" for="botScheduledTakeProfitPercentage">Take-Profit price move (%)</label>
                                        <div class="input-group">
                                            <input
                                                id="botScheduledTakeProfitPercentage"
                                                name="take_profit_percentage"
                                                type="number"
                                                class="form-control"
                                                min="0.0001"
                                                max="1000"
                                                step="0.0001"
                                                placeholder="e.g. 10">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="bot-scheduled-protection-preview" role="status" aria-live="polite">
                                            <strong>Protection preview</strong>
                                            <span data-scheduled-sl-tp-preview>Enter one or both values to see the protection prices.</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label text-white" for="botScheduledTriggerType">When should this happen?</label>
                        <select id="botScheduledTriggerType" name="trigger_type" class="form-select" required>
                            <option value="price_increase_percentage">From price now — increase by percentage</option>
                            <option value="price_decrease_percentage">From price now — decrease by percentage</option>
                            <option value="datetime">By date &amp; time</option>
                            <option value="target_price">Target price</option>
                        </select>
                    </div>
                    <div class="col-md-6" data-scheduled-current-price>
                        <div class="bot-subpanel py-2 px-3">
                            <span class="bot-muted small">Current {{ $bot->symbol }} price</span>
                            <strong class="d-block" data-scheduled-current-price-value>Loading…</strong>
                        </div>
                    </div>
                    <div class="col-md-6" data-scheduled-percentage>
                        <label class="form-label text-white" for="botScheduledPercentage" data-scheduled-percentage-label>Price rise (%)</label>
                        <div class="input-group">
                            <input id="botScheduledPercentage" name="percentage" type="number" class="form-control" min="0.0001" max="1000" step="0.0001" value="1" inputmode="decimal" aria-describedby="botScheduledPercentageGuidance">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-12 bot-scheduled-percentage-guidance-section" data-scheduled-percentage-guidance-section>
                        <div id="botScheduledPercentageGuidance" class="bot-scheduled-field-guidance" data-scheduled-percentage-guidance aria-live="polite">
                            Enter 1 for a 1% rise. Maximum: 1,000%. To use a price such as 80,000, choose “Target price”.
                        </div>
                    </div>
                    <div class="col-md-6 d-none" data-scheduled-target-price>
                        <label class="form-label text-white" for="botScheduledTargetPrice">Target Price</label>
                        <input id="botScheduledTargetPrice" name="target_price" type="number" class="form-control" min="0.00000001" step="0.00000001" placeholder="e.g. 100000">
                    </div>
                    <div class="col-12 d-none" data-scheduled-datetime>
                        <label class="form-label text-white" for="botScheduledFor">Date &amp; Time</label>
                        <input id="botScheduledFor" name="scheduled_for" type="datetime-local" class="form-control">
                        <div class="bot-muted small mt-1">
                            Timezone: <span data-scheduled-timezone-label>{{ $scheduledActionTimezone ?? 'UTC' }}</span>
                        </div>
                    </div>
                    <div class="col-12" data-scheduled-preview>
                        <div class="alert alert-info bot-scheduled-preview mb-0" role="status" aria-live="polite">
                            <strong data-scheduled-preview-title>Trigger preview</strong>
                            <div class="small mt-1" data-scheduled-preview-text>Waiting for the current exchange price…</div>
                        </div>
                    </div>
                </div>

                <p class="bot-muted small bot-scheduled-modal-note mt-3 mb-0">
                    We watch this bot's selected exchange and Live/Testnet mode. When the trigger is reached, the bot sends a market order, so the final fill price may be slightly different.
                </p>

                <div class="d-flex justify-content-end gap-2 bot-scheduled-modal-actions mt-3">
                    <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-scheduled-action-solid btn-sm px-4" data-processing-submit>Schedule Action</button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Manual Scale-In confirmation --}}
    @if ($canScaleIn)
        <x-modal id="botScaleInModal" title="Confirm Scale-In" theme="dark" footerAlign="end">
            <div class="bot-scale-in-intro">
                <span class="bot-scale-in-icon" aria-hidden="true">
                    <i class="fas fa-layer-group"></i>
                </span>
                <div>
                    <div class="bot-scale-in-context">
                        <span class="bot-direction-badge {{ $scaleInDirectionClass }}">{{ $scaleInDirectionLabel }}</span>
                        <span class="bot-scale-in-environment {{ $bot->is_live ? 'is-live' : 'is-testnet' }}">
                            {{ $botModeLabel }} order
                        </span>
                    </div>
                    <h6 class="bot-scale-in-intro-title">Add to the current {{ strtolower($scaleInDirectionLabel) }} position</h6>
                    <p class="bot-scale-in-intro-copy">
                        @if ($isSpotBot)
                            Enter a percentage of the current position investment for this additional Spot BUY.
                        @else
                            Enter a percentage of the current position margin for this same-direction market order.
                        @endif
                    </p>
                </div>
            </div>

            <section class="bot-scale-in-settings" aria-labelledby="botScaleInPercentageLabel">
                <div class="bot-scale-in-field">
                    <label class="bot-scale-in-settings-title" id="botScaleInPercentageLabel" for="botScaleInPercentage">
                        {{ $isSpotBot ? 'Investment Percentage' : 'Margin Percentage' }}
                    </label>
                    <div class="input-group bot-scale-in-input-group mt-2">
                        <input
                            id="botScaleInPercentage"
                            form="botScaleInForm"
                            type="number"
                            name="margin_percentage"
                            class="form-control"
                            min="0.01"
                            max="100"
                            step="0.01"
                            placeholder="e.g. 20"
                            required>
                        <span class="input-group-text">%</span>
                    </div>
                    <p class="bot-scale-in-settings-copy mt-2 mb-0">
                        @if ($isSpotBot)
                            The new BUY uses this percentage of the current position investment. Copied Spot bots apply the same proportional increase to their own investment.
                        @else
                            The new order uses this percentage of the current position margin. Copied Futures bots apply the same proportional increase to their own position margin.
                        @endif
                    </p>
                </div>
            </section>

            <div class="bot-scale-in-warning" role="note">
                <span class="bot-scale-in-warning-icon" aria-hidden="true">
                    <i class="fas fa-exclamation-triangle"></i>
                </span>
                <div>
                    <strong>Position risk will increase</strong>
                    <span>
                        @if ($isSpotBot)
                            Held quantity and cost basis will increase. Potential profit and loss from future price movement will increase, and the weighted acquisition price may change.
                        @else
                            Position size and potential profit and loss will increase. The weighted entry price may change. This does not add isolated collateral.
                        @endif
                    </span>
                </div>
            </div>

            <x-slot:footer>
                <button type="button" class="btn btn-secondary px-4 bot-scale-in-footer-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="botScaleInForm" class="btn btn-primary px-4 bot-scale-in-footer-btn" data-processing-submit data-processing-text="Processing...">Confirm Scale-In</button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Duplicate bot confirmation --}}
    <x-modal id="botDuplicateConfirmModal" theme="dark" footerAlign="end">
        <form action="{{ route('user.bots.duplicate', $bot) }}" method="POST" data-ajax-submit>
            @csrf
            <h5 class="text-white mb-0">Duplicate Bot?</h5>
            <p class="bot-muted mb-0 mt-2">Create a copy of this bot on another exchange account. All settings will be duplicated.</p>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit data-processing-text="Processing...">Duplicate</button>
            </div>
        </form>
    </x-modal>
@endpush

@push('scripts')
    <script src="{{ asset('assets/vendor/libs/chartjs/chart.min.js') }}"></script>
    @vite('resources/js/bot-show.js')
    <script>
        function copyShareLink(url, btn) {
            var input = document.createElement('input');
            input.value = url;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            input.setSelectionRange(0, 99999);
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(input);
            var original = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i>';
            setTimeout(function () { btn.innerHTML = original; }, 2000);
        }

        (function () {
            var toggleForm = document.getElementById('copierToggleForm');
            var toggleTitle = document.getElementById('copierToggleTitle');
            var toggleBody = document.getElementById('copierToggleBody');
            var toggleSubmit = document.getElementById('copierToggleSubmit');

            document.querySelectorAll('[data-copier-toggle]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var email = btn.getAttribute('data-copier-email');
                    var status = btn.getAttribute('data-copier-status');
                    var isPause = status === 'active';

                    toggleForm.action = btn.getAttribute('data-copier-toggle-url') || '';
                    toggleTitle.textContent = isPause ? 'Disable Copier?' : 'Enable Copier?';
                    toggleBody.textContent = isPause
                        ? 'Are you sure you want to disable copying for ' + email + '? Trades will stop being copied until you re-enable.'
                        : 'Enable copying trades for ' + email + '? Re-enabling can be blocked if this share has reached its Max Copiers limit.';
                    toggleSubmit.textContent = isPause ? 'Disable Copier' : 'Enable Copier';
                });
            });
        })();

        (function () {
            var deleteForm = document.getElementById('shareDeleteForm');
            var deleteBody = document.getElementById('shareDeleteBody');
            var deleteSubmit = document.getElementById('shareDeleteSubmit');

            document.querySelectorAll('[data-share-delete]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var email = btn.getAttribute('data-share-email');

                    deleteForm.action = btn.getAttribute('data-share-delete-url') || '';
                    deleteBody.textContent = 'Delete the share link for ' + email + '? Future copied trades will stop for copiers linked to it. This does not close positions already open on copier accounts.';
                });
            });
        })();

        (function () {
            var tabs = document.querySelectorAll('#botDetailTabs [data-bs-toggle="tab"], #botChartTabs [data-bs-toggle="tab"]');
            tabs.forEach(function (tab) {
                tab.addEventListener('shown.bs.tab', function () {
                    history.replaceState(null, '', this.getAttribute('data-bs-target'));
                });
            });
            var hash = window.location.hash;
            if (hash) {
                var tab = document.querySelector('#botDetailTabs [data-bs-toggle="tab"][data-bs-target="' + hash + '"], #botChartTabs [data-bs-toggle="tab"][data-bs-target="' + hash + '"]');
                if (tab) {
                    var instance = bootstrap.Tab.getOrCreateInstance(tab);
                    instance.show();
                }
            }
        })();

        (function () {
            var form = document.getElementById('botSlTpForm');
            if (!form) return;

            var entryInput = document.getElementById('slTpEstimateEntry');
            var sideInput = document.getElementById('slTpEstimateSide');
            var positionSize = Number(form.dataset.positionSize || 0);
            var activeContracts = Number(form.dataset.positionContracts || 0);
            var margin = Number(form.dataset.margin || 0);
            var targetPriceModalElement = document.getElementById('botTargetPriceNoticeModal');
            var BootstrapModal = window.bootstrap && window.bootstrap.Modal;
            var targetPriceModal = targetPriceModalElement && BootstrapModal
                ? new BootstrapModal(targetPriceModalElement)
                : null;
            var targetPriceContext = targetPriceModalElement
                ? targetPriceModalElement.querySelector('[data-sltp-target-price-context]')
                : null;
            var lastTargetPriceSelect = null;

            function showTargetPriceNotice(select) {
                if (!targetPriceModal || select.value !== 'target_price') return;

                lastTargetPriceSelect = select;

                if (targetPriceContext) {
                    targetPriceContext.textContent = select.name === 'stop_loss_type'
                        ? 'Stop-Loss Target Price'
                        : 'Take-Profit Target Price';
                }

                targetPriceModal.show();
            }

            function format(value, decimals) {
                return Number(value).toLocaleString(undefined, {
                    maximumFractionDigits: decimals
                });
            }

            function previewContracts(entry) {
                if (activeContracts > 0) {
                    return activeContracts;
                }

                return entry > 0 && positionSize > 0
                    ? positionSize / entry
                    : 0;
            }

            function render(prefix, isStop) {
                var type = form.querySelector('[name="' + prefix + '_type"]').value;
                var value = Number(form.querySelector('[name="' + prefix + '_value"]').value || 0);
                var entry = entryInput ? Number(entryInput.value || 0) : 0;
                var contracts = previewContracts(entry);
                var direction = sideInput && sideInput.value === 'short' ? -1 : 1;
                var pnlDirection = isStop ? -1 : 1;
                var priceOutput = form.querySelector('[data-sltp-output="' + (isStop ? 'stop-price' : 'take-profit-price') + '"]');
                var pnlOutput = form.querySelector('[data-sltp-output="' + (isStop ? 'stop-pnl' : 'take-profit-pnl') + '"]');
                var price = null;
                var pnl = null;

                if (!type || value <= 0) {
                    priceOutput.textContent = '--';
                    pnlOutput.textContent = '--';
                    return;
                }

                if (!entryInput || entry <= 0) {
                    priceOutput.textContent = 'Enter a reference entry price';
                    pnlOutput.textContent = 'Enter a reference entry price';
                    return;
                    }

                if (type === 'percentage') {
                    price = entry > 0 ? entry * (1 + direction * pnlDirection * value / 100) : null;
                    pnl = entry > 0 && contracts > 0
                        ? entry * contracts * value / 100 * pnlDirection
                        : null;
                } else if (type === 'fixed_usdt') {
                    pnl = value * pnlDirection;
                    price = entry > 0 && contracts > 0
                        ? entry + pnl * direction / contracts
                        : null;
                } else if (type === 'target_price') {
                    price = value;
                    pnl = entry > 0 && contracts > 0
                        ? direction * (price - entry) * contracts
                        : null;
                }

                priceOutput.textContent = price > 0 ? format(price, 8) + ' USDT' : 'Enter reference entry price';

                if (pnl === null) {
                    pnlOutput.textContent = 'Enter reference entry price';
                } else if (pnl * pnlDirection <= 0) {
                    pnlOutput.textContent = 'Invalid target for selected ' + (sideInput ? sideInput.value : 'position') + ' side';
                } else {
                    pnlOutput.textContent = format(Math.abs(pnl), 2) + ' USDT'
                        + (margin > 0 ? ' (' + format(Math.abs(pnl) / margin * 100, 2) + '% of margin)' : '');
                }
            }

            function updateEstimates() {
                render('stop_loss', true);
                render('take_profit', false);
            }

            var selectors = '[name="stop_loss_type"], [name="stop_loss_value"], [name="take_profit_type"], [name="take_profit_value"]';
            if (entryInput) selectors += ', #slTpEstimateEntry';
            if (sideInput) selectors += ', #slTpEstimateSide';

            form.querySelectorAll(selectors).forEach(function (input) {
                input.addEventListener('input', updateEstimates);
                input.addEventListener('change', updateEstimates);
            });

            form.querySelectorAll('[name="stop_loss_type"], [name="take_profit_type"]').forEach(function (select) {
                select.addEventListener('change', function () {
                    showTargetPriceNotice(select);
                });
            });

            if (targetPriceModalElement) {
                targetPriceModalElement.addEventListener('hidden.bs.modal', function () {
                    if (lastTargetPriceSelect) lastTargetPriceSelect.focus();
                });
            }

            updateEstimates();
        })();

        (function () {
            var tabStorageKey = 'bot-active-tab-' + window.location.pathname;
            var tabList = document.getElementById('botDetailTabs');
            if (!tabList) return;

            var tabs = tabList.querySelectorAll('[data-bs-toggle="tab"]');

            function saveActiveTab(tabId) {
                localStorage.setItem(tabStorageKey, tabId);
            }

            function restoreActiveTab() {
                var savedTabId = localStorage.getItem(tabStorageKey);
                if (!savedTabId) return;

                var savedTab = document.querySelector(savedTabId);
                if (savedTab) {
                    var tabInstance = new bootstrap.Tab(savedTab);
                    tabInstance.show();
                }
            }

            tabs.forEach(function (tab) {
                tab.addEventListener('shown.bs.tab', function (e) {
                    saveActiveTab('#' + e.target.id);
                });
            });

            document.addEventListener('DOMContentLoaded', restoreActiveTab);
        })();
    </script>
@endpush

@include('user.bots.partials.ui-styles')
@include('user.bots.partials.copy-script')
