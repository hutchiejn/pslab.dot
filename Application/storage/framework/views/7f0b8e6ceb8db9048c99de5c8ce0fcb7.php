<?php $__env->startPush('styles'); ?>
    <?php echo $__env->make('user.bots.partials.scheduled-action-modal-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <style>
        /* Follow the bot panel theme, rather than forcing a dark Bootstrap table. */
        [data-sltp-positions-preview] .bot-sltp-preview-table {
            --bs-table-bg: transparent;
            --bs-table-color: inherit;
            --bs-table-border-color: var(--bs-border-color, #dee2e6);
            color: inherit;
            background: transparent;
        }
        [data-sltp-positions-preview] .bot-sltp-preview-table > :not(caption) > * > * {
            background-color: transparent;
            color: inherit;
            box-shadow: none;
            padding: .65rem .55rem;
            vertical-align: middle;
        }
        [data-sltp-positions-preview] .bot-sltp-preview-table thead th {
            font-weight: 600;
            border-bottom-width: 2px;
            white-space: nowrap;
        }
        [data-sltp-positions-preview] .bot-sltp-preview-table [data-sltp-cell$="-movement"] {
            font-size: .75rem;
            color: var(--bs-secondary-color, #64748b);
        }
        [data-sltp-positions-preview] [data-sltp-cell="stop-pnl"].bot-sltp-estimate {
            color: var(--bot-danger);
        }
        [data-sltp-positions-preview] [data-sltp-cell="take-profit-pnl"].bot-sltp-estimate {
            color: var(--bot-accent);
        }
    </style>
<?php $__env->stopPush(); ?>

<?php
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
    $executionTargets = $bot->executionTargets
        ->sortBy(fn ($target) => (int) $target->exchange_api_key_id === (int) $bot->exchange_api_key_id ? 0 : 1)
        ->values();
    $isMultiTargetBot = $executionTargets->count() > 1;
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
    // A single execution-target row is the entry authority even if the legacy
    // bot row or a historical baseline has drifted out of sync.
    $singleExecutionTarget = !$isMultiTargetBot ? $bot->executionTargets->first() : null;
    $positionSize = (float) ($singleExecutionTarget?->order_size ?? $bot->order_size);
    $configuredLeverage = max(1, (int) ($singleExecutionTarget?->leverage ?? $bot->leverage));
    $effectiveMarginUsed = $isSpotBot ? $positionSize : ($positionSize / $configuredLeverage);
    // The active order uses order_size; the history service intentionally
    // returns a historical baseline, which may differ after compounding/edits.
    $marginUsed = $effectiveMarginUsed;
    $startingMargin = isset($manualInitialMargin) ? (float) $manualInitialMargin : $marginUsed;
    $fixedMarginHistoryDiffers = !in_array(strtolower((string) $bot->investment_type), ['compounding'], true)
        && abs($startingMargin - $marginUsed) > max(0.05, $marginUsed * 0.01);
    $isCompounding = strtolower((string) $bot->investment_type) === 'compounding';
    $compoundingPercentage = max(0, min(100, (float) ($bot->compounding_percentage ?? 0)));
    $compoundingRate = $compoundingPercentage / 100;
    $samplePositiveNetPnl = 10.0;
    $sampleNegativeNetPnl = -8.0;
    $nextMarginPositive = $startingMargin + ($samplePositiveNetPnl * $compoundingRate);
    $nextMarginNegative = $startingMargin + ($sampleNegativeNetPnl * $compoundingRate);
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
    // Kept for the existing SL/TP estimation modal; no legacy P&L widget is rendered.
    $activePnlSnapshot = $botDetailSnapshot['active_position'] ?? null;
    $hasTrackedActivePosition = (bool) ($botDetailSnapshot['has_active_position'] ?? false);
?>

<?php $__env->startSection('title', $bot->name); ?>
<?php $__env->startSection('back', route('user.bots.index')); ?>

<?php $__env->startSection('content'); ?>
    <div class="bot-ui">
        <?php
            $botExchange = $bot->exchangeApiKey->exchange ?? null;
            $botExchangeName = $botExchange->name ?? 'Unknown Exchange';
        ?>
        <div class="bot-hero">
            <div class="d-flex align-items-center gap-3">
                <div class="symbol-icon-wrapper flex-shrink-0">
                    <?php if($botSymbolInfo && $botSymbolInfo->logo_url): ?>
                        <img src="<?php echo e($botSymbolInfo->logo_url); ?>" alt="<?php echo e($bot->symbol); ?>" class="bot-symbol-logo rounded-circle shadow-sm" width="44" height="44">
                    <?php else: ?>
                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 44px; height: 44px; font-size: 16px; font-weight: 700;">
                            <?php echo e(substr($bot->symbol, 0, 1)); ?>

                        </div>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="bot-eyebrow">
                        <i class="fas fa-robot"></i> <?php echo e($bot->symbol); ?>

                        <span class="d-inline-flex align-items-center gap-2">
                            <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i>
                            <?php if($isMultiTargetBot): ?>
                                <span class="rounded-circle bg-secondary d-inline-flex align-items-center justify-content-center text-white shadow-sm" style="width: 18px; height: 18px; font-size: 9px;">
                                    <i class="fas fa-layer-group"></i>
                                </span>
                                <span><?php echo e($executionTargets->count()); ?> Execution Targets</span>
                            <?php elseif($botExchange && $botExchange->logo_url): ?>
                                <img src="<?php echo e($botExchange->logo_url); ?>" alt="<?php echo e($botExchangeName); ?>" class="rounded-circle shadow-sm" width="18" height="18">
                                <span><?php echo e($botExchangeName); ?></span>
                            <?php else: ?>
                                <span class="rounded-circle bg-secondary d-inline-flex align-items-center justify-content-center text-white shadow-sm" style="width: 18px; height: 18px; font-size: 10px; font-weight: 700;">
                                    <?php echo e(substr($botExchangeName, 0, 1)); ?>

                                </span>
                                <span><?php echo e($botExchangeName); ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                        <h5 class="mb-0"><?php echo e($bot->name); ?></h5>
                        <span class="bot-badge <?php echo e($botModeBadgeClass); ?>"><?php echo e($botModeLabel); ?></span>
                    </div>
                    <?php echo $__env->make('user.bots.partials.parent-bot-reference', ['bot' => $bot], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <p class="mb-0">Review webhook setup, recent bot activity, and position history for this bot.</p>
                </div>
            </div>
            <div class="bot-card-actions">
                <a href="<?php echo e(route('user.operations.index', ['bot' => $bot->hash])); ?>" class="btn btn-light btn-sm">
                    <i class="fas fa-tasks me-1"></i>Operations
                </a>
                <span class="bot-badge <?php echo e($statusClass); ?>"><?php echo e($statusLabel); ?></span>
                <form id="<?php echo e($statusActionFormId); ?>" action="<?php echo e($statusActionRoute); ?>" method="POST" data-ajax-submit>
                    <?php echo csrf_field(); ?>
                    <?php if($bot->status): ?>
                        <input type="hidden" name="pause_request_id" value="<?php echo e(old('pause_request_id', $pauseRequestId)); ?>">
                    <?php endif; ?>
                    <button
                        type="button"
                        class="<?php echo e($statusActionButtonClass); ?>"
                        data-bs-toggle="modal"
                        data-bs-target="#botStatusConfirmModal"><?php echo e($statusActionLabel); ?></button>
                </form>
                <?php if($canOpenPosition): ?>
                    <button
                        id="botOpenPositionTrigger"
                        type="button"
                        class="btn btn-success btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#botOpenPositionModal">Open Position</button>
                <?php endif; ?>
                <?php if($canClosePosition): ?>
                    <form
                        id="botClosePositionForm"
                        action="<?php echo e(route('user.bots.close-position', $bot)); ?>"
                        method="POST"
                        data-bot-close-position-form="true" data-ajax-submit>
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="close_request_id" value="<?php echo e(old('close_request_id', $closeRequestId)); ?>">
                        <button
                            type="button"
                            class="btn btn-danger btn-sm"
                            data-bot-close-position-trigger="true"
                            data-bs-toggle="modal"
                            data-bs-target="#botClosePositionConfirmModal"
                            data-processing-text="Processing..."><?php echo e($closeButtonLabel); ?></button>
                    </form>
                <?php endif; ?>
                <?php if($showScaleInAction ?? $canScaleIn): ?>
                    <form
                        id="botScaleInForm"
                        action="<?php echo e(route('user.bots.scale-in', $bot)); ?>"
                        method="POST" data-ajax-submit>
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="scale_in_request_id" value="<?php echo e(old('scale_in_request_id', $scaleInRequestId)); ?>">
                        <?php if($scaleInProtectionLocked ?? false): ?>
                            <span
                                class="d-inline-block"
                                title="Scale-In is temporarily locked while SL/TP protection is being reconciled.">
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    disabled
                                    aria-disabled="true">Scale In</button>
                            </span>
                        <?php else: ?>
                            <button
                                type="button"
                                class="btn btn-outline-primary btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#botScaleInModal">Scale In</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
                <?php if($canScheduleActions ?? false): ?>
                    
                    <button
                        type="button"
                        class="btn btn-scheduled-action btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#botScheduleActionModal">Schedule Action</button>
                <?php endif; ?>
                <div class="dropdown">
                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="botActionsDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        Actions
                    </button>
                    <div class="dropdown-menu dropdown-menu-dark dropdown-menu-end" aria-labelledby="botActionsDropdown">
                        <a href="<?php echo e(route('user.bots.logs', $bot)); ?>" class="dropdown-item">View Logs</a>
                        <?php if(!$bot->is_child_bot && ($canShareBots ?? false)): ?>
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#botDuplicateConfirmModal">
                                Duplicate
                            </button>
                        <?php endif; ?>
                        <a href="<?php echo e(route('user.bots.edit', $bot)); ?>" class="dropdown-item" <?php if($isMultiTargetBot): ?> data-bs-toggle="modal" data-bs-target="#botMultiExchangeEditSafetyModal" data-multi-exchange-edit data-bot-name="<?php echo e($bot->name); ?>" <?php endif; ?>>Edit</a>
                    </div>
                </div>
            </div>
        </div>

        <?php if($bot->is_child_bot): ?>
            <?php if($copierPreferences && $copierPreferences->parentBot): ?>
                <?php $coinPreferenceErrors = $errors->has('symbol_filter') || $errors->has('symbol_filter.*'); ?>
                <div class="bot-panel mt-3 mb-4">
                    <div class="bot-panel-header">
                        <h6 class="bot-panel-title mb-0">Copier Coin Preferences</h6>
                        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="collapse" data-bs-target="#copierCoinPreferenceEditor" aria-controls="copierCoinPreferenceEditor" aria-expanded="<?php echo e($coinPreferenceErrors ? 'true' : 'false'); ?>">Edit Preferences</button>
                    </div>
                    <div class="bot-panel-body">
                        <div class="d-flex flex-wrap gap-2" data-copier-preferred-coins role="group" aria-label="Preferred coins">
                            <?php $__empty_1 = true; $__currentLoopData = $copierPreferences->symbol_filter ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $coin): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <span class="bot-badge bot-badge-active"><?php echo e($coin); ?></span>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <span class="bot-badge bot-badge-active">All parent coins</span>
                                <?php $__currentLoopData = $parentCoinOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $coin): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><span class="bot-badge bot-badge-draft"><?php echo e($coin); ?></span><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <?php endif; ?>
                        </div>
                        <div id="copierCoinPreferenceEditor" class="collapse<?php echo e($coinPreferenceErrors ? ' show' : ''); ?>">
                        <form method="POST" class="mt-3" action="<?php echo e(route('user.bots.copy-symbol-filter.update', $bot)); ?>">
                            <?php echo csrf_field(); ?>
                            <?php echo method_field('PATCH'); ?>
                            <label for="child-symbol-filter" class="form-label">Follow selected parent coins</label>
                            <select id="child-symbol-filter" class="form-select" name="symbol_filter[]" multiple size="4">
                                <?php $__currentLoopData = $parentCoinOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $coin): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($coin); ?>" <?php if(in_array($coin, (array) old('symbol_filter', $copierPreferences->symbol_filter ?? []), true)): echo 'selected'; endif; ?>><?php echo e($coin); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <small class="d-block text-muted mt-2">Leave empty to follow all actual parent trades. The current execution engine handles only the parent's primary coin; the other selections are saved for multi-coin support. Removing a coin does not block a pending position close.</small>
                            <?php $__errorArgs = ['symbol_filter'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                            <?php $__errorArgs = ['symbol_filter.*'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><small class="text-danger"><?php echo e($message); ?></small><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                            <button type="submit" class="btn btn-primary btn-sm mt-3">Save Coin Preferences</button>
                            <a href="<?php echo e(route('user.bots.show', $bot)); ?>" class="btn btn-light btn-sm mt-3">Cancel</a>
                        </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <?php echo $__env->make('user.bots.partials.copy-execution-coverage', ['coverage' => $childCopyExecutionSummary ?? null], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <?php endif; ?>

        <?php echo $__env->make('user.bots.partials.target-overview', ['overview' => $botTargetOverview], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <?php $hasPendingSchedule = ($pendingScheduledActions ?? collect())->count() > 0; ?>
        <div class="bot-panel bot-scheduled-actions-panel mt-3 mb-4">
            <div class="bot-panel-header bot-scheduled-actions-header">
                <button
                    type="button"
                    class="bot-scheduled-actions-toggle"
                    data-bs-toggle="collapse"
                    data-bs-target="#botScheduledActionsCollapse"
                    aria-expanded="<?php echo e($hasPendingSchedule ? 'true' : 'false'); ?>"
                    aria-controls="botScheduledActionsCollapse">
                    <span>
                        <span class="bot-panel-title d-block mb-1">Scheduled Actions</span>
                        <span class="bot-panel-subtitle d-block">One-time open or close actions waiting for a date/time or market-price trigger.</span>
                    </span>
                    <i class="fas fa-chevron-up bot-scheduled-actions-chevron" aria-hidden="true"></i>
                </button>
                <span class="bot-badge bot-badge-draft bot-scheduled-actions-count"><?php echo e(($pendingScheduledActions ?? collect())->count()); ?> pending</span>
            </div>
            <div class="collapse <?php echo e($hasPendingSchedule ? 'show' : ''); ?>" id="botScheduledActionsCollapse">
                <div class="bot-panel-body">

                    <?php echo $__env->make('user.bots.partials.scheduled-action-list', [
                        'scheduleItems' => $pendingScheduledActions ?? collect(),
                        'allowCancellation' => true,
                        'showHistoryTime' => false,
                        'emptyTitle' => 'No pending scheduled actions',
                        'emptyMessage' => 'Use Schedule Action to create a one-time open or close trigger.',
                    ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            </div>
        </div>

        <?php if(!empty($botPerformanceBreakdown['trade_breakdown'])): ?>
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
        <?php endif; ?>

        <?php if (! ($isMultiTargetBot)): ?>
        <div class="bot-metric-grid">
            <div class="bot-metric">
                <span class="bot-metric-label">Cumulative P&amp;L</span>
                <span class="bot-metric-value <?php echo e($pnlColor); ?>">
                    <?php echo e($summaryCumulativePnl > 0 ? '+' : ''); ?><?php echo e(number_format($summaryCumulativePnl, 2)); ?> USDT
                </span>
            </div>
            <div class="bot-metric">
                <span class="bot-metric-label">Win Rate</span>
                <span class="bot-metric-value">
                    <?php if(!is_null($summaryWinRate)): ?>
                        <?php echo e(number_format((float) $summaryWinRate, 1)); ?>%
                    <?php else: ?>
                        --
                    <?php endif; ?>
                </span>
            </div>
            <div class="bot-metric">
                <span class="bot-metric-label">Trades</span>
                <span class="bot-metric-value"><?php echo e($summaryTotalTrades); ?> (<?php echo e($summaryTotalWins); ?>W / <?php echo e($summaryTotalLosses); ?>L)</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if(!empty($botPerformanceBreakdown['trade_breakdown'])): ?>
            <div class="collapse bot-more-metrics-panel" id="botMoreMetricsPanel">
                <?php echo $__env->make('user.bots.partials.extra-metrics', ['metrics' => $botPerformanceBreakdown, 'formatBotDate' => $formatBotDate], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            </div>
        <?php endif; ?>

        <?php if(!empty($disabledSymbolExchanges)): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-exclamation-triangle mt-1" aria-hidden="true"></i>
                <div>
                    <strong class="d-block mb-1"><?php echo e($bot->symbol); ?> disabled by the administrator</strong>
                    <span>New entries and Scale-In are blocked on <?php echo e(implode(', ', $disabledSymbolExchanges)); ?>. Existing positions can still close.</span>
                </div>
            </div>
        <?php endif; ?>

        <?php if($isAwaitingFlatSync): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-clock-rotate-left mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Awaiting flat confirmation</strong>
                    <span>This bot was activated while the exchange already had an open position<?php echo e($awaitingFlatLabel); ?>. New entry alerts stay blocked until that position closes or the account confirms the symbol is flat again.</span>
                    <form action="<?php echo e(route('user.bots.confirm-exchange-flat', $bot)); ?>" method="POST" class="mt-3" data-ajax-submit>
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn btn-outline-warning btn-sm" data-processing-submit data-processing-text="Checking exchange...">
                            Confirm exchange is flat
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if(!$isSpotBot && !$hasReviewedMarginMode): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Margin mode review required</strong>
                    <span>This futures bot was created before margin mode was required. Open Edit Bot, choose isolated or cross, then save before it can place new entry or reversal trades.</span>
                </div>
            </div>
        <?php endif; ?>

        <?php if(!empty($exchangeRetirementContext) && ($exchangeRetirementContext['state'] ?? 'active') !== 'active'): ?>
            <div class="bot-callout bot-callout-warning mb-4">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <?php if(($exchangeRetirementContext['state'] ?? '') === 'creation_blocked'): ?>
                        <strong class="d-block mb-1"><?php echo e($botExchangeName); ?> retirement countdown</strong>
                        <span>
                            New API keys and bots are disabled for this exchange.
                            <?php if(!is_null($exchangeRetirementContext['countdown_days'] ?? null)): ?>
                                Existing bots can execute for <?php echo e(max(0, (int) $exchangeRetirementContext['countdown_days'])); ?> more day(s).
                            <?php endif; ?>
                        </span>
                    <?php elseif(($exchangeRetirementContext['state'] ?? '') === 'retired'): ?>
                        <strong class="d-block mb-1"><?php echo e($botExchangeName); ?> is retired</strong>
                        <span>Trading execution is disabled for this exchange. Close any remaining positions manually on the exchange account if needed.</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-xl-4">
                <div class="bot-sidebar-stack">
                    <div class="bot-panel bot-configuration-panel">
                        <div class="bot-panel-header"><div><h6 class="bot-panel-title mb-1">Bot Configuration &amp; Execution Rules</h6><p class="bot-panel-subtitle mb-0">Bot-wide rules applied across its execution accounts.</p></div><span class="bot-badge bot-badge-draft">Global</span></div>
                        <div class="bot-panel-body">
                            <?php echo $__env->make('user.bots.partials.execution-rules', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                            <div class="bot-config-details mt-3"><h6 class="bot-rule-heading">Investment &amp; account details</h6>
                            <dl class="bot-kv">
                                <?php if (! ($isMultiTargetBot)): ?>
                                    <dt>Exchange API</dt>
                                    <dd><?php echo e(optional($bot->exchangeApiKey)->name ?: 'Missing API Key'); ?></dd>
                                <?php endif; ?>
                                <dt>Behavior</dt>
                                <dd><?php echo e(ucfirst($bot->bot_type)); ?></dd>
                                <?php if($isSpotBot): ?>
                                    <dt>Entry direction</dt>
                                    <dd>Long only</dd>
                                <?php endif; ?>
                                <?php if(!$isSpotBot): ?>
                                    <dt>Margin Mode</dt>
                                    <dd>
                                        <?php if($hasReviewedMarginMode): ?>
                                            <?php echo e($marginModeLabel); ?>

                                        <?php else: ?>
                                            <span class="text-warning">Needs review</span>
                                        <?php endif; ?>
                                    </dd>
                                <?php endif; ?>
                                <?php if (! ($isMultiTargetBot)): ?>
                                    <dt>Investment Type</dt>
                                    <dd><?php echo e($bot->investment_type); ?></dd>
                                    <?php if($isCompounding): ?>
                                        <dt>Compounding Rate</dt>
                                        <dd><?php echo e(number_format($compoundingPercentage, 2)); ?>%</dd>
                                    <?php endif; ?>
                                    <dt><?php echo e($isSpotBot ? 'Configured Quote Spend' : 'Configured Entry Margin'); ?></dt>
                                    <dd><?php echo e(number_format($marginUsed, 2)); ?> USDT</dd>
                                    <?php if (! ($isSpotBot)): ?>
                                        <dt>Configured Entry Notional</dt>
                                        <dd><?php echo e(number_format($positionSize, 2)); ?> USDT</dd>
                                    <?php endif; ?>
                                    <?php if($fixedMarginHistoryDiffers): ?>
                                        <dt>Margin History Mismatch</dt>
                                        <dd class="text-warning">
                                            Saved baseline: <?php echo e(number_format($startingMargin, 2)); ?> USDT.
                                            New orders use the configured amount above. Check with the read-only order-sizing audit.
                                        </dd>
                                    <?php endif; ?>
                                    <?php if($isCompounding): ?>
                                        <dt>Starting Margin (History)</dt>
                                        <dd><?php echo e(number_format($startingMargin, 2)); ?> USDT</dd>
                                    <?php endif; ?>
                                    
                                    <?php if(!is_null($currentPositionMargin ?? null)): ?>
                                        <dt>Current Position Margin</dt>
                                        <dd><?php echo e(number_format($currentPositionMargin, 2)); ?> USDT</dd>
                                    <?php endif; ?>
                                    <?php if($isCompounding): ?>
                                        <dt>Compounded Margin</dt>
                                        <dd><?php echo e(number_format($effectiveMarginUsed, 2)); ?> USDT</dd>
                                    <?php endif; ?>
                                    <dt>Leverage</dt>
                                    <dd><?php echo e($configuredLeverage); ?>x</dd>
                                <?php endif; ?>
                                <dt>Trading Days</dt>
                                <dd><?php echo e($tradingDays); ?> <?php echo e($tradingDays === 1 ? 'Day' : 'Days'); ?></dd>
                            </dl>
                            <?php if($isCompounding && !$isMultiTargetBot): ?>
                                <div class="bot-callout mt-4" id="compoundingPreviewPanel">
                                    <i class="fas fa-chart-line mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1">Compounding Preview</strong>
                                        <span class="d-block">Based on historical starting margin <?php echo e(number_format($startingMargin, 2)); ?> USDT and compounding rate <?php echo e(number_format($compoundingPercentage, 2)); ?>%.</span>
                                        <span class="d-block mt-1">
                                            If net PnL is +<?php echo e(number_format($samplePositiveNetPnl, 2)); ?>:
                                            next margin = <?php echo e(number_format($nextMarginPositive, 2)); ?> USDT,
                                            next exposure = <?php echo e(number_format($nextPositionSizePositive, 2)); ?> USDT.
                                        </span>
                                        <span class="d-block">
                                            If net PnL is <?php echo e(number_format($sampleNegativeNetPnl, 2)); ?>:
                                            next margin = <?php echo e(number_format($nextMarginNegative, 2)); ?> USDT,
                                            next exposure = <?php echo e(number_format($nextPositionSizeNegative, 2)); ?> USDT.
                                        </span>
                                    </div>
                                </div>
                            <?php endif; ?>

                            </div>
                        </div>
                    </div>

                    <?php if (! (app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request()))): ?>
                        <details class="bot-panel bot-detail-disclosure mt-3">
                            <summary class="bot-detail-disclosure-summary">
                                <span>Terms &amp; risk acceptance</span>
                                <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
                            </summary>
                            <div class="bot-panel-body">
                                <?php if($bot->bot_terms_accepted_at): ?>
                                    <dl class="bot-kv mb-0">
                                        <dt>Accepted at</dt>
                                        <dd><time datetime="<?php echo e($bot->bot_terms_accepted_at->toIso8601String()); ?>"><?php echo e($bot->bot_terms_accepted_at->format('M j, Y H:i:s')); ?> UTC</time></dd>
                                        <dt>IP address</dt>
                                        <dd class="text-break"><?php echo e($bot->bot_terms_accepted_ip ?? 'Unavailable'); ?></dd>
                                    </dl>
                                <?php else: ?>
                                    <p class="bot-muted mb-0">No acceptance record is available for this bot.</p>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <?php if (! ($bot->is_child_bot)): ?>
                    <div class="bot-panel mt-3" id="webhook-setup">
                        <div class="bot-panel-header">
                            <div>
                                <h6 class="bot-panel-title mb-1">TradingView Webhook Integration <span class="bot-webhook-status <?php echo e($bot->webhook_connection_status === \App\Models\Bot::WEBHOOK_CONNECTION_VERIFIED ? 'is-verified' : ''); ?>" title="<?php echo e($bot->webhook_connection_status === \App\Models\Bot::WEBHOOK_CONNECTION_VERIFIED ? 'Webhook verified' : 'Awaiting webhook verification'); ?>"></span></h6>
                                <p class="bot-panel-subtitle mb-0">Copy URL and templates, then paste them into TradingView alerts.</p>
                            </div>
                        </div>
                        <div class="bot-panel-body">
                            <label class="form-label" for="webhookSidebarUrl<?php echo e($bot->id); ?>">Private Webhook Listener Endpoint</label>
                            <div class="bot-copy-row bot-webhook-endpoint">
                                <input id="webhookSidebarUrl<?php echo e($bot->id); ?>" class="form-control font-monospace bot-copy-field" value="<?php echo e(route('tradingview-bots.webhook', $bot->webhook_url)); ?>" readonly>
                                <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="webhookSidebarUrl<?php echo e($bot->id); ?>">Copy</button>
                            </div>
                            <div class="bot-webhook-meta"><small class="bot-muted">Keep this URL private.</small>
                            <form id="rotateWebhookTokenForm" action="<?php echo e(route('user.bots.rotate-webhook-token', $bot)); ?>" method="POST" class="m-0" data-ajax-submit>
                                <?php echo csrf_field(); ?>
                                <button type="button"
                                        class="btn btn-bot-details btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#rotateWebhookTokenConfirmModal">
                                    <i class="fas fa-sync-alt me-1" aria-hidden="true"></i>Rotate Token
                                </button>
                            </form>
                            </div>
                            <p class="bot-rule-help">Rotation immediately disables the old URL. Update your TradingView alerts.</p>
                                    <?php echo $__env->make('partials.trading-bots.webhook-setup', [
                                        'bot' => $bot,
                                        'manualTestPayloadsEnabled' => $manualTestPayloadsEnabled,
                                        'compactSidebar' => true,
                                    ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                            <?php if($isSpotBot): ?>
                                <div class="bot-callout mt-4">
                                    <i class="fas fa-wallet mt-1"></i>
                                    <div>
                                        <strong class="d-block mb-1">Spot close behavior</strong>
                                        <span class="d-block">The manual close button sells the full available base balance for <code><?php echo e($bot->symbol); ?></code>. Spot bots only accept long-entry and long-exit signals.</span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if($isMultiTargetBot): ?>
                        <details class="bot-panel bot-detail-disclosure bot-execution-target-panel" id="botExecutionTargetSettings">
                            <summary class="bot-detail-disclosure-summary">
                                <span>Full execution target settings</span>
                                <span class="bot-detail-disclosure-aside"><?php echo e(($executionTargets ?? collect())->count()); ?> accounts <i class="fas fa-chevron-down" aria-hidden="true"></i></span>
                            </summary>
                            <div class="bot-panel-body">
                                <?php $__currentLoopData = $executionTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $targetAccount = $target->exchangeApiKey;
                                        $targetExchange = $targetAccount?->exchange;
                                        $targetExchangeName = $targetExchange?->displayLabel() ?? $targetExchange?->name ?? 'Unknown Exchange';
                                        $targetAccountName = $targetAccount?->name ?: 'Missing API Key';
                                        $targetIsSpot = $targetExchange?->isSpotMarket() ?? false;
                                        $targetLeverage = max(1, (int) $target->leverage);
                                        $targetInvestment = $targetIsSpot
                                            ? (float) $target->order_size
                                            : ((float) $target->order_size / $targetLeverage);
                                        $targetIsCompounding = strtolower((string) $target->investment_type) === 'compounding';
                                    ?>
                                    <section class="bot-execution-target-card <?php echo e($loop->last ? '' : 'mb-3'); ?>">
                                        <div class="w-100">
                                            <strong class="d-block"><?php echo e($loop->iteration); ?> · <?php echo e($targetExchangeName); ?></strong>
                                            <small class="bot-muted d-block mb-3"><?php echo e($targetAccountName); ?></small>
                                            <dl class="bot-kv mb-0">
                                                <dt>Market</dt>
                                                <dd><?php echo e($targetIsSpot ? 'Spot' : 'Futures'); ?> · <?php echo e($targetAccount?->is_live ? 'Live' : 'Testnet'); ?></dd>
                                                <dt>Investment Type</dt>
                                                <dd><?php echo e($target->investment_type); ?></dd>
                                                <dt><?php echo e($targetIsSpot ? 'Quote Spend' : 'Initial Margin'); ?></dt>
                                                <dd><?php echo e(number_format($targetInvestment, 2)); ?> USDT</dd>
                                                <?php if($targetIsCompounding): ?>
                                                    <dt>Compounding Percentage</dt>
                                                    <dd><?php echo e(number_format((float) $target->compounding_percentage, 2)); ?>%</dd>
                                                <?php endif; ?>
                                                <?php if (! ($targetIsSpot)): ?>
                                                    <dt>Leverage</dt>
                                                    <dd><?php echo e($targetLeverage); ?>x</dd>
                                                <?php endif; ?>
                                            </dl>
                                        </div>
                                    </section>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </details>
                    <?php endif; ?>

                </div>
            </div>

            <div class="col-xl-8">
                <div class="bot-tabs-shell">
                    <div class="bot-tab-list nav" id="botDetailTabs" role="tablist" aria-label="Bot detail sections">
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
                        <?php if(!$bot->is_child_bot): ?>
                            <button class="bot-tab-trigger" id="bot-shares-tab" data-bs-toggle="tab" data-bs-target="#bot-shares-pane" type="button" role="tab" aria-controls="bot-shares-pane" aria-selected="false">
                                <span class="bot-tab-icon"><i class="fas fa-share-nodes"></i></span>
                                <span>
                                    <strong>Shares &amp; Copiers</strong>
                                    <small><?php echo e($bot->active_copiers_count ?? 0); ?> active copier(s)</small>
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
                                    <small><?php echo e($scheduledActionHistory->total()); ?> past action<?php echo e($scheduledActionHistory->total() === 1 ? '' : 's'); ?></small>
                                </span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="tab-content bot-tab-content">
                        <div class="tab-pane fade show active" id="bot-positions-pane" role="tabpanel" aria-labelledby="bot-positions-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Positions</h6>
                                        <p class="bot-panel-subtitle mb-0">Historical and active trading positions. SL/TP badges indicate configuration, not confirmed monitoring.</p>
                                    </div>
                                </div>
                                <?php echo $__env->make('user.bots.partials.position-explorer', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                            </div>

                            <?php if($botLivePnlMonitor): ?>
                                <section class="bot-panel mt-4 bot-live-monitor" data-bot-live-pnl-monitor data-bot-monitor-quantity-unit="<?php echo e($isSpotBot ? 'units' : 'contracts'); ?>" aria-label="Live position P&L monitor">
                                    
                                    <script type="application/json" data-bot-monitor-initial><?php echo json_encode($botLivePnlMonitor, 15, 512) ?></script>
                                    <div class="bot-panel-header bot-live-monitor-header">
                                        <div>
                                            <h6 class="bot-panel-title mb-1"><i class="fas fa-wave-square me-2" aria-hidden="true"></i>Live P&amp;L Monitor</h6>
                                            <p class="bot-panel-subtitle mb-0">Independent positions across <?php echo e($executionTargets->count()); ?> saved execution target<?php echo e($executionTargets->count() === 1 ? '' : 's'); ?>. Uses the same read-only exchange snapshots as the Positions table.</p>
                                        </div>
                                        <div class="bot-live-monitor-controls">
                                            <label for="botLivePnlExchangeScope">Monitor</label>
                                            <select id="botLivePnlExchangeScope" class="form-select form-select-sm" data-bot-monitor-scope aria-label="Select exchange for live P&L monitor">
                                                <option value="overall">All exchanges</option>
                                                <?php $__currentLoopData = $executionTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $monitorScopeTarget): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <option value="<?php echo e($monitorScopeTarget->id); ?>"><?php echo e($monitorScopeTarget->exchangeApiKey?->exchange?->displayLabel() ?? 'Exchange'); ?> — <?php echo e($monitorScopeTarget->exchangeApiKey?->name ?? 'Account'); ?> (Target #<?php echo e($monitorScopeTarget->id); ?>)</option>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </select>
                                            <span class="bot-live-monitor-freshness" data-bot-monitor-status role="status"><?php echo e($botLivePnlMonitor['label']); ?></span>
                                        </div>
                                    </div>
                                    <div class="bot-panel-body">
                                        <?php
                                            $monitorCombined = $botLivePnlMonitor['combined_pnl'];
                                            $monitorRoi = $botLivePnlMonitor['combined_roi'];
                                            $monitorTone = is_null($monitorCombined) ? 'bot-muted' : ($monitorCombined > 0 ? 'text-success' : ($monitorCombined < 0 ? 'text-danger' : 'bot-muted'));
                                            $monitorDecimals = !is_null($monitorCombined) && $monitorCombined != 0 && abs($monitorCombined) < 1 ? 4 : 2;
                                        ?>
                                        <div class="bot-live-monitor-metrics">
                                            <div class="bot-live-monitor-metric">
                                                <span data-bot-monitor-total-label>Combined unrealized P&amp;L</span>
                                                <strong class="<?php echo e($monitorTone); ?>" data-bot-monitor-total><?php echo e(is_null($monitorCombined) ? '—' : (($monitorCombined > 0 ? '+' : '') . number_format($monitorCombined, $monitorDecimals) . ' USDT')); ?></strong>
                                                <small data-bot-monitor-completeness><?php echo e($botLivePnlMonitor['description']); ?></small>
                                            </div>
                                            <div class="bot-live-monitor-metric">
                                                <span data-bot-monitor-roi-label>Combined ROI</span>
                                                <strong data-bot-monitor-roi><?php echo e(is_null($monitorRoi) ? '—' : (($monitorRoi > 0 ? '+' : '') . number_format($monitorRoi, 2) . '%')); ?></strong>
                                                <small data-bot-monitor-roi-note><?php echo e($botLivePnlMonitor['roi_description']); ?></small>
                                            </div>
                                            <div class="bot-live-monitor-metric">
                                                <span>Open positions</span>
                                                <strong data-bot-monitor-open><?php echo e($botLivePnlMonitor['total_open']); ?></strong>
                                                <small>Across all exchange targets</small>
                                            </div>
                                            <div class="bot-live-monitor-metric">
                                                <span>Positions with P&amp;L data</span>
                                                <strong data-bot-monitor-coverage><?php echo e($botLivePnlMonitor['available_count']); ?> / <?php echo e($botLivePnlMonitor['total_open']); ?></strong>
                                                <small>Unavailable positions are never counted as zero</small>
                                            </div>
                                        </div>
                                        <div class="bot-live-monitor-breakdown-heading">
                                            <strong>Exchange breakdown</strong>
                                            <span data-bot-monitor-refreshed><?php echo e($botLivePnlMonitor['checked_at'] ? 'Last checked ' . $formatBotDate($botLivePnlMonitor['checked_at']) : 'Not checked'); ?></span>
                                        </div>
                                        <div class="bot-live-monitor-breakdown" role="list" aria-label="Exchange P&L breakdown">
                                            <?php $__currentLoopData = $botLivePnlMonitor['targets']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $monitorTarget): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <?php
                                                    $targetPnl = $monitorTarget['pnl'];
                                                    $targetTone = is_null($targetPnl) ? 'bot-muted' : ($targetPnl > 0 ? 'text-success' : ($targetPnl < 0 ? 'text-danger' : 'bot-muted'));
                                                    $targetDecimals = !is_null($targetPnl) && $targetPnl != 0 && abs($targetPnl) < 1 ? 4 : 2;
                                                ?>
                                                <div class="bot-live-monitor-target" role="listitem" data-bot-monitor-target="<?php echo e($monitorTarget['id']); ?>">
                                                    <div class="bot-live-monitor-target-name">
                                                        <strong><?php echo e($monitorTarget['name']); ?></strong>
                                                        <span><?php echo e($monitorTarget['account']); ?> · Target <?php echo e($monitorTarget['id']); ?> · <?php echo e($monitorTarget['position_count']); ?> <?php echo e($botLivePnlMonitor['limited'] ? 'checked (inventory incomplete)' : 'open'); ?></span>
                                                        <span class="bot-live-monitor-target-position" data-bot-monitor-target-position>
                                                            <?php if($monitorTarget['position_count'] === 1): ?>
                                                                <?php echo e(strtoupper($monitorTarget['side'] ?? '—')); ?> · <?php echo e(rtrim(rtrim(number_format($monitorTarget['quantity'] ?? 0, 8, '.', ''), '0'), '.')); ?> <?php echo e($isSpotBot ? 'units' : 'contracts'); ?> · Entry <?php echo e(rtrim(rtrim(number_format($monitorTarget['entry'] ?? 0, 6, '.', ''), '0'), '.')); ?>

                                                            <?php else: ?>
                                                                <?php echo e($monitorTarget['position_count'] > 1 ? 'Multiple open records · review reconciliation' : ($botLivePnlMonitor['limited'] ? 'Inventory incomplete' : 'No active position')); ?>

                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                    <div class="bot-live-monitor-target-pnl">
                                                        <strong class="<?php echo e($targetTone); ?>" data-bot-monitor-target-pnl><?php echo e(is_null($targetPnl) ? '—' : (($targetPnl > 0 ? '+' : '') . number_format($targetPnl, $targetDecimals) . ' USDT')); ?></strong>
                                                        <span data-bot-monitor-target-message><?php echo e($monitorTarget['message']); ?></span>
                                                    </div>
                                                    <div class="bot-live-monitor-target-roi">
                                                        <span data-bot-monitor-target-roi><?php echo e(is_null($monitorTarget['roi']) ? 'ROI —' : 'ROI ' . ($monitorTarget['roi'] > 0 ? '+' : '') . number_format($monitorTarget['roi'], 2) . '%'); ?></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </div>
                                        <p class="bot-live-monitor-footnote mb-0">Open-position totals are shown only when all positions are accounted for. Missing, stale, ambiguous or capped exchange data withholds the overall total; ROI also requires current verified margin. No legacy snapshots are attributed to an exchange.</p>
                                    </div>
                                </section>
                            <?php endif; ?>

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
                                    <?php if($isMultiTargetBot): ?>
                                        <?php echo $__env->make('user.bots.partials.exchange-scope-selector', [
                                            'selectId' => 'botBreakdownExchangeSelect',
                                            'analytics' => $botExchangeAnalytics,
                                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                        <?php $__currentLoopData = $botExchangeAnalytics['options']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <div class="bot-exchange-scope" data-bot-breakdown-scope="<?php echo e($option['key']); ?>" <?php echo e($option['key'] !== 'overall' ? 'hidden' : ''); ?>>
                                                <div class="bot-exchange-scope-heading mb-3">
                                                    <span class="bot-exchange-scope-name"><?php echo e($option['label']); ?></span>
                                                    <span class="bot-exchange-scope-description"><?php echo e($option['key'] === 'overall' ? 'All recorded closed trades · combined results' : 'Independent execution target history'); ?></span>
                                                </div>
                                                <?php echo $__env->make('user.bots.partials.performance-breakdown', [
                                                    'metrics' => $botExchangeAnalytics['metrics'][$option['key']],
                                                    'scopePrefix' => $option['key'],
                                                ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                            </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    <?php else: ?>
                                        <?php echo $__env->make('user.bots.partials.performance-breakdown', ['metrics' => $botPerformanceBreakdown], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                    <?php endif; ?>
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
                                    <a href="<?php echo e(route('user.bots.logs', $bot)); ?>" class="btn btn-light btn-sm">View All Logs</a>
                                </div>
                                <div class="table-responsive bot-detail-table-scroll bot-activity-history">
                                    <table class="table bot-table bot-activity-table align-middle mb-0">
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
                                                <?php $__empty_1 = true; $__currentLoopData = $recentActivityLogs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $activity): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                <?php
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
                                                 ?>
                                                <tr class="bot-activity-row">
                                                    <td data-bot-mobile-label="Time"><?php echo e($formatBotDate($activity->created_at)); ?></td>
                                                    <td data-bot-mobile-label="Category">
                                                        <span class="bot-badge <?php echo e($categoryBadgeClass); ?>">
                                                            <?php echo e($categoryLabel); ?>

                                                        </span>
                                                    </td>
                                                    <td data-bot-mobile-label="Event"><strong class="<?php echo e($eventTone); ?>"><?php echo e($isStatusActivity ? str_replace('_', ' ', ucwords($activity->name, '_')) : str_replace('_', ' ', ucfirst($activity->name))); ?></strong>
                                                        <?php if($activity->executionTarget?->exchangeApiKey): ?>
                                                            <div class="bot-row-meta"><?php echo e($activity->executionTarget->exchangeApiKey->exchange?->displayLabel() ?? 'Exchange'); ?> — <?php echo e($activity->executionTarget->exchangeApiKey->name); ?></div>
                                                        <?php endif; ?>
                                                        <?php if(($detailContext['close_reason'] ?? null) === 'take_profit'): ?>
                                                            <span class="bot-badge bot-badge-active ms-2" style="font-size: 10px;">TP</span>
                                                        <?php elseif(($detailContext['close_reason'] ?? null) === 'stop_loss'): ?>
                                                            <span class="bot-badge bot-badge-error ms-2" style="font-size: 10px;">SL</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td data-bot-mobile-label="Result">
                                                        <span class="<?php echo e($resultTone); ?>"><?php echo e($resultLabel); ?></span>
                                                        <?php $__currentLoopData = $resultContext['amounts'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $label => $amount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                            <small class="d-block bot-muted"><?php echo e($label); ?> · <?php echo e($amount); ?></small>
                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                    </td>
                                                    <td data-bot-mobile-label="Details">
                                                        <?php if($detailContext['has_details'] ?? false): ?>
                                                             <button class="btn btn-bot-details btn-xs btn-details"
                                                                     data-title="<?php echo e($detailContext['title'] ?? 'Details'); ?>"
                                                                     data-json="<?php echo e(!is_null($detailContext['technical_data'] ?? null) ? json_encode($detailContext['technical_data']) : ''); ?>"
                                                                     data-message="<?php echo e($detailContext['message'] ?? ''); ?>"
                                                                     <?php if(!empty($detailContext['resolved_data'])): ?> data-resolved="<?php echo e(json_encode($detailContext['resolved_data'])); ?>" <?php endif; ?>>
                                                                 Details
                                                             </button>
                                                        <?php else: ?>
                                                            <span class="bot-muted">--</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                <tr>
                                                    <td colspan="5">
                                                        <div class="bot-empty">
                                                            <span class="bot-empty-icon"><i class="fas fa-receipt"></i></span>
                                                            <h6 class="bot-card-title mb-2">No activity logs yet</h6>
                                                            <p class="bot-muted mb-0">Logs appear here after webhook attempts or trade execution.</p>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="p-3 border-top border-secondary d-flex justify-content-end">
                                    <a href="<?php echo e(route('user.bots.logs', $bot)); ?>" class="btn btn-light btn-sm">View All Logs</a>
                                </div>
                            </div>
                        </div>

                        <?php if(!$bot->is_child_bot): ?>
                            <div class="tab-pane fade" id="bot-schedule-history-pane" role="tabpanel" aria-labelledby="bot-schedule-history-tab" tabindex="0">
                                <div class="bot-panel">
                                    <div class="bot-panel-header">
                                        <div>
                                            <h6 class="bot-panel-title mb-1">Schedule History</h6>
                                            <p class="bot-panel-subtitle mb-0">Completed, cancelled, failed, and skipped scheduled actions.</p>
                                        </div>
                                    </div>
                                    <div class="bot-panel-body bot-schedule-history-scroll p-0" role="region" aria-label="Schedule history entries" tabindex="0">
                                        <?php echo $__env->make('user.bots.partials.scheduled-action-list', [
                                            'scheduleItems' => $scheduledActionHistory,
                                            'allowCancellation' => false,
                                            'showHistoryTime' => true,
                                            'emptyTitle' => 'No schedule history yet',
                                            'emptyMessage' => 'Past scheduled-action outcomes will appear here.',
                                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                    </div>
                                    <?php if($scheduledActionHistory->hasPages()): ?>
                                        <div class="p-3 border-top border-secondary">
                                            <?php echo e($scheduledActionHistory->links()); ?>

                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="tab-pane fade" id="bot-charts-pane" role="tabpanel" aria-labelledby="bot-charts-tab" tabindex="0">
                            <div class="bot-panel">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Charts</h6>
                                        <p class="bot-panel-subtitle mb-0">Track realized profit, cumulative profit movement, leverage updates, and allocated capital.</p>
                                    </div>
                                </div>
                                <div class="bot-panel-body">
                                    <?php if($isMultiTargetBot): ?>
                                        <?php echo $__env->make('user.bots.partials.exchange-scope-selector', [
                                            'selectId' => 'botChartsExchangeSelect',
                                            'analytics' => $botExchangeAnalytics,
                                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                                        <div id="botExchangeChartPayload" data-scopes="<?php echo e(json_encode($botExchangeAnalytics['charts'])); ?>" hidden></div>
                                        <p class="bot-muted small mb-2" aria-live="polite">Showing execution scope: <strong id="botChartExchangeContext">All recorded executions</strong></p>
                                        <p class="bot-muted bot-chart-scope-note mb-3">Closed P&amp;L and cumulative profit are calculated from closed positions for the selected execution target. Initial margin, compounding, and leverage history are bot-level legacy events without target identifiers; per-target views show current configuration instead.</p>
                                    <?php endif; ?>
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
                                                        <?php if($isMultiTargetBot || !empty($closedPnlChartValues)): ?>
                                                            <div class="bot-chart-shell mb-4">
                                                                <canvas
                                                                    id="botClosedPnlChart"
                                                                    <?php if($isMultiTargetBot): ?> data-bot-scoped-chart="closed" <?php endif; ?>
                                                                    data-chart-label="Closed P&amp;L"
                                                                    data-chart-labels="<?php echo e(json_encode($closedPnlChartLabels)); ?>"
                                                                    data-chart-values="<?php echo e(json_encode($closedPnlChartValues)); ?>"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-segment-by-zero="true"
                                                                    data-chart-zero-line-color="rgba(148, 163, 184, 0.65)"
                                                                    data-chart-border-color="rgba(34, 197, 94, 0.95)"
                                                                    data-chart-fill-color="rgba(34, 197, 94, 0.16)"
                                                                    data-chart-negative-border-color="rgba(239, 68, 68, 0.95)"
                                                                    data-chart-negative-fill-color="rgba(239, 68, 68, 0.16)"></canvas>
                                                            </div>

                                                            <?php if($isMultiTargetBot): ?>
                                                                <p class="bot-exchange-chart-empty bot-muted mb-3" data-bot-chart-empty="closed" hidden>No closed trades have been recorded for this exchange.</p>
                                                            <?php endif; ?>
                                                            <div class="table-responsive bot-detail-table-scroll">
                                                                <table class="table bot-table align-middle mb-0" <?php if($isMultiTargetBot): ?> data-bot-closed-pnl-entries <?php endif; ?>>
                                                                    <thead>
                                                                        <tr>
                                                                            <th>Time</th>
                                                                            <th>Event</th>
                                                                            <th class="text-end">Realized P&amp;L</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php $__currentLoopData = $isMultiTargetBot ? ($botExchangeAnalytics['charts']['overall']['entries'] ?? []) : $closedPnlEntries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                                            <?php
                                                                                $entryPnl = (float) ($entry['pnl'] ?? 0);
                                                                                $entryTone = $entryPnl > 0 ? 'text-success' : ($entryPnl < 0 ? 'text-danger' : 'bot-muted');
                                                                            ?>
                                                                            <tr>
                                                                                <td class="text-nowrap"><?php echo e($formatBotDate($entry['recorded_at'] ?? null)); ?></td>
                                                                                <td>
                                                                                    <?php echo e($entry['label'] ?? 'Close'); ?>

                                                                                    <?php if($isMultiTargetBot): ?>
                                                                                        <span class="d-block bot-muted small"><?php echo e($entry['exchange'] ?? 'Unattributed history'); ?></span>
                                                                                    <?php endif; ?>
                                                                                </td>
                                                                                <td class="text-end">
                                                                                    <strong class="<?php echo e($entryTone); ?>">
                                                                                        <?php echo e($entryPnl > 0 ? '+' : ''); ?><?php echo e(number_format($entryPnl, 2)); ?> USDT
                                                                                    </strong>
                                                                                </td>
                                                                            </tr>
                                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-sack-dollar"></i></span>
                                                                <h6 class="bot-card-title mb-2">No closed P&amp;L history yet</h6>
                                                                <p class="bot-muted mb-0">Finished-trade realized P&amp;L will appear here after the bot closes and syncs a trade successfully.</p>
                                                            </div>
                                                        <?php endif; ?>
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
                                                        <?php if($isMultiTargetBot || !empty($cumulativePnlChartValues)): ?>
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botCumulativePnlChart"
                                                                    <?php if($isMultiTargetBot): ?> data-bot-scoped-chart="cumulative" <?php endif; ?>
                                                                    data-chart-label="Cumulative Profit"
                                                                    data-chart-labels="<?php echo e(json_encode($closedPnlChartLabels)); ?>"
                                                                    data-chart-values="<?php echo e(json_encode($cumulativePnlChartValues)); ?>"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-segment-by-zero="true"
                                                                    data-chart-zero-line-color="rgba(148, 163, 184, 0.65)"
                                                                    data-chart-border-color="rgba(34, 197, 94, 0.95)"
                                                                    data-chart-fill-color="rgba(34, 197, 94, 0.16)"
                                                                    data-chart-negative-border-color="rgba(239, 68, 68, 0.95)"
                                                                    data-chart-negative-fill-color="rgba(239, 68, 68, 0.16)"></canvas>
                                                            </div>
                                                            <?php if($isMultiTargetBot): ?>
                                                                <p class="bot-exchange-chart-empty bot-muted mt-2" data-bot-chart-empty="cumulative" hidden>No cumulative profit history has been recorded for this exchange.</p>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-chart-line"></i></span>
                                                                <h6 class="bot-card-title mb-2">No cumulative profit history yet</h6>
                                                                <p class="bot-muted mb-0">The cumulative profit journey will appear here after the bot closes and syncs trades successfully.</p>
                                                            </div>
                                                        <?php endif; ?>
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
                                                        <?php if($isMultiTargetBot): ?>
                                                            <div class="bot-exchange-current-config" data-bot-target-config="margin" hidden>
                                                                <strong data-bot-current-amount></strong>
                                                                <p class="bot-muted mb-0">Current target allocation only. Historical margin/compounding records are bot-level and cannot be attributed to this exchange.</p>
                                                            </div>
                                                            <div data-bot-legacy-history="margin">
                                                                <p class="bot-muted small">Bot-level configuration history · not exchange-specific.</p>
                                                        <?php endif; ?>
                                                        <?php if(!empty($initialMarginValues)): ?>
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botInitialMarginChart"
                                                                    data-chart-label="Initial Margin"
                                                                    data-chart-labels="<?php echo e(json_encode($initialMarginLabels)); ?>"
                                                                    data-chart-values="<?php echo e(json_encode($initialMarginValues)); ?>"
                                                                    data-chart-suffix=" USDT"
                                                                    data-chart-precision="2"
                                                                    data-chart-border-color="rgba(88, 166, 255, 0.95)"
                                                                    data-chart-fill-color="rgba(88, 166, 255, 0.16)"></canvas>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-chart-area"></i></span>
                                                                <h6 class="bot-card-title mb-2">No initial margin history yet</h6>
                                                                <p class="bot-muted mb-0">Initial margin changes will be charted here after the bot is created or updated.</p>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if($isCompounding): ?>
                                                            <div class="bot-chart-pane-header mt-4">
                                                                <div>
                                                                    <h6 class="bot-panel-title mb-1">Compounding Margin Journey</h6>
                                                                    <p class="bot-panel-subtitle mb-0">Track how realized P&amp;L adjusts the effective next margin size.</p>
                                                                </div>
                                                            </div>
                                                            <?php if(!empty($compoundingMarginValues)): ?>
                                                                <div class="bot-chart-shell">
                                                                    <canvas
                                                                        id="botCompoundingMarginChart"
                                                                        data-chart-label="Compounding Margin"
                                                                        data-chart-labels="<?php echo e(json_encode($compoundingMarginLabels)); ?>"
                                                                        data-chart-values="<?php echo e(json_encode($compoundingMarginValues)); ?>"
                                                                        data-chart-suffix=" USDT"
                                                                        data-chart-precision="2"
                                                                        data-chart-border-color="rgba(45, 212, 191, 0.95)"
                                                                        data-chart-fill-color="rgba(45, 212, 191, 0.16)"></canvas>
                                                                </div>
                                                            <?php else: ?>
                                                                <div class="bot-empty py-3">
                                                                    <span class="bot-empty-icon"><i class="fas fa-chart-line"></i></span>
                                                                    <h6 class="bot-card-title mb-2">No compounding margin movement yet</h6>
                                                                    <p class="bot-muted mb-0">Compounding movement will appear here after realized P&amp;L changes the next margin size.</p>
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                        <?php if($isMultiTargetBot): ?>
                                                            </div>
                                                        <?php endif; ?>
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
                                                        <?php if($isMultiTargetBot): ?>
                                                            <div class="bot-exchange-current-config" data-bot-target-config="leverage" hidden>
                                                                <strong data-bot-current-amount></strong>
                                                                <p class="bot-muted mb-0">Current target leverage only. Historical leverage events are bot-level and cannot be attributed to this exchange.</p>
                                                            </div>
                                                            <div data-bot-legacy-history="leverage">
                                                                <p class="bot-muted small">Bot-level configuration history · not exchange-specific.</p>
                                                        <?php endif; ?>
                                                        <?php if(!empty($leverageChartValues)): ?>
                                                            <div class="bot-chart-shell">
                                                                <canvas
                                                                    id="botLeverageChart"
                                                                    data-chart-label="Leverage"
                                                                    data-chart-labels="<?php echo e(json_encode($leverageChartLabels)); ?>"
                                                                    data-chart-values="<?php echo e(json_encode($leverageChartValues)); ?>"
                                                                    data-chart-suffix="x"
                                                                    data-chart-precision="0"
                                                                    data-chart-border-color="rgba(245, 158, 11, 0.95)"
                                                                    data-chart-fill-color="rgba(245, 158, 11, 0.16)"></canvas>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="bot-empty py-3">
                                                                <span class="bot-empty-icon"><i class="fas fa-sliders-h"></i></span>
                                                                <h6 class="bot-card-title mb-2">No leverage history yet</h6>
                                                                <p class="bot-muted mb-0">Leverage changes will be charted here after the bot is created or updated.</p>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if($isMultiTargetBot): ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php if(!$bot->is_child_bot): ?>
                        <div class="tab-pane fade" id="bot-shares-pane" role="tabpanel" aria-labelledby="bot-shares-tab" tabindex="0">
                            <div class="bot-panel bot-panel-with-actions">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Copy Trading</h6>
                                        <p class="bot-panel-subtitle mb-0">Share this bot so others can copy its trades.</p>
                                     </div>
                                     <div class="bot-card-actions">
                                         <?php if($canShareBots ?? false): ?>
                                             <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createShareModal">
                                                 <i class="fas fa-plus me-1"></i>Create Share Link
                                             </button>
                                         <?php else: ?>
                                             <button class="btn btn-secondary btn-sm" disabled>
                                                 <i class="fas fa-lock me-1"></i>Upgrade to Share
                                             </button>
                                         <?php endif; ?>
                                     </div>
                                 </div>
                                 <div class="p-3 border-bottom">
                                     <form action="<?php echo e(route('user.bots.shares.settings.update', $bot)); ?>" method="POST" class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3" data-ajax-submit>
                                         <?php echo csrf_field(); ?>
                                         <?php echo method_field('PATCH'); ?>
                                         <div class="form-check mb-0">
                                             <input type="hidden" name="allow_copier_multi_exchange" value="0">
                                             <input class="form-check-input" type="checkbox" name="allow_copier_multi_exchange" value="1" id="allowCopierMultiExchangeSetting"
                                                 <?php if($bot->allow_copier_multi_exchange): echo 'checked'; endif; ?>>
                                             <label class="form-check-label" for="allowCopierMultiExchangeSetting">Allow copiers to use multiple exchanges</label>
                                             <small class="text-muted d-block">Applies to new copier configurations. Existing child bots and execution targets remain unchanged.</small>
                                         </div>
                                         <button type="submit" class="btn btn-primary btn-sm flex-shrink-0" data-processing-submit data-processing-text="Saving...">Save Permission</button>
                                     </form>
                                 </div>
                                 <?php if(!($canShareBots ?? false)): ?>
                                     <div class="alert alert-warning m-3">Your current plan does not include bot sharing. Upgrade your plan to invite copiers.</div>
                                 <?php endif; ?>
                                 <div class="table-responsive bot-list-table-wrapper bot-detail-table-scroll">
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
                                            <?php $__empty_1 = true; $__currentLoopData = $bot->shares; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $share): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                <tr>
                                                <td>
                                                    <code><?php echo e($share->share_code); ?></code>
                                                </td>
                                                 <td><?php echo e($share->email ? \App\Models\User::maskEmail($share->email) : 'Anyone with link'); ?></td>
                                                <td><?php echo e($share->active_copiers_count ?? $share->activeCopiers()->count()); ?></td>
                                                <td><?php echo e($share->max_copiers ?? 'Unlimited'); ?></td>
                                                <td><?php echo e($share->expires_at ? $formatBotDate($share->expires_at) : 'Never'); ?></td>
                                                <td>
                                                    <?php if($share->isExpired()): ?>
                                                        <span class="bot-badge bot-badge-draft">Expired</span>
                                                    <?php else: ?>
                                                        <span class="bot-badge bot-badge-active">Active</span>
                                                    <?php endif; ?>
                                                 </td>
                                                 <td class="text-end">
                                                     <div class="dropdown d-inline-block">
                                                         <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                                             Actions
                                                         </button>
                                                         <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                                             <?php if($canShareBots ?? false): ?>
                                                                 <li>
                                                                     <button type="button" class="dropdown-item py-2" onclick="copyShareLink('<?php echo e(route('copy-trade.show', $share->share_code)); ?>', this)">
                                                                         <i class="fas fa-copy me-2 text-info"></i>Copy Link
                                                                     </button>
                                                                 </li>
                                                             <?php endif; ?>
                                                              <li>
                                                                  <button type="button" class="dropdown-item py-2"
                                                                      data-share-delete="<?php echo e($share->id); ?>" data-share-delete-url="<?php echo e(route('user.bots.shares.destroy', [$bot, $share])); ?>"
                                                                      data-share-email="<?php echo e($share->email ? \App\Models\User::maskEmail($share->email) : 'this link'); ?>"
                                                                      data-bs-toggle="modal"
                                                                      data-bs-target="#shareDeleteModal">
                                                                      <i class="fas fa-trash-alt me-2 text-danger"></i>Delete
                                                                  </button>
                                                              </li>
                                                         </ul>
                                                     </div>
                                                </td>
                                                </tr>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center bot-muted py-4">No share links created yet. Click "Create Share Link" to invite copiers.</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <?php
                                $copierData = app(\App\Services\TradingBots\BotCopierDisplayService::class)->copiersForParent($bot);
                            ?>
                            <div class="bot-panel bot-panel-with-actions mt-3">
                                <div class="bot-panel-header">
                                    <div>
                                        <h6 class="bot-panel-title mb-1">Active Copiers (<?php echo e($bot->active_copiers_count ?? $copierData->total()); ?>)</h6>
                                        <p class="bot-panel-subtitle mb-0">Users currently copying this bot's trades.</p>
                                    </div>
                                </div>
                                <div class="table-responsive bot-detail-table-scroll">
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
                                            <?php $__empty_1 = true; $__currentLoopData = $copierData; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                                <tr>
                                                     <td class="text-break">
                                                         <?php if(!empty($entry['copier_name'])): ?>
                                                             <div class="fw-semibold"><?php echo e($entry['copier_name']); ?></div>
                                                         <?php endif; ?>
                                                         <small class="text-muted"><?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?></small>
                                                     </td>
                                                    <td class="text-break">
                                                        <?php if($entry['child_bot_hash']): ?>
                                                            <span><?php echo e($entry['child_bot_name'] ?? 'Bot #' . $entry['child_bot_id']); ?></span>
                                                        <?php else: ?>
                                                            <span class="bot-muted">N/A</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div><?php echo e(number_format($entry['investment_value'] ?? 0, 2)); ?> USDT</div>
                                                        <small class="text-muted"><?php echo e(number_format($entry['total_copied_pnl'] ?? 0, 2)); ?> USDT</small>
                                                    </td>
                                                    <td>
                                                        <div><?php echo e(!empty($entry['is_spot']) ? 'Spot' : 'Futures'); ?></div>
                                                        <small class="text-muted"><?php echo e($entry['leverage'] ?? 1); ?>x</small>
                                                    </td>
                                                    <td>
                                                        <div><?php echo e(isset($entry['started_at']) ? $formatBotDate($entry['started_at']) : 'N/A'); ?></div>
                                                        <small class="text-muted"><?php echo e($entry['days_copied'] ?? 0); ?> days</small>
                                                    </td>
                                                     <td>
                                                         <?php if(($entry['status'] ?? '') === 'active'): ?>
                                                             <span class="bot-badge bot-badge-active">Active</span>
                                                         <?php elseif(($entry['status'] ?? '') === 'paused'): ?>
                                                             <span class="bot-badge bot-badge-paused">Disabled</span>
                                                         <?php else: ?>
                                                             <span class="bot-badge bot-badge-draft"><?php echo e(ucfirst($entry['status'] ?? 'inactive')); ?></span>
                                                         <?php endif; ?>
                                                         <?php if(!empty($entry['copy_execution_summary'])): ?>
                                                             <div class="bot-row-meta mt-1">Last copy: <?php echo e(ucfirst($entry['copy_execution_summary']['completion_status'])); ?> (<?php echo e($entry['copy_execution_summary']['successful_target_count']); ?>/<?php echo e($entry['copy_execution_summary']['target_count']); ?>)</div>
                                                         <?php endif; ?>
                                                     </td>
                                                     <td class="text-end">
                                                         <div class="dropdown d-inline-block">
                                                             <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                                                 Actions
                                                             </button>
                                                             <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                                                 <?php if(($entry['status'] ?? '') !== 'stopped'): ?>
                                                                     <li>
                                                                         <button type="button" class="dropdown-item py-2"
                                                                             data-copier-toggle="<?php echo e($entry['id']); ?>" data-copier-toggle-url="<?php echo e(route('user.bots.shares.copier.toggle', [$bot, $entry['id']])); ?>"
                                                                             data-copier-email="<?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?>"
                                                                             data-copier-status="<?php echo e($entry['status'] ?? 'active'); ?>"
                                                                             data-bs-toggle="modal"
                                                                             data-bs-target="#copierToggleModal">
                                                                             <i class="fas <?php echo e(($entry['status'] ?? '') === 'active' ? 'fa-ban me-2 text-danger' : 'fa-check-circle me-2 text-success'); ?>"></i><?php echo e(($entry['status'] ?? '') === 'active' ? 'Disable' : 'Enable'); ?>

                                                                         </button>
                                                                     </li>
                                                                 <?php endif; ?>
                                                                 <li>
                                                                     <button type="button" class="dropdown-item py-2" data-bs-toggle="modal" data-bs-target="#copierDetailModal<?php echo e($entry['id']); ?>">
                                                                         <i class="fas fa-info-circle me-2 text-info"></i>Details
                                                                     </button>
                                                                 </li>
                                                             </ul>
                                                          </div>
                                                      </td>
                                                 </tr>
                                             <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                                 <tr>
                                                    <td colspan="7" class="text-center bot-muted py-4">No one is copying this bot yet. Create a share link above to invite copiers.</td>
                                                 </tr>
                                             <?php endif; ?>
                                         </tbody>
                                     </table>
                                 </div>
                                 <?php $__currentLoopData = $copierData; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                     <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'copierDetailModal'.e($entry['id']).'','theme' => 'dark']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'copierDetailModal'.e($entry['id']).'','theme' => 'dark']); ?>
                                         <div class="row g-3">
                                             <div class="col-sm-6"><small class="text-muted d-block">Copier</small><span class="bot-row-value"><?php echo e(!empty($entry['copier_name']) ? $entry['copier_name'] : \App\Models\User::maskEmail($entry['copier_email'])); ?></span><br><small class="text-muted"><?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?></small></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Child Bot</small><span class="bot-row-value"><?php echo e($entry['child_bot_name'] ?? 'N/A'); ?></span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Margin</small><span class="bot-row-value"><?php echo e(number_format($entry['investment_value'] ?? 0, 2)); ?> USDT</span></div>
                                              <div class="col-sm-6"><small class="text-muted d-block">Cumulative PNL</small><span class="<?php echo e(($entry['total_copied_pnl'] ?? 0) >= 0 ? 'text-success' : 'text-danger'); ?>"><?php echo e(number_format($entry['total_copied_pnl'] ?? 0, 2)); ?> USDT</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Market</small><span class="bot-row-value"><?php echo e(!empty($entry['is_spot']) ? 'Spot' : 'Futures'); ?></span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Leverage</small><span class="bot-row-value"><?php echo e($entry['leverage'] ?? 1); ?>x</span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Status</small><span class="bot-row-value"><?php echo e(ucfirst($entry['status'] ?? 'inactive')); ?></span></div>
                                             <div class="col-sm-6"><small class="text-muted d-block">Days Copied</small><span class="bot-row-value"><?php echo e($entry['days_copied'] ?? 0); ?></span></div>
                                             <div class="col-12"><small class="text-muted d-block">Started</small><span class="bot-row-value"><?php echo e(isset($entry['started_at']) ? $formatBotDate($entry['started_at']) : 'N/A'); ?></span></div>
                                             <div class="col-12"><?php echo $__env->make('user.bots.partials.copy-execution-coverage', ['coverage' => $entry['copy_execution_summary'] ?? null], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
                                         </div>

                                          <?php $__env->slot('footer', null, []); ?> 
                                             <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
                                          <?php $__env->endSlot(); ?>
                                      <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
                                 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                                 <form id="copierToggleForm" action="" method="POST" class="d-none" data-ajax-submit>
                                     <?php echo csrf_field(); ?>
                                 </form>

                                 <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'copierToggleModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'copierToggleModal','theme' => 'dark','footerAlign' => 'end']); ?>
                                     <h5 class="text-white mb-0" id="copierToggleTitle">Disable Copier?</h5>
                                     <p class="bot-muted mb-0 mt-2" id="copierToggleBody">Are you sure you want to disable copying for this copier?</p>

                                      <?php $__env->slot('footer', null, []); ?> 
                                         <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                         <button type="submit" form="copierToggleForm"
                                                 class="btn btn-primary btn-sm px-4"
                                                 id="copierToggleSubmit"
                                                 data-processing-submit
                                                 data-processing-text="Processing...">
                                             Disable Copier
                                         </button>
                                      <?php $__env->endSlot(); ?>
                                  <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

                                   <form id="shareDeleteForm" action="" method="POST" class="d-none" data-ajax-submit>
                                      <?php echo csrf_field(); ?>
                                      <?php echo method_field('DELETE'); ?>
                                  </form>

                                   <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'shareDeleteModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'shareDeleteModal','theme' => 'dark','footerAlign' => 'end']); ?>
                                       <h5 class="text-white mb-0" id="shareDeleteTitle">Delete Share Link?</h5>
                                       <p class="bot-muted mb-0 mt-2" id="shareDeleteBody">Delete this share link? Future copied trades will stop for copiers linked to it. This does not close positions already open on copier accounts.</p>

                                        <?php $__env->slot('footer', null, []); ?> 
                                           <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" form="shareDeleteForm"
                                                    class="btn btn-primary btn-sm px-4"
                                                    id="shareDeleteSubmit"
                                                   data-processing-submit
                                                   data-processing-text="Deleting...">
                                               Delete Link
                                           </button>
                                        <?php $__env->endSlot(); ?>
                                    <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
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
                                        action="<?php echo e(route('user.bots.sl-tp', $bot)); ?>"
                                        method="POST"
                                        id="botSlTpForm"
                                        data-ajax-submit
                                    >
                                        <?php echo csrf_field(); ?>
                                        <?php echo method_field('PUT'); ?>

                                        <div class="alert alert-info small mb-3" role="note" data-sltp-percentage-explanation>
                                            <strong>How Percentage (%) works:</strong>
                                            The percentage measures <strong>market-price movement from the position's entry price</strong>,
                                            not leveraged return. For example, <strong>10% Percentage (%) means a 10% price move</strong>
                                            at both 2x and 10x leverage. At 10x, a 10% favorable price move is roughly
                                            <strong>100% ROI</strong> before trading costs. To target a 5% market move,
                                            enter <strong>5%</strong> (not 50%), regardless of leverage.
                                        </div>
                                        <div class="small text-muted mb-3">
                                            <div><strong>Direction:</strong> Long — price rises for Take-Profit and falls for Stop-Loss; Short — the reverse.</div>
                                            <div><strong>Leverage:</strong> Affects estimated ROI, not the percentage price trigger. Each exchange uses its own entry leverage (Spot is 1x).</div>
                                            <div><strong>Target Price:</strong> An absolute exit price, not a percentage.</div>
                                            <div><strong>Estimates:</strong> Exclude fees, funding and slippage. Liquidation may occur before Stop-Loss triggers.</div>
                                        </div>
                                        <?php if($bot->stop_loss_type === 'roi_percentage' || $bot->take_profit_type === 'roi_percentage'): ?>
                                            <div class="alert alert-warning small mb-3" role="note" data-sltp-existing-roi-warning>
                                                <strong>Existing leveraged ROI setting detected.</strong>
                                                Its current trigger is preserved until you explicitly select <strong>Percentage (%)</strong>
                                                and save. Switching an existing ROI target to Percentage (%) changes its meaning;
                                                review the position previews before saving.
                                            </div>
                                        <?php endif; ?>
                                        <div class="d-none" aria-hidden="true" data-sltp-configured-targets>
                                            <?php $__currentLoopData = $executionTargets->filter(fn ($target) => (bool) $target->enabled); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slTpConfiguredTarget): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <span
                                                    data-sltp-target-leverage="<?php echo e($isSpotBot ? 1 : max(1, (int) $slTpConfiguredTarget->leverage)); ?>"
                                                    data-sltp-target-name="<?php echo e($slTpConfiguredTarget->exchangeApiKey?->exchange?->displayLabel() ?? 'Exchange'); ?>"
                                                ></span>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </div>

                                        <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom border-secondary">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" name="sl_tp_active" id="slTpActive" value="1" <?php echo e($bot->sl_tp_active ? 'checked' : ''); ?>>
                                                <label class="form-check-label bot-label fw-semibold mb-0" for="slTpActive">Enable Stop-Loss &amp; Take-Profit</label>
                                            </div>
                                        </div>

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
                                                            <option value="percentage" <?php echo e($bot->stop_loss_type === 'percentage' ? 'selected' : ''); ?>>Percentage (%)</option>
                                                            <?php if($bot->stop_loss_type === 'roi_percentage'): ?>
                                                                <option value="roi_percentage" selected>Existing leveraged ROI (%) — preserved</option>
                                                            <?php endif; ?>
                                                            <option value="fixed_usdt" <?php echo e($bot->stop_loss_type === 'fixed_usdt' ? 'selected' : ''); ?>>Fixed USDT</option>
                                                            <option value="target_price" <?php echo e($bot->stop_loss_type === 'target_price' ? 'selected' : ''); ?>>Target Price</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-0">
                                                        <label class="form-label bot-label small" data-sltp-value-label="stop_loss">Value</label>
                                                        <input type="number" name="stop_loss_value" class="form-control" placeholder="e.g. 5" value="<?php echo e($bot->stop_loss_value); ?>" min="0" step="any">
                                                        <div class="small text-info mt-2" role="status" aria-live="polite" data-sltp-percentage-hint="stop_loss" hidden></div>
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
                                                            <option value="percentage" <?php echo e($bot->take_profit_type === 'percentage' ? 'selected' : ''); ?>>Percentage (%)</option>
                                                            <?php if($bot->take_profit_type === 'roi_percentage'): ?>
                                                                <option value="roi_percentage" selected>Existing leveraged ROI (%) — preserved</option>
                                                            <?php endif; ?>
                                                            <option value="fixed_usdt" <?php echo e($bot->take_profit_type === 'fixed_usdt' ? 'selected' : ''); ?>>Fixed USDT</option>
                                                            <option value="target_price" <?php echo e($bot->take_profit_type === 'target_price' ? 'selected' : ''); ?>>Target Price</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-0">
                                                        <label class="form-label bot-label small" data-sltp-value-label="take_profit">Value</label>
                                                        <input type="number" name="take_profit_value" class="form-control" placeholder="e.g. 10" value="<?php echo e($bot->take_profit_value); ?>" min="0" step="any">
                                                        <div class="small text-info mt-2" role="status" aria-live="polite" data-sltp-percentage-hint="take_profit" hidden></div>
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

                                        <div class="border border-secondary rounded-3 mt-4 p-3" data-sltp-positions-preview>
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                <h6 class="bot-panel-title mb-0">Per-exchange position preview</h6>
                                                <small class="text-muted"><?php echo e($slTpPreviewPositions->count()); ?> tracked open positions</small>
                                            </div>
                                            <?php if($slTpPreviewPositions->isEmpty()): ?>
                                                <p class="text-muted small mb-0" data-sltp-no-position>
                                                    No tracked open positions. Target Price is saved as entered; position-dependent estimates
                                                    will become available after a position opens. The system validates its direction
                                                    against the actual entry price when applying protection.
                                                </p>
                                            <?php else: ?>
                                                <div class="table-responsive">
                                                    <table class="table table-sm align-middle mb-0 bot-sltp-preview-table">
                                                        <thead>
                                                            <tr>
                                                                <th scope="col">Exchange / Position</th>
                                                                <th scope="col">Entry / Side</th>
                                                                <th scope="col">Quantity</th>
                                                                <th scope="col">Stop-Loss preview</th>
                                                                <th scope="col">Take-Profit preview</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php $__currentLoopData = $slTpPreviewPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slTpPosition): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                                <?php
                                                                    $slTpExchangeLabel = $slTpPosition->executionTarget?->exchangeApiKey?->exchange?->displayLabel()
                                                                        ?? $slTpPosition->executionTarget?->exchangeApiKey?->exchange?->name
                                                                        ?? ($isMultiTargetBot ? 'Unattributed position' : (
                                                                            $bot->exchangeApiKey?->exchange?->displayLabel()
                                                                            ?? $bot->exchangeApiKey?->exchange?->name
                                                                            ?? 'Unknown exchange'
                                                                        ));
                                                                    $slTpSide = in_array(strtolower((string) $slTpPosition->side), ['sell', 'short'], true)
                                                                        ? 'short' : 'long';
                                                                    $slTpPositionLeverage = app(\App\Services\TradingBots\BotSlTpService::class)->effectiveLeverage($bot, $slTpPosition);
                                                                ?>
                                                                <tr data-sltp-position
                                                                    data-position-id="<?php echo e($slTpPosition->id); ?>"
                                                                    data-entry="<?php echo e((float) $slTpPosition->price_entry); ?>"
                                                                    data-contracts="<?php echo e((float) $slTpPosition->contracts); ?>"
                                                                    data-leverage="<?php echo e($slTpPositionLeverage); ?>"
                                                                    data-side="<?php echo e($slTpSide); ?>"
                                                                    data-inherits-sltp="<?php echo e($slTpPosition->sl_tp_config === null ? '1' : '0'); ?>"
                                                                    data-attributed="<?php echo e(!$isMultiTargetBot || $slTpPosition->executionTarget ? '1' : '0'); ?>">
                                                                    <td>
                                                                        <span class="fw-semibold"><?php echo e($slTpExchangeLabel); ?></span>
                                                                        <small class="text-muted d-block">#<?php echo e($slTpPosition->id); ?> · <?php echo e($slTpPosition->execution_symbol ?: $bot->symbol); ?> · <?php echo e($slTpPosition->executionTarget?->exchangeApiKey?->name ?? ($isMultiTargetBot ? 'Needs exchange reconciliation' : 'Primary account')); ?></small>
                                                                        <?php if($slTpPosition->sl_tp_config !== null): ?>
                                                                            <small class="text-warning d-block">Position-specific SL/TP (bot settings do not override)</small>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td>
                                                                        <?php echo e((float) $slTpPosition->price_entry > 0 ? rtrim(rtrim(number_format((float) $slTpPosition->price_entry, 8, '.', ','), '0'), '.') : '--'); ?> USDT
                                                                        <small class="text-muted d-block"><?php echo e(ucfirst($slTpSide)); ?> · <?php echo e($slTpPositionLeverage); ?>x leverage</small>
                                                                    </td>
                                                                    <td><?php echo e((float) $slTpPosition->contracts > 0 ? rtrim(rtrim(number_format((float) $slTpPosition->contracts, 8, '.', ''), '0'), '.') : '--'); ?></td>
                                                                    <td>
                                                                        <span class="d-block fw-semibold" data-sltp-cell="stop-price">--</span>
                                                                        <small class="d-block" data-sltp-cell="stop-pnl">--</small>
                                                                        <small class="d-block mt-1" data-sltp-cell="stop-movement">--</small>
                                                                        <small class="text-warning d-block mt-1" data-sltp-cell="stop-risk" role="note" hidden></small>
                                                                    </td>
                                                                    <td>
                                                                        <span class="d-block fw-semibold" data-sltp-cell="take-profit-price">--</span>
                                                                        <small class="d-block" data-sltp-cell="take-profit-pnl">--</small>
                                                                        <small class="d-block mt-1" data-sltp-cell="take-profit-movement">--</small>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <?php if($totalMonitorOpenPositions > $slTpPreviewPositions->count()): ?>
                                                    <p class="small text-warning mb-0 mt-2">
                                                        Preview is limited to the newest <?php echo e($slTpPreviewPositions->count()); ?> of <?php echo e($totalMonitorOpenPositions); ?> tracked open positions;
                                                        not all positions are shown. Server-side validation still applies to SL/TP changes.
                                                    </p>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <p class="small text-muted mt-2 mb-0">
                                                Entries and quantities are from PScriptLab's recorded positions, not live exchange quotes.
                                                Each exchange (including KuCoin Futures when configured) has its own entry and estimate.
                                                Position-specific scheduled protections may override bot-level settings.
                                            </p>
                                        </div>

                                        <p class="text-muted small mt-3 mb-1">
                                            Previews are illustrative and exclude fees, funding, slippage, exchange contract multipliers, and quantity rounding.
                                        </p>
                                        <p class="text-muted small mb-0">
                                            Target Price direction is checked independently for each inherited open position:
                                            Long Stop Loss below entry / Take Profit above entry; Short Stop Loss above entry / Take Profit below entry.
                                            Future positions are checked against their actual entry when opened.
                                        </p>

                                        <div class="alert alert-warning small mt-3 mb-0" role="alert">
                                            <strong>Target Price is one-time.</strong>
                                            When a Target Price Stop Loss or Take Profit closes a position, bot-level SL/TP turns off automatically.
                                            On multi-exchange bots, other open positions may therefore remain unprotected by these bot-level settings.
                                            Review independent position-specific/native protection before using one-time Target Price across exchanges.
                                        </div>

                                        <div class="mt-4 text-end">
                                            <button type="submit" class="btn btn-primary px-4" data-processing-submit>Save SL/TP Settings</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('modals'); ?>
    
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'detailsModal','theme' => 'dark','size' => 'lg','bodyClass' => 'p-0','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'detailsModal','theme' => 'dark','size' => 'lg','bodyClass' => 'p-0','footerAlign' => 'end']); ?>
         <?php $__env->slot('header', null, []); ?> 
            <h5 id="detailsModalTitle" class="modal-title text-white">Details</h5>
         <?php $__env->endSlot(); ?>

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

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

    <?php if($executionSettingsEditable): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botExecutionRuleConfirmModal','title' => 'Save execution setting?','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botExecutionRuleConfirmModal','title' => 'Save execution setting?','theme' => 'dark','footerAlign' => 'end']); ?>
            <p class="mb-2"><strong data-rule-confirm-label></strong>: <span data-rule-confirm-value></span></p>
            <p class="bot-muted mb-0" data-rule-confirm-help></p>
             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-rule-confirm-submit data-processing-submit data-processing-text="Saving...">Confirm Save</button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botStatusConfirmModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botStatusConfirmModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <h5 class="text-white mb-0"><?php echo e($statusActionConfirmTitle); ?></h5>
        <p class="bot-muted mb-0 mt-2"><?php echo e($statusActionConfirmBody); ?></p>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button
                type="submit"
                form="<?php echo e($statusActionFormId); ?>"
                class="<?php echo e($statusActionConfirmButtonClass); ?> btn-sm px-4"
                data-processing-submit
                data-processing-text="<?php echo e($bot->status ? 'Processing pause...' : 'Processing resume...'); ?>">
                <?php echo e($statusActionConfirmButtonText); ?>

            </button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

    
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'rotateWebhookTokenConfirmModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'rotateWebhookTokenConfirmModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <h5 class="text-white mb-0">Rotate Webhook Token</h5>
        <p class="bot-muted mb-0 mt-2">The previous webhook URL will stop working immediately. Update your TradingView alerts with the new URL before sending more trading alerts.</p>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button
                type="submit"
                form="rotateWebhookTokenForm"
                class="btn btn-primary btn-sm px-4"
                data-processing-submit
                data-processing-text="Processing...">
                Rotate
            </button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

    <?php if(!$bot->is_child_bot): ?>
        
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botTargetPriceNoticeModal','title' => 'Target Price is one-time','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => false,'showCloseButton' => false]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botTargetPriceNoticeModal','title' => 'Target Price is one-time','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false),'showCloseButton' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false)]); ?>
            <p class="mb-2">
                You selected <strong data-sltp-target-price-context>Target Price</strong>.
            </p>
            <p class="bot-muted mb-2">
                If this Target Price closes the current position, SL/TP turns off automatically so the same absolute price cannot affect the next position.
            </p>
            <p class="bot-muted small mb-0">
                Before the next position, set a new target and re-enable SL/TP. This selection is not saved until you click <strong>Save SL/TP Settings</strong>.
            </p>

             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-primary btn-sm px-4" data-bs-dismiss="modal">
                    I understand
                </button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if($canShareBots ?? false): ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'createShareModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'createShareModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <form action="<?php echo e(route('user.bots.shares.store', $bot)); ?>" method="POST" data-ajax-submit>
            <?php echo csrf_field(); ?>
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
            <div class="form-check mb-3">
                <input type="hidden" name="allow_copier_multi_exchange" value="0">
                <input class="form-check-input" type="checkbox" name="allow_copier_multi_exchange" value="1" id="allowCopierMultiExchangeShow"
                    <?php if($bot->allow_copier_multi_exchange): echo 'checked'; endif; ?>>
                <label class="form-check-label" for="allowCopierMultiExchangeShow">Allow copiers to use multiple exchanges</label>
                <small class="text-muted d-block">The copier's own plan still controls its maximum. Existing copier targets are not removed when disabled.</small>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit>Create Link</button>
            </div>
        </form>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if($canClosePosition): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botClosePositionConfirmModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botClosePositionConfirmModal','theme' => 'dark','footerAlign' => 'end']); ?>
            <h5 class="text-white mb-0"><?php echo e($closeConfirmTitle); ?></h5>
            <p class="bot-muted mb-0 mt-2"><?php echo e($closeConfirmText); ?></p>

             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button
                    type="submit"
                    form="botClosePositionForm"
                    class="btn btn-primary btn-sm px-4"
                    data-processing-submit
                    data-processing-text="Processing...">
                    <?php echo e($closeConfirmButtonText); ?>

                </button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if($canOpenPosition): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botOpenPositionModal','title' => 'Open Position','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botOpenPositionModal','title' => 'Open Position','theme' => 'dark','footerAlign' => 'end']); ?>
            <?php if($isSpotBot): ?>
                <p class="bot-muted mb-0">Open a long position for <?php echo e($bot->symbol); ?> using this bot's saved order size. Active copiers will mirror the successful parent action through queued jobs.</p>
            <?php else: ?>
                <label class="form-label text-white" for="botOpenPositionType">Direction</label>
                <select id="botOpenPositionType" class="form-select">
                    <?php if (! ($bot->entryDirectionRestriction('long'))): ?>
                        <option value="long">Long</option>
                    <?php endif; ?>
                    <?php if (! ($bot->entryDirectionRestriction('short'))): ?>
                        <option value="short">Short</option>
                    <?php endif; ?>
                </select>
                <p class="bot-muted small mt-3 mb-0">The parent order runs first. Active copiers will mirror a successful open through queued jobs.</p>
            <?php endif; ?>

             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button id="botOpenPositionReview" type="button" class="btn btn-primary btn-sm px-4" disabled>Review Order</button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botOpenPositionConfirmModal','title' => 'Confirm Open Position','theme' => 'dark','footerAlign' => 'end','keyboard' => true]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botOpenPositionConfirmModal','title' => 'Confirm Open Position','theme' => 'dark','footerAlign' => 'end','keyboard' => true]); ?>
            <form id="botOpenPositionForm" action="<?php echo e(route('user.bots.open-position', $bot)); ?>" method="POST" <?php if (! ($isMultiTargetBot)): ?> data-ajax-submit <?php endif; ?>>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="open_request_id" value="<?php echo e(old('open_request_id', $openRequestId)); ?>">
                <input type="hidden" name="position_type" value="<?php echo e($isSpotBot ? 'long' : ''); ?>">
                <p class="mb-2">Open a <strong id="botOpenPositionDirection"><?php echo e($isSpotBot ? 'Long' : ''); ?></strong> position for <strong><?php echo e($bot->symbol); ?></strong>?</p>
                <p class="bot-muted mb-0">The order uses this bot's saved settings.</p>
            </form>

             <?php $__env->slot('footer', null, []); ?> 
                <button id="botOpenPositionBack" type="button" class="btn btn-secondary btn-sm px-4" disabled>Back</button>
                <button id="botOpenPositionConfirmSubmit" type="submit" form="botOpenPositionForm"
                    class="btn btn-primary btn-sm px-4" data-processing-submit disabled>Confirm Open</button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botScheduledActionCancelModal','title' => 'Cancel scheduled action?','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => false]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botScheduledActionCancelModal','title' => 'Cancel scheduled action?','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false)]); ?>
        <p class="mb-2">
            The pending <strong data-scheduled-action-cancel-label>scheduled action</strong> will be cancelled and will not run when its trigger is reached.
        </p>
        <p class="bot-muted small mb-0">
            Your bot and any currently open position will stay unchanged. The action will remain in Schedule History as Cancelled.
        </p>

         <?php $__env->slot('footer', null, []); ?> 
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
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>

    
    <?php if($canScheduleActions ?? false): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botScheduleActionModal','title' => 'Schedule Action','size' => 'lg','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botScheduleActionModal','title' => 'Schedule Action','size' => 'lg','theme' => 'dark','footerAlign' => 'end']); ?>
            <form
                id="botScheduleActionForm"
                action="<?php echo e(route('user.bots.scheduled-actions.store', $bot)); ?>"
                method="POST"
                data-ajax-submit
                data-scheduled-action-form
                data-price-url="<?php echo e(route('user.bots.scheduled-actions.price', $bot)); ?>"
                data-symbol="<?php echo e($bot->symbol); ?>"
                data-timezone="<?php echo e($scheduledActionTimezone ?? 'UTC'); ?>"
                data-is-spot="<?php echo e($isSpotBot ? '1' : '0'); ?>">
                <?php echo csrf_field(); ?>
                
                <input id="botScheduledTimezone" name="scheduled_timezone" type="hidden"
                    value="<?php echo e($scheduledActionTimezone ?? 'UTC'); ?>">

                <?php
                    $scheduledCloseIds = array_map('intval', $scheduledAccountEligibility['close_target_ids'] ?? []);
                    $scheduledOpenRestriction = $executionCutoffRestriction ?? $entryExecutionLimitRestriction ?? null;
                    $scheduledCanOpen = (bool) ($scheduledAccountEligibility['can_open'] ?? false) && $scheduledOpenRestriction === null;
                    $scheduledLegacyCloseEligible = $executionTargets->isEmpty() && !empty($scheduledAccountEligibility['legacy_close_position_id']);
                    $scheduledHasClose = $scheduledCloseIds !== [] || $scheduledLegacyCloseEligible;
                ?>
                <div class="bot-schedule-intro">
                    <span class="bot-schedule-intro-icon" aria-hidden="true"><i class="fas fa-clock"></i></span>
                    <div>
                        <div class="bot-schedule-intro-title">Create a one-time trading instruction</div>
                        <div class="bot-muted small"><?php echo e($bot->symbol); ?> · The action executes only when its trigger is reached.</div>
                    </div>
                </div>

                <section class="bot-schedule-step" aria-labelledby="botScheduleActionHeading">
                    <div class="bot-schedule-step-heading">
                        <span class="bot-schedule-step-number" aria-hidden="true">1</span>
                        <div><h6 id="botScheduleActionHeading">Trade action</h6><p>What should this schedule do?</p></div>
                    </div>
                    <div class="row bot-scheduled-form-grid">
                    <div class="<?php echo e($isSpotBot ? 'col-12' : 'col-md-6'); ?>" data-scheduled-action-field>
                        <label class="form-label text-white" for="botScheduledAction">Action</label>
                        <select id="botScheduledAction" name="action" class="form-select" required>
                            <option value="open" <?php echo e(!$scheduledCanOpen ? 'disabled' : ''); ?> <?php echo e(!$scheduledHasClose && $scheduledCanOpen ? 'selected' : ''); ?>>Open Position</option>
                            <option value="close" <?php echo e(!$scheduledHasClose ? 'disabled' : ''); ?> <?php echo e($scheduledHasClose ? 'selected' : ''); ?>>Close Position</option>
                        </select>
                    </div>
                    <?php if($isSpotBot): ?>
                        <input id="botScheduledPositionType" name="position_type" type="hidden" value="long">
                    <?php else: ?>
                        <div class="col-md-6" data-scheduled-position-type>
                            <label class="form-label text-white" for="botScheduledPositionType">Direction</label>
                            <select id="botScheduledPositionType" name="position_type" class="form-select">
                                <?php if (! ($bot->entryDirectionRestriction('long'))): ?>
                                    <option value="long">Long</option>
                                <?php endif; ?>
                                <?php if (! ($bot->entryDirectionRestriction('short'))): ?>
                                    <option value="short">Short</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    </div>
                    <p class="bot-muted small mb-0 mt-2" data-scheduled-action-eligibility-note>
                        <?php if($scheduledOpenRestriction): ?>
                            <?php echo e($scheduledOpenRestriction); ?>

                        <?php elseif(!$scheduledCanOpen): ?>
                            Scheduled OPEN is unavailable until every bot position is closed and pending exchange operations are reconciled.
                        <?php elseif(!$scheduledHasClose): ?>
                            All positions are flat. Select the accounts for your next scheduled OPEN.
                        <?php else: ?>
                            Scheduled CLOSE can target one or more accounts with eligible open positions.
                        <?php endif; ?>
                    </p>
                </section>

                <section class="bot-schedule-step" aria-labelledby="botScheduleAccountsHeading">
                    <div class="bot-schedule-step-heading">
                        <span class="bot-schedule-step-number" aria-hidden="true">2</span>
                        <div><h6 id="botScheduleAccountsHeading">Execution accounts</h6><p>Choose the accounts that should receive this action.</p></div>
                    </div>
                    <div class="bot-schedule-account-panel" data-scheduled-target-scope
                        data-scheduled-can-open="<?php echo e($scheduledCanOpen ? '1' : '0'); ?>"
                        data-scheduled-legacy-close-eligible="<?php echo e($scheduledLegacyCloseEligible ? '1' : '0'); ?>"
                        data-scheduled-close-count="<?php echo e(count($scheduledCloseIds)); ?>">
                        <div class="bot-schedule-account-select-row">
                            <label for="botScheduledTargetScope" class="form-label text-white mb-0">Account scope</label>
                            <span class="bot-schedule-count" data-scheduled-target-count aria-live="polite"></span>
                        </div>
                        <select id="botScheduledTargetScope" name="target_scope" class="form-select" data-scheduled-scope-select>
                            <option value="all">All enabled accounts</option>
                            <?php if($executionTargets->where('enabled', true)->count() > 1): ?>
                                <option value="selected">Choose specific accounts</option>
                            <?php endif; ?>
                        </select>
                        <p class="bot-muted small bot-schedule-scope-hint" data-scheduled-scope-guidance>
                            The enabled account list is frozen when you schedule this action.
                        </p>
                        <div class="d-none bot-schedule-target-choices" data-scheduled-target-choices>
                            <div class="bot-schedule-target-tools">
                                <label for="botScheduleAccountSearch" class="visually-hidden">Search execution accounts</label>
                                <input id="botScheduleAccountSearch" class="form-control" type="search"
                                    placeholder="Search exchange or account" autocomplete="off"
                                    data-scheduled-account-search>
                                <div class="bot-schedule-quick-actions">
                                    <button type="button" class="bot-schedule-text-action" data-scheduled-select-all>Select shown</button>
                                    <button type="button" class="bot-schedule-text-action" data-scheduled-clear-all>Clear all</button>
                                </div>
                            </div>
                            <div class="bot-schedule-target-list" role="group" aria-label="Execution accounts">
                                <?php $__currentLoopData = $executionTargets->where('enabled', true); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $scheduledTarget): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $scheduledAccount = $scheduledTarget->exchangeApiKey;
                                        $scheduledExchange = $scheduledAccount?->exchange;
                                    ?>
                                    <label class="bot-schedule-target-item" for="botScheduleTarget<?php echo e($scheduledTarget->id); ?>"
                                        data-scheduled-target-item>
                                        <input class="form-check-input" type="checkbox"
                                            id="botScheduleTarget<?php echo e($scheduledTarget->id); ?>"
                                            name="target_ids[]" value="<?php echo e($scheduledTarget->id); ?>"
                                            data-scheduled-target-choice
                                            data-scheduled-target-live="<?php echo e($scheduledAccount?->is_live ? '1' : '0'); ?>"
                                            data-scheduled-close-eligible="<?php echo e(in_array((int) $scheduledTarget->id, $scheduledCloseIds, true) ? '1' : '0'); ?>"
                                            disabled>
                                        <span class="bot-schedule-target-info">
                                            <strong><?php echo e($scheduledExchange?->name ?? 'Exchange account'); ?></strong>
                                            <small><?php echo e($scheduledAccount?->name ?? ('Account #' . $scheduledTarget->exchange_api_key_id)); ?> · target #<?php echo e($scheduledTarget->id); ?></small>
                                        </span>
                                        <span class="bot-schedule-env <?php echo e($scheduledAccount?->is_live ? 'is-live' : 'is-testnet'); ?>">
                                            <?php echo e($scheduledAccount?->is_live ? 'LIVE' : 'Testnet'); ?>

                                        </span>
                                    </label>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                            <p class="bot-muted small d-none mb-0 mt-2" data-scheduled-search-empty>No accounts match the search.</p>
                            <p class="bot-muted small mb-0 mt-2">Selected-account actions do not propagate to copy-trading followers.</p>
                        </div>
                        <?php if($executionTargets->where('enabled', true)->contains(fn ($t) => $t->exchangeApiKey?->is_live) || ($executionTargets->where('enabled', true)->isEmpty() && $bot->exchangeApiKey?->is_live)): ?>
                            <div class="bot-schedule-live-warning mt-2" role="alert" data-scheduled-live-warning>
                                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                                <span><strong>Live funds.</strong> A triggered action may place orders using real funds on included LIVE accounts.</span>
                            </div>
                        <?php endif; ?>
                        <?php if($executionTargets->where('enabled', true)->isEmpty()): ?>
                            <div class="bot-muted small mt-2">Legacy single-account bot — the connected account will be used.</div>
                        <?php endif; ?>
                        <p class="bot-muted small bot-schedule-position-note mt-2 mb-0" data-scheduled-position-binding-note>
                            For CLOSE, only accounts with eligible open positions appear. Each original position is bound when saved; an already closed position is skipped. Replacement positions are never closed by older instructions.
                        </p>
                    </div>
                </section>

                <section class="bot-schedule-step" aria-labelledby="botScheduleTriggerHeading">
                    <div class="bot-schedule-step-heading">
                        <span class="bot-schedule-step-number" aria-hidden="true">3</span>
                        <div><h6 id="botScheduleTriggerHeading">Trigger</h6><p>Choose when this instruction should execute.</p></div>
                    </div>
                    <div class="row bot-scheduled-form-grid">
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
                            <span class="bot-muted small">Current <?php echo e($bot->symbol); ?> price</span>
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
                            Timezone: <span data-scheduled-timezone-label><?php echo e($scheduledActionTimezone ?? 'UTC'); ?></span>
                        </div>
                    </div>
                    <div class="col-12" data-scheduled-preview>
                        <div class="alert alert-info bot-scheduled-preview mb-0" role="status" aria-live="polite">
                            <strong data-scheduled-preview-title>Trigger preview</strong>
                            <div class="small mt-1" data-scheduled-preview-text>Waiting for the current exchange price…</div>
                        </div>
                    </div>
                    </div>
                    <p class="bot-muted small bot-schedule-price-note mb-0 mt-2">
                        Price triggers use this bot's primary exchange market price, regardless of the selected execution accounts.
                    </p>
                </section>

                <div class="row bot-scheduled-form-grid bot-schedule-protection-row">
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
                </div>
                <p class="bot-muted small bot-schedule-disclaimer mb-0">
                    Orders execute independently in each selected account's configured Live/Testnet mode. Actual fills may differ; partial failures are reported per account.
                </p>
            </form>
             <?php $__env->slot('footer', null, []); ?> 
                <div class="bot-schedule-sticky-actions">
                    <span class="bot-schedule-footer-context" data-scheduled-footer-scope aria-live="polite">Review the action and accounts before scheduling.</span>
                    <div class="bot-schedule-footer-buttons">
                        <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" form="botScheduleActionForm" class="btn btn-scheduled-action-solid btn-sm px-4"
                            data-processing-submit data-processing-text="Scheduling...">Schedule Action</button>
                    </div>
                </div>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if($canScaleIn): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botScaleInModal','title' => 'Confirm Scale-In','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botScaleInModal','title' => 'Confirm Scale-In','theme' => 'dark','footerAlign' => 'end']); ?>
            <div class="bot-scale-in-intro">
                <span class="bot-scale-in-icon" aria-hidden="true">
                    <i class="fas fa-layer-group"></i>
                </span>
                <div>
                    <div class="bot-scale-in-context">
                        <span class="bot-direction-badge <?php echo e($scaleInDirectionClass); ?>"><?php echo e($scaleInDirectionLabel); ?></span>
                        <span class="bot-scale-in-environment <?php echo e($bot->is_live ? 'is-live' : 'is-testnet'); ?>">
                            <?php echo e($botModeLabel); ?> order
                        </span>
                    </div>
                    <h6 class="bot-scale-in-intro-title">Add to the current <?php echo e(strtolower($scaleInDirectionLabel)); ?> position</h6>
                    <p class="bot-scale-in-intro-copy">
                        <?php if($isSpotBot): ?>
                            Enter a percentage of the current position investment for this additional Spot BUY.
                        <?php else: ?>
                            Enter a percentage of the current position margin for this same-direction market order.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <section class="bot-scale-in-settings" aria-labelledby="botScaleInPercentageLabel">
                <div class="bot-scale-in-field">
                    <label class="bot-scale-in-settings-title" id="botScaleInPercentageLabel" for="botScaleInPercentage">
                        <?php echo e($isSpotBot ? 'Investment Percentage' : 'Margin Percentage'); ?>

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
                        <?php if($isSpotBot): ?>
                            The new BUY uses this percentage of the current position investment. Copied Spot bots apply the same proportional increase to their own investment.
                        <?php else: ?>
                            The new order uses this percentage of the current position margin. Copied Futures bots apply the same proportional increase to their own position margin.
                        <?php endif; ?>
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
                        <?php if($isSpotBot): ?>
                            Held quantity and cost basis will increase. Potential profit and loss from future price movement will increase, and the weighted acquisition price may change.
                        <?php else: ?>
                            Position size and potential profit and loss will increase. The weighted entry price may change. This does not add isolated collateral.
                        <?php endif; ?>
                    </span>
                </div>
            </div>

             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-secondary px-4 bot-scale-in-footer-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="botScaleInForm" class="btn btn-primary px-4 bot-scale-in-footer-btn" data-processing-submit data-processing-text="Processing...">Confirm Scale-In</button>
             <?php $__env->endSlot(); ?>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>

    
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botDuplicateConfirmModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botDuplicateConfirmModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <form action="<?php echo e(route('user.bots.duplicate', $bot)); ?>" method="POST" data-ajax-submit>
            <?php echo csrf_field(); ?>
            <h5 class="text-white mb-0">Duplicate Bot?</h5>
            <p class="bot-muted mb-0 mt-2">Create a copy of this bot on another exchange account. All settings will be duplicated.</p>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit data-processing-text="Processing...">Duplicate</button>
            </div>
        </form>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/chartjs/chart.min.js')); ?>"></script>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/bot-show.js'); ?>
<?php echo $__env->make('user.bots.partials.positions-inline-navigation', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <script>
        (function () {
            const selection = document.getElementById('botOpenPositionModal');
            const confirmation = document.getElementById('botOpenPositionConfirmModal');
            const Modal = window.bootstrap?.Modal;
            if (!selection || !confirmation || !Modal) return;

            const trigger = document.getElementById('botOpenPositionTrigger');
            const direction = document.getElementById('botOpenPositionType');
            const form = document.getElementById('botOpenPositionForm');
            const summary = document.getElementById('botOpenPositionDirection');
            const review = document.getElementById('botOpenPositionReview');
            const back = document.getElementById('botOpenPositionBack');
            const submit = document.getElementById('botOpenPositionConfirmSubmit');
            let nextModal = null;

            // Finish hiding the current dialog before showing the next one.
            for (const [modal, button, next] of [[selection, review, confirmation], [confirmation, back, selection]]) {
                button.addEventListener('click', function () {
                    nextModal = next;
                    Modal.getOrCreateInstance(modal).hide();
                });
                modal.addEventListener('shown.bs.modal', function () { button.disabled = false; });
                modal.addEventListener('hide.bs.modal', function () { button.disabled = true; });
                modal.addEventListener('hidden.bs.modal', function () {
                    if (nextModal) {
                        const target = nextModal;
                        nextModal = null;
                        Modal.getOrCreateInstance(target).show();
                    } else {
                        trigger.focus();
                    }
                });
            }

            confirmation.addEventListener('show.bs.modal', function () {
                if (direction) {
                    form.elements.position_type.value = direction.value;
                    summary.textContent = direction.selectedOptions[0]?.textContent ?? '';
                }
            });
            confirmation.addEventListener('shown.bs.modal', function () {
                submit.disabled = !form.elements.position_type.value;
            });
            confirmation.addEventListener('hide.bs.modal', function () { submit.disabled = true; });
        })();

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
            var form = document.getElementById('botSlTpForm');
            if (!form) return;

            var positionRows = Array.from(form.querySelectorAll('[data-sltp-position]'));
            var configuredTargets = Array.from(form.querySelectorAll('[data-sltp-target-leverage]'));
            var defaultLeverage = <?php echo e($isSpotBot ? 1 : max(1, (int) $bot->leverage)); ?>;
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

            function estimate(type, value, entry, contracts, direction, isStop, leverage) {
                if (!type || !(value > 0)) return { price: null, pnl: null, status: 'disabled' };
                var pnlDirection = isStop ? -1 : 1;
                // A Target Price is an absolute exit price; entry data is only required to preview P&L.
                var price = type === 'target_price' ? value : null;
                if (!(entry > 0)) return { price: price, pnl: null, status: 'no-entry' };
                if (type === 'percentage' || type === 'roi_percentage') {
                    var marketPercent = type === 'roi_percentage' ? value / Math.max(1, leverage) : value;
                    price = entry * (1 + direction * pnlDirection * marketPercent / 100);
                } else if (type === 'fixed_usdt') {
                    if (!(contracts > 0)) return { price: null, pnl: null, status: 'no-quantity' };
                    price = entry + value * pnlDirection * direction / contracts;
                } else if (type !== 'target_price') {
                    return { price: null, pnl: null, status: 'disabled' };
                }
                if (!(price > 0) || !Number.isFinite(price)) {
                    return { price: null, pnl: null, status: 'invalid' };
                }
                // PHP rounds actual trigger prices to 8 decimal places.
                price = Number(price.toFixed(8));
                if (!(price > 0)) return { price: null, pnl: null, status: 'invalid' };
                // Match the server's long/short directional guards for target prices.
                if (type === 'target_price' &&
                    (direction * (price - entry) * pnlDirection <= 0)) {
                    return { price: price, pnl: null, status: 'invalid' };
                }
                var marketPercent = Math.abs(price - entry) / entry * 100;
                var positionLeverage = Math.max(1, Number(leverage) || 1);
                if (!(contracts > 0)) return { price: price, pnl: null, status: 'no-quantity',
                    marketPercent: marketPercent, leverage: positionLeverage };
                var pnl = direction * (price - entry) * contracts;
                return { price: price, pnl: pnl, status: 'ready',
                    marketPercent: marketPercent, leverage: positionLeverage };
            }

            function priceLabel(result) {
                if (result.status === 'disabled') return '--';
                if (result.status === 'position-specific') return 'Position-specific protection';
                if (result.status === 'invalid' && !(result.price > 0)) return 'Invalid trigger price';
                if (result.price > 0) return format(result.price, 8) + ' USDT';
                return 'Available after entry';
            }

            function pnlLabel(result, isStop) {
                if (result.status === 'disabled') return '--';
                if (result.status === 'invalid') return 'Invalid target for position side / entry';
                if (result.status === 'unattributed') return 'Exchange mapping unavailable; reconcile position';
                if (result.status === 'position-specific') return 'Bot-level settings do not override this position';
                if (result.status !== 'ready') return 'P&L available after position opens';
                if (result.pnl * (isStop ? -1 : 1) <= 0) return 'Invalid target for position side / entry';
                return format(Math.abs(result.pnl), 2) + ' USDT estimated';
            }

            function movementLabel(result) {
                if (result.status !== 'ready' || !Number.isFinite(result.marketPercent)) return '--';
                var movement = result.marketPercent;
                var roi = movement * result.leverage;
                return format(movement, 4) + '% market move ≈ '
                    + format(roi, 4) + '% ROI at ' + result.leverage + 'x';
            }

            function adverseMoveWarning(result) {
                // Informational only: actual liquidation depends on exchange,
                // margin mode, maintenance requirements, and collateral.
                return result.status === 'ready' && result.leverage > 1
                    && result.marketPercent * result.leverage >= 80
                    ? 'High-loss target: liquidation may occur before this stop. Check exchange liquidation price.'
                    : '';
            }

            function updateValueLabel(prefix) {
                var typeInput = form.querySelector('[name="' + prefix + '_type"]');
                var valueInput = form.querySelector('[name="' + prefix + '_value"]');
                var label = form.querySelector('[data-sltp-value-label="' + prefix + '"]');
                if (!typeInput || !valueInput || !label) return;
                if (typeInput.value === 'target_price') {
                    label.textContent = 'Target exit price (USDT)';
                    valueInput.placeholder = 'e.g. 2450.00';
                } else if (typeInput.value === 'percentage') {
                    label.textContent = 'Market-price movement (%)';
                    valueInput.placeholder = 'e.g. 5';
                } else if (typeInput.value === 'roi_percentage') {
                    label.textContent = 'Existing leveraged ROI target (%) — preserved';
                    valueInput.placeholder = 'e.g. 10';
                } else if (typeInput.value === 'fixed_usdt') {
                    label.textContent = 'USDT amount';
                    valueInput.placeholder = 'e.g. 10';
                } else {
                    label.textContent = 'Value';
                }
            }

            function updatePercentageHint(prefix) {
                var type = form.querySelector('[name="' + prefix + '_type"]').value;
                var value = Number(form.querySelector('[name="' + prefix + '_value"]').value || 0);
                var hint = form.querySelector('[data-sltp-percentage-hint="' + prefix + '"]');
                if (!hint) return;
                hint.hidden = type !== 'percentage' && type !== 'roi_percentage';
                if (hint.hidden) return;

                // Only display trusted, escaped strings inside the preview markup.
                function escapeHintText(text) {
                    return String(text).replace(/[&<>"']/g, function (char) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char];
                    });
                }
                function setHint(summary, html) {
                    hint.textContent = summary;
                    // Populate HTML last; writing textContent after innerHTML would erase the table.
                    if ('innerHTML' in hint) hint.innerHTML = html;
                }
                if (!(value > 0) || !Number.isFinite(value)) {
                    setHint('Enter a positive percentage to preview its market movement.',
                        '<div class="text-muted">Enter a positive percentage to preview its market movement.</div>');
                    return;
                }

                var isExistingRoi = type === 'roi_percentage';
                var scopeNote = isExistingRoi
                    ? 'Existing ROI setting is preserved; switching to Percentage (%) changes the trigger.'
                    : 'Market movement stays the same across exchanges; estimated ROI varies with leverage.';
                var targetScope = positionRows.length > 0 ? positionRows.map(function (row) {
                    return {
                        name: 'Open position #' + (row.dataset.positionId || '—'),
                        leverage: Math.max(1, Number(row.dataset.leverage || 1))
                    };
                }) : configuredTargets.map(function (target) {
                    return {
                        name: target.dataset.sltpTargetName || 'Exchange',
                        leverage: Math.max(1, Number(target.dataset.sltpTargetLeverage || 1))
                    };
                });
                if (targetScope.length === 0) targetScope = [{ name: 'Example', leverage: defaultLeverage }];
                var displayed = targetScope.slice(0, 8).map(function (target) {
                    var leverage = Math.max(1, Number(target.leverage) || 1);
                    var move = isExistingRoi ? value / leverage : value;
                    var roi = isExistingRoi ? value : value * leverage;
                    return {
                        summary: target.name + ' (' + leverage + 'x): ' + format(move, 4) + '% price move ≈ ' + format(roi, 4) + '% ROI',
                        html: '<tr><td>' + escapeHintText(target.name) + '</td>'
                            + '<td>' + leverage + 'x</td>'
                            + '<td>' + format(move, 4) + '%</td>'
                            + '<td>~' + format(roi, 4) + '%</td></tr>'
                    };
                });
                var summary = (isExistingRoi ? 'Existing leveraged ROI (unchanged): ' : 'Market-price percentage: ')
                    + displayed.map(function (row) { return row.summary; }).join(' · ')
                    + '. ' + scopeNote;
                var html = '<div class="border border-secondary rounded-3 p-2">'
                    + '<div class="fw-semibold mb-2">' + (isExistingRoi ? 'Existing leveraged ROI — preserved' : 'Market move and estimated ROI') + '</div>'
                    + '<div class="table-responsive"><table class="table table-sm table-borderless align-middle mb-0">'
                    + '<thead><tr><th scope="col">Exchange / Position</th><th scope="col">Leverage</th>'
                    + '<th scope="col">Market move</th><th scope="col">Est. ROI</th></tr></thead>'
                    + '<tbody>' + displayed.map(function (row) { return row.html; }).join('') + '</tbody></table></div>'
                    + (targetScope.length > displayed.length ? '<div class="text-muted mt-1">More exchange accounts not shown.</div>' : '')
                    + '<div class="text-muted mt-2">' + scopeNote + ' Estimates exclude fees, funding and slippage.</div>'
                    + '</div>';
                setHint(summary, html);
            }

            function render(prefix, isStop) {
                var type = form.querySelector('[name="' + prefix + '_type"]').value;
                var value = Number(form.querySelector('[name="' + prefix + '_value"]').value || 0);
                var priceKey = isStop ? 'stop-price' : 'take-profit-price';
                var pnlKey = isStop ? 'stop-pnl' : 'take-profit-pnl';
                var priceOutput = form.querySelector('[data-sltp-output="' + priceKey + '"]');
                var pnlOutput = form.querySelector('[data-sltp-output="' + pnlKey + '"]');
                var results = [];
                positionRows.forEach(function (row) {
                    var entry = Number(row.dataset.entry || 0);
                    var contracts = Math.abs(Number(row.dataset.contracts || 0));
                    var direction = row.dataset.side === 'short' ? -1 : 1;
                    var result = row.dataset.inheritsSltp === '0'
                        ? { price: null, pnl: null, status: 'position-specific' }
                        : row.dataset.attributed === '0'
                            ? { price: null, pnl: null, status: 'unattributed' }
                            : estimate(type, value, entry, contracts, direction, isStop,
                                Math.max(1, Number(row.dataset.leverage || 1)));
                    results.push(result);
                    var priceCell = row.querySelector('[data-sltp-cell="' + priceKey + '"]');
                    var pnlCell = row.querySelector('[data-sltp-cell="' + pnlKey + '"]');
                    if (priceCell) priceCell.textContent = priceLabel(result);
                    if (pnlCell) {
                        pnlCell.textContent = pnlLabel(result, isStop);
                        pnlCell.classList.toggle('text-danger', result.status === 'invalid');
                        pnlCell.classList.toggle('bot-sltp-estimate', result.status === 'ready'
                            && (isStop ? result.pnl < 0 : result.pnl > 0));
                    }
                    var movementCell = row.querySelector('[data-sltp-cell="' + (isStop ? 'stop-movement' : 'take-profit-movement') + '"]');
                    if (movementCell) movementCell.textContent = movementLabel(result);
                    if (isStop) {
                        var riskCell = row.querySelector('[data-sltp-cell="stop-risk"]');
                        if (riskCell) {
                            var warning = adverseMoveWarning(result);
                            riskCell.textContent = warning;
                            riskCell.hidden = warning === '';
                        }
                    }
                });

                if (!type || !(value > 0)) {
                    priceOutput.textContent = '--';
                    pnlOutput.textContent = '--';
                } else if (type === 'target_price') {
                    // This remains visible even for bots without any open position.
                    priceOutput.textContent = format(value, 8) + ' USDT';
                    pnlOutput.textContent = results.length === 0
                        ? 'P&L available after a position opens'
                        : results.length === 1 ? pnlLabel(results[0], isStop) : 'See per-exchange estimates below';
                } else if (results.length === 1) {
                    priceOutput.textContent = priceLabel(results[0]);
                    pnlOutput.textContent = pnlLabel(results[0], isStop);
                } else if (results.length > 1) {
                    priceOutput.textContent = 'See per-exchange estimates below';
                    pnlOutput.textContent = 'See per-exchange estimates below';
                } else {
                    priceOutput.textContent = 'Available after a position opens';
                    pnlOutput.textContent = 'Available after a position opens';
                }
            }

            function updateEstimates() {
                updateValueLabel('stop_loss');
                updateValueLabel('take_profit');
                updatePercentageHint('stop_loss');
                updatePercentageHint('take_profit');
                render('stop_loss', true);
                render('take_profit', false);
            }

            form.querySelectorAll('[name="stop_loss_type"], [name="stop_loss_value"], [name="take_profit_type"], [name="take_profit_value"]').forEach(function (input) {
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


    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('user.bots.partials.copy-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.bots.partials.multi-exchange-edit-safety-modal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\show.blade.php ENDPATH**/ ?>