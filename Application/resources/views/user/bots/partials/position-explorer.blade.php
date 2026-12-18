{{-- Read-only, server-filtered positions fragment. Shared by full page and AJAX. --}}
<div data-bot-positions-fragment>
                                <section class="bot-position-workspace" data-bot-position-workspace aria-label="Positions explorer">
                                    <div class="bot-position-overview" aria-label="Position counts across all pages for the selected exchange scope">
                                        <div class="bot-position-overview-stat">
                                            <span class="bot-position-overview-label"><i class="fas fa-circle-dot" aria-hidden="true"></i> Open positions</span>
                                            <strong data-bot-positions-count="open">{{ $positionCounts['open'] }}</strong>
                                        </div>
                                        <div class="bot-position-overview-stat">
                                            <span class="bot-position-overview-label"><i class="fas fa-clock" aria-hidden="true"></i> Pending sync</span>
                                            <strong data-bot-positions-count="pending">{{ $positionCounts['pending'] }}</strong>
                                        </div>
                                        <div class="bot-position-overview-stat">
                                            <span class="bot-position-overview-label"><i class="fas fa-check-circle" aria-hidden="true"></i> History</span>
                                            <strong data-bot-positions-count="history">{{ $positionCounts['history'] }}</strong>
                                        </div>
                                    </div>
                                    <div class="bot-position-toolbar">
                                        <div class="bot-position-state-tabs" role="group" aria-label="Filter positions by status">
                                            <a href="{{ request()->fullUrlWithQuery(['position_view' => 'open', 'positions_page' => 1]) }}" class="bot-position-state-tab text-decoration-none d-inline-flex align-items-center justify-content-center {{ $positionView === 'open' ? 'is-active' : '' }}" data-bot-positions-view="open" aria-pressed="{{ $positionView === 'open' ? 'true' : 'false' }}">Open <span>{{ $positionCounts['open'] }}</span></a>
                                            <a href="{{ request()->fullUrlWithQuery(['position_view' => 'pending', 'positions_page' => 1]) }}" class="bot-position-state-tab text-decoration-none d-inline-flex align-items-center justify-content-center {{ $positionView === 'pending' ? 'is-active' : '' }}" data-bot-positions-view="pending" aria-pressed="{{ $positionView === 'pending' ? 'true' : 'false' }}">Pending <span>{{ $positionCounts['pending'] }}</span></a>
                                            <a href="{{ request()->fullUrlWithQuery(['position_view' => 'history', 'positions_page' => 1]) }}" class="bot-position-state-tab text-decoration-none d-inline-flex align-items-center justify-content-center {{ $positionView === 'history' ? 'is-active' : '' }}" data-bot-positions-view="history" aria-pressed="{{ $positionView === 'history' ? 'true' : 'false' }}">History <span>{{ $positionCounts['history'] }}</span></a>
                                        </div>
                                        <form method="GET" action="{{ route('user.bots.show', $bot) }}" class="bot-position-exchange-picker">
                                            <input type="hidden" name="position_view" value="{{ $positionView }}">
                                            <label for="botPositionExchangeFilter">Exchange</label>
                                            <select id="botPositionExchangeFilter" name="position_exchange" class="form-select form-select-sm" data-bot-positions-exchange>
                                                <option value="all" @selected($positionExchange === 'all')>All exchanges</option>
                                                @foreach ($executionTargets as $target)
                                                    <option value="{{ $target->id }}" @selected($positionExchange === (string) $target->id)>{{ $target->exchangeApiKey?->exchange?->displayLabel() ?? 'Exchange' }} — {{ $target->exchangeApiKey?->name ?? 'Account' }}</option>
                                                @endforeach
                                            </select>
                                            <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Apply</button></noscript>
                                        </form>
                                    </div>
                                    <div class="bot-position-history-context" id="botPositionHistoryHelp" aria-live="polite">
                                        <span data-bot-positions-visible>Showing {{ $positions->count() }} of {{ $positions->total() }} {{ $positionView }} position{{ $positions->total() === 1 ? '' : 's' }}</span>
                                        <span>{{ array_sum($positionCounts) }} total recorded positions across all pages {{ $positionExchange === 'all' ? '(all exchanges)' : '(selected exchange)' }} · Filters apply before pagination</span>
                                    </div>
                                    <div class="table-responsive bot-detail-table-scroll bot-position-list-scroll" role="region" tabindex="0" aria-label="Filtered bot positions" aria-describedby="botPositionHistoryHelp">
                                        <table class="table bot-table bot-position-table align-middle mb-0" data-bot-position-snapshot-url="{{ route('user.bots.snapshot', $bot) }}">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Exchange / Side</th>
                                                    <th scope="col">Position</th>
                                                    <th scope="col">SL / TP</th>
                                                    <th scope="col">P&amp;L (USDT)</th>
                                                    <th scope="col">Status</th>
                                                    <th scope="col"><span class="visually-hidden">Position details</span></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($positions as $position)
                                                    @php
                                                        $isPendingExchangeSync = $position->close_status === \App\Models\BotPosition::CLOSE_STATUS_PENDING_SYNC;
                                                        $isCloseSyncFailed = $position->close_status === \App\Models\BotPosition::CLOSE_STATUS_SYNC_FAILED;
                                                        $isUnfinalizedManualClose = $position->close_source === \App\Models\BotPosition::CLOSE_SOURCE_MANUAL_UI
                                                            && is_null($position->close_status) && is_null($position->price_exit);
                                                        $isPendingPosition = $isPendingExchangeSync || $isCloseSyncFailed || $isUnfinalizedManualClose;
                                                        $isClosed = !$isUnfinalizedManualClose && (!is_null($position->price_exit) || !is_null($position->close_source));
                                                        $positionCategory = $isPendingPosition ? 'pending' : ($isClosed ? 'history' : 'open');
                                                        $isExchangeReconciled = in_array($position->close_source, ['exchange_auto_closed', 'exchange_liquidated'], true) && is_null($position->price_exit);
                                                        $protection = $positionProtection[$position->id] ?? ['status' => 'not_recorded', 'historical' => true, 'stop_loss' => null, 'take_profit' => null, 'source' => null];
                                                        $hasPositionProtection = ($protection['status'] ?? '') === 'configured';
                                                        $slLeg = $protection['stop_loss'] ?? null;
                                                        $tpLeg = $protection['take_profit'] ?? null;
                                                        $historicalProtection = (bool) ($protection['historical'] ?? false);
                                                        $formatProtectionPrice = fn ($price) => is_numeric($price) && (float) $price > 0
                                                            ? rtrim(rtrim(number_format((float) $price, 8, '.', ','), '0'), '.') . ' USDT' : 'Not available';
                                                        $positionPnlInfo = $positionUnrealizedPnl[$position->id] ?? null;
                                                        $positionPnlAvailable = in_array($positionPnlInfo['status'] ?? '', ['live', 'estimated'], true);
                                                        $openPositionPnl = $positionPnlAvailable ? (float) $positionPnlInfo['pnl'] : null;
                                                        $openPositionPnlTone = $openPositionPnl > 0 ? 'text-success' : ($openPositionPnl < 0 ? 'text-danger' : 'bot-muted');
                                                        $positionDirectionClass = strtolower((string) $position->type) === 'short' ? 'bot-direction-short' : 'bot-direction-long';
                                                        $closeLabel = $isPendingExchangeSync ? 'Awaiting exchange sync'
                                                            : ($isCloseSyncFailed ? 'Exchange sync failed'
                                                                : ($isUnfinalizedManualClose ? 'Manual close requested'
                                                                    : match ($position->close_source) {
                                                                        'manual_ui' => 'Manual close',
                                                                        'exchange_auto_closed' => 'Exchange auto-closed',
                                                                        'exchange_liquidated' => 'Exchange liquidated',
                                                                        'bot_signal' => 'Bot closed',
                                                                        default => $isClosed ? 'Closed' : 'Open',
                                                                    }));
                                                        $positionTarget = $position->executionTarget;
                                                        $positionAccount = $position->marketContext($bot)?->exchangeApiKey;
                                                        $configuredMargin = $positionTarget && !$isSpotBot && (float) $positionTarget->leverage > 0
                                                            ? (float) $positionTarget->order_size / (float) $positionTarget->leverage
                                                            : null;
                                                        $showClosedBreakdown = $isClosed && !$isPendingPosition && !$isExchangeReconciled
                                                            && (!is_null($position->closed_pnl) || !is_null($position->close_fee_amount));
                                                        $formatClosedMoney = fn ($amount) => is_null($amount) ? '—' : (($amount > 0 ? '+' : '') . number_format($amount, 2) . ' USDT');
                                                    @endphp
                                                    <tr data-bot-position-id="{{ $position->id }}" data-bot-position-state="{{ $positionCategory }}" data-bot-position-exchange="{{ $position->bot_execution_target_id ?? 0 }}">
                                                        <td class="bot-position-type-cell" data-bot-mobile-label="Exchange / Side">
                                                            <div class="bot-position-exchange-name">{{ $positionAccount?->exchange?->displayLabel() ?? 'Exchange' }}</div>
                                                            <div class="bot-row-meta">{{ $positionAccount?->name ?? 'Unassigned account' }}</div>
                                                            <span class="bot-direction-badge {{ $positionDirectionClass }}">{{ ucfirst($position->type) }}</span>
                                                        </td>
                                                        <td class="bot-position-price-cell" data-bot-mobile-label="Position">
                                                            <div class="bot-row-meta">{{ $position->recordedExecutionSymbol() ?? $bot->symbol }}</div>
                                                            <div class="bot-position-primary-number">{{ rtrim(rtrim(number_format($position->contracts, 8, '.', ''), '0'), '.') }} <span class="bot-row-meta">{{ $isSpotBot ? 'units' : 'contracts' }}</span></div>
                                                            <div class="bot-row-meta">Entry {{ rtrim(rtrim(number_format($position->price_entry, 6, '.', ''), '0'), '.') }}</div>
                                                        </td>
                                                        <td class="bot-position-protection-cell" data-bot-mobile-label="SL / TP" data-bot-position-protection>
                                                            @if($hasPositionProtection)
                                                                <div class="bot-protection-chips" aria-label="Saved SL TP settings">
                                                                    @if($slLeg)
                                                                        <span class="bot-protection-chip bot-protection-chip--sl" title="Stop-loss configured; monitoring not independently verified">SL {{ $slLeg['label'] }}</span>
                                                                    @else
                                                                        <span class="bot-protection-chip bot-protection-chip--off">SL —</span>
                                                                    @endif
                                                                    @if($tpLeg)
                                                                        <span class="bot-protection-chip bot-protection-chip--tp" title="Take-profit configured; monitoring not independently verified">TP {{ $tpLeg['label'] }}</span>
                                                                    @else
                                                                        <span class="bot-protection-chip bot-protection-chip--off">TP —</span>
                                                                    @endif
                                                                </div>
                                                                <div class="bot-row-meta bot-protection-hint">{{ $historicalProtection ? 'Historical settings' : 'Configured · monitoring unverified' }}</div>
                                                            @else
                                                                <span class="bot-protection-none">{{ ($protection['status'] ?? '') === 'not_recorded' ? 'Not recorded' : 'Not configured' }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="bot-position-pnl-cell" data-bot-mobile-label="P&amp;L (USDT)">
                                                            @if($positionCategory === 'open')
                                                                <div class="bot-position-pnl-value {{ $openPositionPnlTone }}" data-bot-position-pnl aria-live="off">
                                                                    @if($positionPnlAvailable)
                                                                        {{ $openPositionPnl > 0 ? '+' : '' }}{{ number_format($openPositionPnl, $openPositionPnl != 0 && abs($openPositionPnl) < 0.0001 ? 6 : ($openPositionPnl != 0 && abs($openPositionPnl) < 1 ? 4 : 2)) }} USDT
                                                                    @else
                                                                        —
                                                                    @endif
                                                                </div>
                                                                <div class="bot-row-meta bot-position-pnl-source" data-bot-position-pnl-meta>
                                                                    {{ $positionPnlInfo['message'] ?? 'Exchange P&amp;L unavailable' }}
                                                                    @if($positionPnlAvailable && !empty($positionPnlInfo['calculated_at']))
                                                                        <div>Updated {{ $formatBotDate($positionPnlInfo['calculated_at']) }}</div>
                                                                    @endif
                                                                </div>
                                                            @elseif($positionCategory === 'pending')
                                                                <div class="bot-position-pnl-value bot-muted">—</div>
                                                                <div class="bot-row-meta">Final P&amp;L not yet verified</div>
                                                            @elseif($isExchangeReconciled)
                                                                <div class="bot-position-pnl-value bot-muted">—</div>
                                                                <div class="bot-row-meta">Exchange P&amp;L unavailable</div>
                                                            @else
                                                                <div class="bot-position-pnl-value {{ $position->pnl > 0 ? 'text-success' : ($position->pnl < 0 ? 'text-danger' : 'bot-muted') }}">{{ $position->pnl > 0 ? '+' : '' }}{{ number_format($position->pnl, 2) }} USDT</div>
                                                                <div class="bot-row-meta">Recorded realized P&amp;L</div>
                                                            @endif
                                                        </td>
                                                        <td class="bot-position-status-cell" data-bot-mobile-label="Status">
                                                            <span class="bot-position-state-badge bot-position-state-badge--{{ $positionCategory }}" data-bot-position-status>{{ $closeLabel }}</span>
                                                            <div class="bot-row-meta bot-position-date-compact">Opened {{ $formatBotDate($position->created_at) }}</div>
                                                        </td>
                                                        <td class="bot-position-actions-cell" data-bot-mobile-label="Details">
                                                            <button type="button" class="bot-position-details-toggle" data-bot-position-detail-toggle aria-controls="bot-position-detail-{{ $position->id }}" aria-expanded="false">
                                                                <span>Details</span><i class="fas fa-chevron-down" aria-hidden="true"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                    <tr id="bot-position-detail-{{ $position->id }}" class="bot-trading-details-row bot-position-details-row d-none" data-bot-position-details="{{ $position->id }}" hidden>
                                                        <td colspan="6">
                                                            {{-- The main table already contains quantity and entry price. Keep the expanded pane to extra details. --}}
                                                            <div class="bot-position-detail-grid bot-position-detail-grid--compact" aria-label="Additional position information">
                                                                <div><span>Position ID</span><strong>#{{ $position->id }}</strong></div>
                                                                <div><span>Execution target</span><strong>#{{ $position->bot_execution_target_id ?? '—' }}</strong></div>
                                                                <div><span>Opened</span><strong>{{ $formatBotDate($position->created_at) }}</strong></div>
                                                                @if(!is_null($configuredMargin))
                                                                    <div><span>Initial margin</span><strong>{{ number_format($configuredMargin, 2) }} USDT</strong></div>
                                                                @endif
                                                                @if(!$isSpotBot && $positionTarget)
                                                                    <div><span>Leverage</span><strong>{{ (int) $positionTarget->leverage }}x</strong></div>
                                                                @endif
                                                                @if($isClosed)
                                                                    <div><span>Closed / updated</span><strong>{{ $formatBotDate($position->updated_at) }}</strong></div>
                                                                    <div><span>Exit price</span><strong>{{ is_null($position->price_exit) ? 'Unavailable / pending' : rtrim(rtrim(number_format($position->price_exit, 6, '.', ''), '0'), '.') }}</strong></div>
                                                                @endif
                                                            </div>
                                                            <section class="bot-position-protection-details bot-position-protection-details--compact" aria-label="Position #{{ $position->id }} SL TP details" data-bot-position-protection-details>
                                                                <div class="bot-protection-compact-line">
                                                                    <strong class="bot-protection-compact-title"><i class="fas fa-shield-halved" aria-hidden="true"></i> SL / TP</strong>
                                                                    @if($hasPositionProtection)
                                                                        <span class="bot-protection-compact-leg {{ $slLeg ? 'bot-protection-compact-leg--sl' : 'bot-protection-compact-leg--off' }}">
                                                                            <span>SL <strong>{{ $slLeg['label'] ?? '—' }}</strong></span>
                                                                            @if($slLeg)
                                                                                <small>Calculated trigger: {{ $formatProtectionPrice($slLeg['trigger_price'] ?? null) }}</small>
                                                                            @endif
                                                                        </span>
                                                                        <span class="bot-protection-compact-leg {{ $tpLeg ? 'bot-protection-compact-leg--tp' : 'bot-protection-compact-leg--off' }}">
                                                                            <span>TP <strong>{{ $tpLeg['label'] ?? '—' }}</strong></span>
                                                                            @if($tpLeg)
                                                                                <small>Calculated trigger: {{ $formatProtectionPrice($tpLeg['trigger_price'] ?? null) }}</small>
                                                                            @endif
                                                                        </span>
                                                                        <span class="bot-protection-compact-source">{{ $historicalProtection ? 'Historical settings' : 'Saved configuration' }} · {{ $protection['source'] }}</span>
                                                                    @else
                                                                        <span class="bot-protection-compact-source">{{ ($protection['status'] ?? '') === 'not_recorded' ? 'Not recorded — no position-specific snapshot; bot settings are not retroactive.' : 'Not configured for this position.' }}</span>
                                                                    @endif
                                                                </div>
                                                                @if($hasPositionProtection)
                                                                    <p class="bot-protection-compact-note mb-0">{{ $historicalProtection ? 'Saved historical settings, not current protection.' : 'Configured only · monitoring unverified; not proof of an exchange-side SL/TP order.' }}</p>
                                                                @endif
                                                            </section>
                                                            @if($showClosedBreakdown)
                                                                <div class="bot-position-detail-grid bot-position-detail-grid--compact bot-position-closed-breakdown" aria-label="Recorded close accounting">
                                                                    <div><span>Closed P&amp;L</span><strong>{{ $formatClosedMoney($position->closed_pnl) }}</strong></div>
                                                                    <div><span>Trading fee</span><strong>{{ $formatClosedMoney(is_null($position->close_fee_amount) ? null : -abs($position->close_fee_amount)) }}</strong></div>
                                                                    <div><span>Funding</span><strong>{{ $formatClosedMoney(data_get($position->closing_data, 'funding_fee_total')) }}</strong></div>
                                                                    <div><span>Realized P&amp;L</span><strong>{{ $formatClosedMoney($position->pnl) }}</strong></div>
                                                                </div>
                                                            @endif
                                                            @if($isCloseSyncFailed && $position->close_sync_error)
                                                                <div class="bot-position-sync-error mt-2">Reconciliation detail: {{ $position->close_sync_error }}</div>
                                                            @elseif($isPendingExchangeSync)
                                                                <div class="bot-position-sync-note mt-2">The exchange close was submitted; final P&amp;L is still awaiting reconciliation.</div>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr data-bot-position-no-records>
                                                        <td colspan="6"><div class="bot-empty"><span class="bot-empty-icon"><i class="fas fa-chart-pie"></i></span><h6 class="bot-card-title mb-2">No matching {{ $positionView }} positions</h6><p class="bot-muted mb-0">{{ $positionExchange === 'all' ? 'There are no positions in this status.' : 'Try another exchange or status.' }}</p></div></td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    @if($positions->count() > 0)
                                        <div class="bot-position-filter-empty d-none" data-bot-positions-empty role="status">
                                            <i class="fas fa-filter" aria-hidden="true"></i>
                                            <strong>No matching positions</strong>
                                            <span>Try another status or exchange.</span>
                                        </div>
                                    @endif
                                </section>
                                @if ($positions->hasPages())
                                    <div class="p-3 border-top border-secondary" data-bot-positions-pagination>
                                        {{ $positions->links() }}
                                    </div>
                                @endif

</div>
