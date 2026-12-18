@extends('user.layouts.app')

@section('title', 'Trading Bots')

@php
    $botTimezoneService = app(\App\Services\UserTimezoneService::class);
    $targetListPresenter = app(\App\Services\TradingBots\BotListTargetPresentationService::class);
    $formatBotDate = function ($date) use ($botTimezoneService) {
        return $botTimezoneService->formatDateForUser($date, authUser()) ?? '--';
    };
@endphp

@section('content')
    @php
        $isImpersonatingSession = app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
    @endphp
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-robot"></i> Trading Automation</span>
                <h5 class="mb-2">Manage bots that listen for TradingView webhook alerts</h5>
                <p class="mb-0">Create the bot, connect TradingView with the private webhook, and valid trading alerts can start as soon as the bot is active.</p>
            </div>
            <div class="bot-card-actions">
                <a href="{{ route('user.tutorials.tradingview') }}" class="btn btn-light btn-md">
                    <i class="fas fa-book-open me-2"></i>TradingView Tutorial
                </a>
                @if (!isset($exchangeAccessAllowed) || $exchangeAccessAllowed)
                    <a href="{{ route('user.exchange-accounts.index') }}" class="btn btn-light btn-md">Exchange API Keys</a>
                @endif
                @if (!$isImpersonatingSession)
                    <a href="{{ route('user.bots.create') }}" class="btn btn-primary btn-md">
                        <i class="fas fa-plus me-2"></i>Create Bot
                    </a>
                @endif
            </div>
        </div>

        @if ($isImpersonatingSession)
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-user-secret mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Impersonation mode</strong>
                    <span>Bot creation is disabled while impersonating this user.</span>
                </div>
            </div>
        @endif

        @if (!empty($exchangeRetirementNotices) && count($exchangeRetirementNotices) > 0)
            @foreach ($exchangeRetirementNotices as $notice)
                <div class="bot-callout bot-callout-warning mb-3">
                    <i class="fas fa-triangle-exclamation mt-1"></i>
                    <div>
                        @if (($notice['state'] ?? '') === 'creation_blocked')
                            <strong class="d-block mb-1">{{ $notice['exchange_name'] }} is in retirement mode</strong>
                            <span>
                                New API keys and bots are disabled for this exchange.
                                @if (!is_null($notice['countdown_days']))
                                    Existing bots can run for {{ max(0, (int) $notice['countdown_days']) }} more day(s).
                                @endif
                            </span>
                        @elseif (($notice['state'] ?? '') === 'retired')
                            <strong class="d-block mb-1">{{ $notice['exchange_name'] }} is retired</strong>
                            <span>Trading execution is disabled for this exchange.</span>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif

        @if (!$isImpersonatingSession && $showTelegramSetupPrompt)
            <div class="bot-callout bot-telegram-callout mb-3">
                <span class="bot-telegram-icon" aria-hidden="true">
                    <i class="fa-brands fa-telegram"></i>
                </span>
                <div class="bot-telegram-copy">
                    <strong>Get bot updates in Telegram</strong>
                    <span>Receive position, SL/TP, scheduled-action, margin, and execution-failure notifications when you are away from the dashboard.</span>
                </div>
                <a href="{{ route('user.settings.telegram') }}" class="btn btn-primary btn-sm bot-telegram-action">
                    <span>Set up Telegram</span>
                    <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        @endif

        <div class="bot-panel bot-panel-with-filter">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">My Bots</h6>
                    <p class="bot-panel-subtitle mb-0">Bot-level trading results and independent exchange execution targets at a glance.</p>
                    <div class="bot-market-tabs mt-3">
                        @php
                            $marketQueryBase = [
                                'order' => $botOrderFilter,
                                'status' => $botStatusFilter,
                                'position' => $botPositionFilter,
                                'exchange' => $botExchangeFilter,
                                'mode' => $botModeFilter,
                                'type' => $botTypeFilter,
                            ];
                        @endphp
                        @foreach($botMarketOptions as $value => $label)
                            @php
                                $marketQuery = array_merge($marketQueryBase, ['market' => $value]);
                            @endphp
                            <a href="{{ route('user.bots.index', $marketQuery) }}"
                                class="btn {{ $botMarketFilter === $value ? 'btn-primary' : 'btn-light' }} btn-sm">
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>
                <form method="GET" action="{{ route('user.bots.index') }}" class="bot-filter-bar">
                    <input type="hidden" name="market" value="{{ $botMarketFilter }}">

                    @php
                        $activeFilterCount = 0;
                        $activeFilterCount += $botOrderFilter !== 'newest' ? 1 : 0;
                        $activeFilterCount += $botStatusFilter !== 'all' ? 1 : 0;
                        $activeFilterCount += $botPositionFilter !== 'all' ? 1 : 0;
                        $activeFilterCount += $botExchangeFilter !== 'all' ? 1 : 0;
                        $activeFilterCount += $showBotModeFilter && $botModeFilter !== 'all' ? 1 : 0;
                        $activeFilterCount += $showBotTypeFilter && $botTypeFilter !== 'all' ? 1 : 0;
                    @endphp

                    <div class="dropdown" data-bs-auto-close="outside">
                        <button class="btn {{ $activeFilterCount > 0 ? 'btn-primary' : 'btn-light' }} btn-sm dropdown-toggle bot-filter-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-sliders-h"></i>
                            <span class="bot-filter-current">Filters{{ $activeFilterCount > 0 ? ' (' . $activeFilterCount . ')' : '' }}</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-dark dropdown-menu-end bot-filter-menu bot-filter-menu-compact">
                            <div class="bot-filter-select-row">
                                <label class="bot-filter-select-label" for="botFilterOrder">Sort</label>
                                <select id="botFilterOrder" name="order" class="form-select form-select-sm bot-filter-select">
                                    @foreach($botOrderOptions as $value => $label)
                                        <option value="{{ $value }}" {{ $botOrderFilter === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="bot-filter-select-row">
                                <label class="bot-filter-select-label" for="botFilterStatus">Status</label>
                                <select id="botFilterStatus" name="status" class="form-select form-select-sm bot-filter-select">
                                    @foreach($botStatusOptions as $value => $label)
                                        <option value="{{ $value }}" {{ $botStatusFilter === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="bot-filter-select-row">
                                <label class="bot-filter-select-label" for="botFilterPosition">Position</label>
                                <select id="botFilterPosition" name="position" class="form-select form-select-sm bot-filter-select">
                                    @foreach($botPositionOptions as $value => $label)
                                        <option value="{{ $value }}" {{ $botPositionFilter === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="bot-filter-select-row mb-0">
                                <label class="bot-filter-select-label" for="botFilterExchange">Exchange</label>
                                <select id="botFilterExchange" name="exchange" class="form-select form-select-sm bot-filter-select">
                                    @foreach($botExchangeOptions as $value => $label)
                                        <option value="{{ $value }}" {{ $botExchangeFilter === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if($showBotModeFilter)
                                <div class="bot-filter-select-row mb-0">
                                    <label class="bot-filter-select-label" for="botFilterMode">Mode</label>
                                    <select id="botFilterMode" name="mode" class="form-select form-select-sm bot-filter-select">
                                        @foreach($botModeOptions as $value => $label)
                                            <option value="{{ $value }}" {{ $botModeFilter === $value ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            @if($showBotTypeFilter)
                                <div class="bot-filter-select-row mb-0">
                                    <label class="bot-filter-select-label" for="botFilterType">Type</label>
                                    <select id="botFilterType" name="type" class="form-select form-select-sm bot-filter-select">
                                        @foreach($botTypeOptions as $value => $label)
                                            <option value="{{ $value }}" {{ $botTypeFilter === $value ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            <div class="d-flex justify-content-end mt-3 bot-filter-actions">
                                <button type="submit" class="btn btn-primary btn-sm px-3">Apply</button>
                            </div>
                        </div>
                    </div>

                    @if($botOrderFilter !== 'newest' || $botStatusFilter !== 'all' || $botMarketFilter !== 'all' || $botPositionFilter !== 'all' || $botExchangeFilter !== 'all' || ($showBotModeFilter && $botModeFilter !== 'all') || ($showBotTypeFilter && $botTypeFilter !== 'all'))
                        <a href="{{ route('user.bots.index', ['clear_filters' => 1]) }}" class="btn btn-outline-light btn-sm bot-filter-clear">Clear</a>
                    @endif
                </form>
            </div>

            <div class="bot-panel-body">
                @php
                    $summaryPnl = (float) ($botListSummary['cumulative_pnl'] ?? 0);
                    $summaryPnlTone = $summaryPnl > 0 ? 'text-success' : ($summaryPnl < 0 ? 'text-danger' : '');
                    $summaryTrades = (int) ($botListSummary['total_trades'] ?? 0);
                    $summaryWins = (int) ($botListSummary['total_wins'] ?? 0);
                    $summaryLosses = (int) ($botListSummary['total_losses'] ?? 0);
                    $summaryWinRate = (float) ($botListSummary['win_rate'] ?? 0);
                    // Recorded trades with zero or unavailable PnL are not counted as wins/losses.
                    $summaryOther = $summaryTrades - $summaryWins - $summaryLosses;
                    $overallMetrics = $botListSummary['overall_metrics'] ?? [];
                @endphp

                <p class="bot-list-metrics-context mb-2">Summary covers entire logical bots matching your filters, including all their execution targets. Selecting an exchange does not limit P&amp;L to that exchange alone.</p>
                <div class="bot-metric-grid bot-list-primary-metrics">
                    <div class="bot-metric">
                        <span class="bot-metric-label">Cumulative P&amp;L</span>
                        <span class="bot-metric-value {{ $summaryPnlTone }}">{{ $summaryPnl > 0 ? '+' : '' }}{{ number_format($summaryPnl, 2) }} <small class="bot-list-metric-unit">USDT</small></span>
                        <small class="bot-list-metric-note">All matching execution targets</small>
                    </div>
                    <div class="bot-metric">
                        <div class="bot-list-metric-heading">
                            <span class="bot-metric-label">Win Rate</span>
                            <span class="bot-list-metric-tag" title="Total Trades">{{ number_format($summaryTrades) }} Trades</span>
                        </div>
                        <span class="bot-metric-value">{{ number_format($summaryWinRate, 1) }}%</span>
                        <small class="bot-list-metric-note"><span class="text-success" title="Winning Trades">{{ $summaryWins }}W</span> / <span class="text-danger" title="Losing Trades">{{ $summaryLosses }}L</span></small>
                        @if ($summaryTrades > 0)
                            <meter class="bot-list-win-meter" min="0" max="100" value="{{ max(0, min(100, $summaryWinRate)) }}" aria-label="Win rate">{{ number_format($summaryWinRate, 1) }}%</meter>
                        @endif
                        @if ($summaryOther > 0)
                            <small class="bot-list-outcome-note" title="Trades not counted as wins or losses have zero or unavailable realized P&amp;L.">{{ $summaryOther }} other {{ $summaryOther === 1 ? 'outcome' : 'outcomes' }} (zero or unavailable P&amp;L)</small>
                        @elseif ($summaryOther < 0)
                            <small class="bot-list-outcome-note bot-list-outcome-alert">Trade outcome counters require review.</small>
                        @endif
                    </div>
                    <div class="bot-metric">
                        <div class="bot-list-metric-heading">
                            <span class="bot-metric-label">Target Capital Allocated</span>
                            <span class="bot-list-metric-tag">{{ $botListRoutingSummary['count'] }} routes</span>
                        </div>
                        <span class="bot-metric-value">{{ number_format($botListRoutingSummary['capital'], 2) }} <small class="bot-list-metric-unit">USDT</small></span>
                        <small class="bot-list-metric-note">{{ $botListRoutingSummary['multi'] }} multi-target / {{ $botListRoutingSummary['single'] }} single-target</small>
                        <small class="bot-list-metric-note">Configured margin / quote spend · enabled targets @if($botListRoutingSummary['unavailable']) · {{ $botListRoutingSummary['unavailable'] }} amounts unavailable @endif</small>
                    </div>
                    <div class="bot-metric">
                        <span class="bot-metric-label">Max Cumulative Drawdown</span>
                        <span class="bot-metric-value {{ !empty($overallMetrics['max_drawdown']) ? 'text-danger' : '' }}">{{ isset($overallMetrics['max_drawdown']) ? number_format(-1 * (float) $overallMetrics['max_drawdown'], 2) : '—' }} <small class="bot-list-metric-unit">USDT</small></span>
                        <small class="bot-list-metric-note">{{ !empty($overallMetrics['max_drawdown_date']) ? $formatBotDate($overallMetrics['max_drawdown_date']) : 'Closed trading history' }}</small>
                    </div>
                </div>

                @if (!empty($overallMetrics) && !empty($overallMetrics['trade_breakdown']))
                    @include('user.bots.partials.extra-metrics', ['metrics' => $overallMetrics, 'formatBotDate' => $formatBotDate, 'compactMetrics' => true])
                @endif

                @forelse ($bots as $bot)
                    @php
                        if ($bot->status) {
                            $statusClass = 'bot-badge-active';
                            $statusText = 'Active';
                        } else {
                            $statusClass = 'bot-badge-paused';
                            $statusText = 'Paused';
                        }
                        $pnlColor = $bot->cumulative_pnl > 0 ? 'text-success' : ($bot->cumulative_pnl < 0 ? 'text-danger' : '');
                        $symbolInfo = $botSymbolMetadata[$bot->id] ?? null;
                        $targetRows = $targetListPresenter->forBot($bot);
                        $anyOpen = $bot->activePosition !== null || collect($targetRows)->contains(fn ($target) => $target['has_open_position']);
                        $anyAwaiting = ($bot->position_sync_state === \App\Models\Bot::POSITION_SYNC_AWAITING_FLAT && $bot->bot_opened !== null)
                            || collect($targetRows)->contains(fn ($target) => $target['awaiting_flat']);
                        $marginMode = $bot->normalizedMarginMode();
                        $botOtherOutcomes = (int) $bot->total_trades - (int) $bot->total_wins - (int) $bot->total_losses;
                    @endphp
                    @if ($loop->first)
                        <div class="table-responsive bot-list-table-wrapper">
                            <table class="table bot-table bot-list-table align-middle mb-0">
                                <thead class="bg-dark text-white">
                                    <tr>
                                        <th class="ps-4">Bot / Asset</th>
                                        <th>Exchange targets</th>
                                        <th>Target investment</th>
                                        <th>Performance</th>
                                        <th>Status</th>
                                        <th class="text-end pe-4">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                    @endif
                    <tr>
                        <td data-label="Bot / Asset">
                            <div class="d-flex align-items-center">
                                <div class="symbol-icon-wrapper me-3 flex-shrink-0">
                                    @if($symbolInfo && $symbolInfo->logo_url)
                                        <img src="{{ $symbolInfo->logo_url }}" alt="{{ $bot->symbol }}" class="bot-symbol-logo rounded-circle shadow-sm" width="36" height="36">
                                    @else
                                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 36px; height: 36px; font-size: 14px; font-weight: bold;">
                                            {{ substr($bot->symbol, 0, 1) }}
                                        </div>
                                    @endif
                                </div>
                                <div class="bot-row-primary">
                                    @if ($bot->is_child_bot || $anyOpen || $anyAwaiting)
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            @if ($bot->is_child_bot)
                                                <span class="badge rounded-pill bg-secondary text-white fw-normal flex-shrink-0">Copied</span>
                                            @endif
                                            @if ($anyOpen)
                                                <span class="badge rounded-pill bg-success text-white fw-normal flex-shrink-0">Open Position</span>
                                            @elseif ($anyAwaiting)
                                                <span class="badge rounded-pill bg-warning text-dark fw-normal flex-shrink-0">Awaiting Sync</span>
                                            @endif
                                        </div>
                                    @endif
                                    <strong class="bot-row-title text-break"><span class="bot-list-name">{{ $bot->name }}</span>
                                    </strong>
                                    <div class="bot-row-meta text-muted small">{{ $bot->symbol }}</div>
                                    @include('user.bots.partials.parent-bot-reference', ['bot' => $bot])
                                </div>
                            </div>
                        </td>
                        <td data-label="Exchanges">
                            <div class="bot-list-execution-targets">
                                @foreach($targetRows as $target)
                                    <div class="bot-list-target-line">
                                        @if($target['logo_url'])
                                            <img src="{{ $target['logo_url'] }}" alt="{{ $target['name'] }} logo" class="bot-list-exchange-logo" width="24" height="24" loading="lazy">
                                        @else
                                            <span class="bot-list-exchange-fallback" aria-hidden="true">{{ mb_substr($target['name'], 0, 1) }}</span>
                                        @endif
                                        <span class="bot-list-target-description">
                                            <strong>{{ $target['name'] }}</strong>
                                            <small>{{ $target['is_live'] === null ? 'Environment unknown' : ($target['is_live'] ? 'LIVE' : 'TESTNET / DEMO') }}
                                                @unless($target['enabled']) · Disabled @endunless
                                                @if($target['account_label']) · {{ $target['account_label'] }} @endif
                                            </small>
                                        </span>
                                        <span class="bot-list-target-mobile-investment">
                                            <strong>{{ $target['initial_margin'] === null ? 'Margin unavailable' : number_format($target['initial_margin'], 2) . ' USDT margin' }}</strong>
                                            <small>{{ $target['leverage'] ? $target['leverage'] . 'x' : '—' }} leverage · {{ $target['investment_type'] ?: 'Investment type unavailable' }}@if($target['investment_type'] === 'Compounding' && $target['compounding_percentage'] !== null) ({{ number_format((float) $target['compounding_percentage'], 2) }}%)@endif</small>
                                        </span>
                                    </div>
                                @endforeach
                                <div class="bot-row-meta small">{{ count($targetRows) }} {{ count($targetRows) === 1 ? 'execution target' : 'execution targets' }} · {{ ucfirst($bot->bot_type) }}
                                    @if($marginMode) · {{ ucfirst($marginMode) }} margin @endif
                                </div>
                            </div>
                        </td>
                        <td data-label="Target investment">
                            <div class="bot-list-target-configurations" data-target-count="{{ count($targetRows) }}">
                                @foreach($targetRows as $target)
                                    <div class="bot-list-target-config">
                                        <span class="bot-row-value">
                                            {{ $target['initial_margin'] === null ? '—' : number_format($target['initial_margin'], 2) . ' USDT' }}
                                        </span>
                                        <small class="bot-row-meta">{{ $target['leverage'] ? $target['leverage'] . 'x' : '—' }} · {{ $target['investment_type'] ?: 'Investment type unavailable' }}
                                            @if($target['investment_type'] === 'Compounding' && $target['compounding_percentage'] !== null)
                                                ({{ number_format((float) $target['compounding_percentage'], 2) }}%)
                                            @endif
                                        </small>
                                    </div>
                                @endforeach
                            </div>
                        </td>
                        <td data-label="Performance">
                            <div class="bot-row-value {{ $pnlColor }} mb-1">
                                {{ $bot->cumulative_pnl > 0 ? '+' : '' }}{{ number_format($bot->cumulative_pnl, 2) }} <span class="small">USDT</span>
                            </div>
                            <div class="d-flex gap-2 small">
                                <span class="text-success fw-bold" data-bs-toggle="tooltip" data-bs-placement="top" title="Wins">{{ $bot->total_wins }}W</span>
                                <span class="text-danger fw-bold" data-bs-toggle="tooltip" data-bs-placement="top" title="Losses">{{ $bot->total_losses }}L</span>
                                <span class="text-muted" data-bs-toggle="tooltip" data-bs-placement="top" title="Recorded trades">{{ $bot->total_trades }}T</span>
                            </div>
                            @if($botOtherOutcomes > 0)
                                <small class="bot-list-outcome-note" title="Recorded trades with zero or unavailable realized P&amp;L, not counted as wins or losses.">
                                    {{ $botOtherOutcomes }} other {{ $botOtherOutcomes === 1 ? 'outcome' : 'outcomes' }}
                                </small>
                            @elseif($botOtherOutcomes < 0)
                                <small class="bot-list-outcome-note bot-list-outcome-alert">Outcome counts need review</small>
                            @endif
                        </td>
                        <td data-label="Status">
                            <div class="bot-status-stack">
                                <span class="bot-badge {{ $statusClass }} py-1 px-3 d-inline-block text-center">{{ $statusText }}</span>
                                @if(!empty($disabledSymbolExchangesByBot[$bot->id]))
                                    <span class="text-warning fw-semibold">Symbol disabled</span>
                                    <small class="bot-list-symbol-context">Entries blocked on {{ implode(', ', $disabledSymbolExchangesByBot[$bot->id]) }}.</small>
                                @elseif($symbolInfo && $symbolInfo->is_enabled)
                                    <span class="bot-status-ready">
                                        <i class="fas fa-check-circle me-1"></i>SYMBOL ENABLED
                                    </span>
                                    <small class="bot-list-symbol-context" title="Catalog status only; does not confirm exchange connectivity, target state or order readiness.">
                                        Catalog status · not trade readiness
                                    </small>
                                @endif
                            </div>
                        </td>
                        <td data-label="Actions" class="text-end">
                            <div class="bot-row-actions justify-content-end">
                                <a href="{{ route('user.bots.show', $bot) }}" class="btn btn-sm btn-primary px-3">Details</a>
                                <div class="dropdown d-inline-block">
                                    <button class="btn btn-sm btn-dark dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="More actions for {{ $bot->name }}">
                                        More
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg" style="min-width: 140px; z-index: 9999;">
                                        <li>
                                            @php
                                                $statusFormId = 'botStatusForm-' . $bot->id;
                                                $isPauseAction = (bool) $bot->status;
                                            @endphp
                                            <form
                                                id="{{ $statusFormId }}"
                                                action="{{ $isPauseAction ? route('user.bots.pause', $bot) : route('user.bots.resume', $bot) }}"
                                                method="POST"
                                                class="m-0" data-ajax-submit>
                                                @csrf
                                                @if ($isPauseAction)
                                                    <input type="hidden" name="pause_request_id" value="{{ $pauseRequestIds[(int) $bot->id] }}">
                                                @endif
                                                <button
                                                    type="button"
                                                    class="dropdown-item py-2"
                                                    style="color: var(--primaryColor, #8f37ff) !important;"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#botStatusConfirmModal"
                                                    data-bot-status-trigger="true"
                                                    data-form-id="{{ $statusFormId }}"
                                                    data-confirm-title="{{ $isPauseAction ? 'Pause Bot?' : 'Resume Bot?' }}"
                                                    data-confirm-text="{{ $isPauseAction ? 'Pause this bot now? Any open position will be closed first.' : 'Resume this bot now? TradingView alerts can be processed again as soon as activation checks finish.' }}"
                                                    data-confirm-button="{{ $isPauseAction ? 'Yes, Pause Bot' : 'Yes, Resume Bot' }}"
                                                    data-processing-text="Processing...">
                                                    <i class="fas {{ $isPauseAction ? 'fa-pause' : 'fa-play' }} me-2"></i>{{ $isPauseAction ? 'Pause Bot' : 'Resume Bot' }}
                                                </button>
                                            </form>
                                        </li>
                                        <li><a class="dropdown-item py-2" href="{{ route('user.bots.edit', $bot) }}" @if($bot->executionTargets->count() > 1) data-bs-toggle="modal" data-bs-target="#botMultiExchangeEditSafetyModal" data-multi-exchange-edit data-bot-name="{{ $bot->name }}" @endif><i class="fas fa-edit me-2 text-primary"></i>Edit Bot</a></li>
                                        <li>
                                            <a class="dropdown-item py-2" href="{{ route('user.bots.show', $bot) }}#webhook-setup"><i class="fas fa-link me-2 text-info"></i>Setup Guide</a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @if ($loop->last)
                                </tbody>
                            </table>
                        </div>
                    @endif
                @empty
                    <div class="bot-empty">
                        <span class="bot-empty-icon"><i class="fas fa-robot"></i></span>
                        <h6 class="bot-card-title mb-2">No bots yet</h6>
                        <p class="bot-muted mb-3">Create a bot, connect TradingView with the private webhook, and start sending trading alerts.</p>
                        @if (!$isImpersonatingSession)
                            <a href="{{ route('user.bots.create') }}" class="btn btn-primary">Create your first bot</a>
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($bots->hasPages())
                <div class="px-3 pb-3 bot-list-pagination">
                    {{ $bots->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection

@include('user.bots.partials.ui-styles')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/extra/css/bot-list-metrics.css') }}?v={{ filemtime(public_path('assets/extra/css/bot-list-metrics.css')) }}">
@endpush

@push('modals')
    <x-modal id="botStatusConfirmModal" theme="dark" footerAlign="end">
        <x-slot:header>
            <h5 class="modal-title text-white" data-bot-status-modal-title>Update Bot Status?</h5>
        </x-slot:header>

        <p class="bot-muted mb-0" data-bot-status-modal-body></p>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="" class="btn btn-primary btn-sm px-4" data-processing-submit data-processing-text="Processing...">
                Confirm
            </button>
        </x-slot:footer>
    </x-modal>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.bot-filter-bar .dropdown').forEach(function (dropdownEl) {
                const menuEl = dropdownEl.querySelector('.bot-filter-menu');

                if (!menuEl) {
                    return;
                }

                menuEl.addEventListener('click', function (event) {
                    event.stopPropagation();
                });

                dropdownEl.addEventListener('hide.bs.dropdown', function (event) {
                    const clickEvent = event.clickEvent || null;
                    const clickTarget = clickEvent && clickEvent.target ? clickEvent.target : null;

                    if (clickTarget && menuEl.contains(clickTarget)) {
                        event.preventDefault();
                    }
                });
            });

            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (tooltipTriggerEl) {
                new bootstrap.Tooltip(tooltipTriggerEl);
            });

            var statusModal = document.getElementById('botStatusConfirmModal');
            if (!statusModal) return;

            var titleEl = statusModal.querySelector('[data-bot-status-modal-title]');
            var bodyEl = statusModal.querySelector('[data-bot-status-modal-body]');
            var confirmButton = statusModal.querySelector('[data-processing-submit]');

            statusModal.addEventListener('show.bs.modal', function (event) {
                var trigger = event.relatedTarget;
                if (!trigger || !confirmButton) { event.preventDefault(); return; }

                var formId = trigger.getAttribute('data-form-id') || '';
                if (!formId) { event.preventDefault(); return; }

                if (titleEl) titleEl.textContent = trigger.getAttribute('data-confirm-title') || 'Update Bot Status?';
                if (bodyEl) bodyEl.textContent = trigger.getAttribute('data-confirm-text') || '';

                confirmButton.setAttribute('form', formId);
                confirmButton.dataset.processingText = trigger.getAttribute('data-processing-text') || 'Processing...';
                confirmButton.textContent = trigger.getAttribute('data-confirm-button') || 'Confirm';
            });
        });
    </script>
@endpush

@include('user.bots.partials.multi-exchange-edit-safety-modal')
