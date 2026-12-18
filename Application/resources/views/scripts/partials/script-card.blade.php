@php
    $scriptCardChartUrl = $script->script_access_state['additional_urls']['chart_url'] ?? null;
@endphp

<div class="trading-strategy-card" data-strategy-id="{{ $script->id }}">
    <!-- Chart Preview -->
    <div class="strategy-chart-preview">
        @if($script->preview_image)
            <img src="{{ $script->getPreviewImageUrl() }}" alt="{{ $script->name }}" class="chart-image">
        @elseif($script->thumbnail)
            <img src="{{ $script->getThumbnailUrl() }}" alt="{{ $script->name }}" class="chart-image">
        @else
            <div class="chart-placeholder">
                <i class="fas fa-chart-line"></i>
                <span>Chart Preview</span>
            </div>
        @endif
    </div>
    
    <!-- Strategy Info -->
    <div class="strategy-info">
        <h3 class="strategy-title">
            {{-- Direct link to script page --}}
            <a href="{{ $script->getUrl() }}" class="strategy-title-link">
                {{ $script->name }}
            </a>
        </h3>
        
        <!-- Market Badge -->
        @if($script->market)
        <div class="mb-2">
            <span class="badge {{ $script->getMarketBadgeClass() }}">
                {{ $script->market->name }}
            </span>
        </div>
        @endif
        
        <!-- Enhanced Instrument & Timeframe -->
        <div class="strategy-details">
            @if($script->instrument || $script->timeframe)
                <div class="detail-item enhanced">
                    @if($script->instrument)
                        <div class="detail-section">
                            <i class="fas fa-chart-bar"></i>
                            <span class="detail-label">INSTRUMENT:</span>
                            <span class="detail-value-enhanced">{{ $script->instrument }}</span>
                        </div>
                    @endif
                    @if($script->timeframe)
                        <div class="detail-section">
                            <i class="fas fa-clock"></i>
                            <span class="detail-label">TIMEFRAME:</span>
                            <span class="detail-value-enhanced">{{ $script->timeframe }}</span>
                        </div>
                    @endif
                </div>
            @endif
            
            <!-- Plan Availability Indicator -->
            <div class="plan-availability-section mt-2">
                <x-script-plan-indicator :script="$script" size="sm" :show-tooltip="true" />
            </div>
        </div>
        
        <!-- Performance Metrics -->
        @php
            // Check if script has calculated metrics
            $hasMetrics = $script->total_trades !== null || 
                         $script->win_rate !== null || 
                         $script->profit_factor !== null ||
                         $script->overall_profit !== null ||
                         $script->average_profit !== null ||
                         $script->wins !== null ||
                         $script->losses !== null ||
                         $script->average_trade_duration !== null ||
                         $script->highest_holding_position !== null ||
                         $script->order_size !== null ||
                         $script->leverage !== null;
        @endphp
        
        @if($hasMetrics)
            <div class="performance-metrics">
                <!-- Row 1: Order Size & Leverage -->
                @if($script->order_size !== null || $script->leverage !== null)
                    <div class="metrics-row">
                        @if($script->order_size !== null)
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Order Size</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet">{{ number_format($script->order_size, 2) }}</span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->leverage !== null)
                            <div class="metric-card" data-tone="warn">
                                <div class="metric-card-content">
                                    <div class="metric-label">Leverage</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-warn">{{ $script->leverage }}</span>
                                        <span class="metric-unit">x</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
                
                <!-- Row 2: Overall Profit & Avg Profit/Month -->
                @if($script->overall_profit !== null || $script->average_profit !== null)
                    <div class="metrics-row">
                        @if($script->overall_profit !== null)
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Overall Profit</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet">{{ number_format($script->overall_profit, 2) }}</span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->average_profit !== null)
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Avg. Profit/Month</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet">{{ number_format($script->average_profit, 2) }}</span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
                
                <!-- Row 3: Total Trades & Win Rate -->
                @if($script->total_trades !== null || $script->win_rate !== null)
                    <div class="metrics-row">
                        @if($script->total_trades !== null)
                            <div class="metric-card" data-tone="info">
                                <div class="metric-card-content">
                                    <div class="metric-label">Total Trades</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-info">{{ number_format($script->total_trades) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->win_rate !== null)
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Win Rate</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good">{{ number_format($script->win_rate, 2) }}</span>
                                        <span class="metric-unit">%</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
                
                <!-- Row 4: Wins & Losses -->
                @if($script->wins !== null || $script->losses !== null)
                    <div class="metrics-row">
                        @if($script->wins !== null)
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Wins</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good">{{ number_format($script->wins) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->losses !== null)
                            <div class="metric-card" data-tone="bad">
                                <div class="metric-card-content">
                                    <div class="metric-label">Losses</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-bad">{{ number_format($script->losses) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
                
                <!-- Row 5: Avg Trade Duration & Highest Holding Position -->
                @if($script->average_trade_duration !== null || $script->highest_holding_position !== null)
                    <div class="metrics-row">
                        @if($script->average_trade_duration !== null)
                            <div class="metric-card" data-tone="info">
                                <div class="metric-card-content">
                                    <div class="metric-label">Avg Trade Duration</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-info">{{ number_format($script->average_trade_duration, 2) }}</span>
                                        <span class="metric-unit">{{ $script->average_trade_duration == 1 ? 'DAY' : 'DAYS' }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->highest_holding_position !== null)
                            <div class="metric-card" data-tone="warn">
                                <div class="metric-card-content">
                                    <div class="metric-label">Highest Holding Position</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-warn">{{ number_format($script->highest_holding_position, 2) }}</span>
                                        <span class="metric-unit">{{ $script->highest_holding_position == 1 ? 'DAY' : 'DAYS' }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
                
                <!-- Row 6: Profit Factor & Max Drawdown -->
                @if($script->profit_factor !== null || $script->max_drawdown_percent !== null)
                    <div class="metrics-row">
                        @if($script->profit_factor !== null)
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Profit Factor</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good">{{ number_format($script->profit_factor, 2) }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        
                        @if($script->max_drawdown_percent !== null)
                            <div class="metric-card" data-tone="bad">
                                <div class="metric-card-content">
                                    <div class="metric-label">Max Drawdown</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-bad">{{ number_format($script->max_drawdown_percent, 2) }}</span>
                                        <span class="metric-unit">%</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endif
        
        <!-- Backtesting Info -->
        @if($script->backtesting_info)
        <div class="strategy-disclaimer">
            <i class="fas fa-info-circle"></i>
            <span>{{ $script->backtesting_info }}</span>
        </div>
        @endif
        
        <!-- Action Buttons -->
        <div class="strategy-actions">
            <div class="button-group">
                @if($scriptCardChartUrl)
                    <a href="{{ $scriptCardChartUrl }}" target="_blank" rel="noopener noreferrer" class="btn ldp-btn-gradient btn-md">
                        <i class="fas fa-chart-line"></i>
                        View Chart
                    </a>
                @endif
                {{-- Direct link to script page --}}
                <a href="{{ $script->getUrl() }}" class="btn ldp-btn-gradient btn-md">
                    View details
                </a>
            </div>
        </div>
    </div>
</div>
