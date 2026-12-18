@php
    $scriptCardChartUrl = $script->script_access_state['additional_urls']['chart_url'] ?? null;
@endphp

{{-- Modern Script Card with Image Gallery Style --}}
<div class="card h-100 border-0 shadow-sm script-card-modern overflow-hidden">
    <div class="position-relative script-preview-container">
        <!-- Main Preview Image -->
        @if($script->preview_image)
        <a href="{{ $script->getUrl() }}">
            <img src="{{ $script->getPreviewImageUrl() }}" 
                 class="card-img-top script-main-preview" 
                 alt="{{ $script->name }}" 
                 style="height: 200px; object-fit: cover;">
        </a>
        @elseif($script->thumbnail)
        <a href="{{ $script->getUrl() }}">
            <img src="{{ $script->getThumbnailUrl() }}" 
                 class="card-img-top script-main-preview" 
                 alt="{{ $script->name }}" 
                 style="height: 200px; object-fit: cover;">
        </a>
        @else
        <div class="card-img-top script-main-preview" 
             style="height: 200px; background: #8b5cf6; display: flex; align-items: center; justify-content: center;">
            <i class="fas fa-chart-line text-white" style="font-size: 3rem; opacity: 0.8;"></i>
        </div>
        @endif
        
        <!-- Screenshot Thumbnails Overlay -->
        @if($script->hasScreenshots())
        <div class="script-screenshots-overlay">
            <div class="d-flex gap-2 p-3">
                @foreach(array_slice($script->getScreenshotUrls(), 0, 6) as $index => $screenshot)
                <div class="screenshot-thumb {{ $index >= 5 ? 'screenshot-more' : '' }}" 
                     style="width: 50px; height: 50px; border: 2px solid rgba(255,255,255,0.8); border-radius: 4px; overflow: hidden; background: #000; cursor: pointer;">
                    <img src="{{ $screenshot }}" 
                         alt="Screenshot {{ $index + 1 }}" 
                         style="width: 100%; height: 100%; object-fit: cover; opacity: 0.9;">
                    @if($index == 5 && count($script->getScreenshotUrls()) > 6)
                    <div class="screenshot-count-overlay">
                        +{{ count($script->getScreenshotUrls()) - 5 }}
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endif
        
        <!-- Status Badge -->
        <div class="position-absolute top-0 end-0 m-2">
            @if($script->isPaid())
            <span class="badge bg-success px-2 py-1" style="font-size: 0.75rem;">
                <i class="fas fa-star me-1"></i>Premium
            </span>
            @else
            <span class="badge bg-primary px-2 py-1" style="font-size: 0.75rem;">
                <i class="fas fa-gift me-1"></i>Free
            </span>
            @endif
        </div>
    </div>
    
    <!-- Card Body -->
    <div class="card-body d-flex flex-column" style="padding: 1.25rem;">
        <!-- Type and Category Badges -->
        <div class="mb-2 d-flex gap-2 flex-wrap">
            <span class="badge {{ $script->getTypeBadgeClass() }}" style="font-size: 0.75rem; font-weight: 600;">
                {{ $script->getTypeLabel() }}
            </span>
            @if($script->category && strtolower($script->category->name) !== 'general')
            <span class="badge bg-secondary" style="font-size: 0.75rem; font-weight: 600;">
                {{ $script->category->name }}
            </span>
            @endif
        </div>
        
        <!-- Plan Availability Indicator -->
        <div class="mb-2">
            <x-script-plan-indicator :script="$script" size="sm" :show-tooltip="true" />
        </div>
        
        <!-- Title -->
        <h6 class="card-title mb-2" style="font-weight: 700; line-height: 1.4; min-height: 2.8em;">
            <a href="{{ $script->getUrl() }}" class="text-decoration-none text-dark" style="color: inherit !important;">
                {{ Str::limit($script->name, 50) }}
            </a>
        </h6>
        
        <!-- Short Description -->
        @if($script->short_description)
        <p class="card-text text-muted mb-3" style="font-size: 0.85rem; line-height: 1.4; min-height: 2.8em;">
            {{ Str::limit($script->short_description, 80) }}
        </p>
        @endif
        
        <!-- Meta Info -->
        <div class="mt-auto pt-2 border-top" style="border-color: #e9ecef !important;">
            @if($script->instrument)
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-coins me-2" style="width: 16px; color: #8b5cf6;"></i>
                <span>{{ Str::limit($script->instrument, 30) }}</span>
            </div>
            @endif
            
            @if($script->timeframe)
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-clock me-2" style="width: 16px; color: #17a2b8;"></i>
                <span>{{ $script->timeframe }}</span>
            </div>
            @endif
            
            @if($script->coins && count($script->getCoinsList()) > 0)
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-coins me-2" style="width: 16px; color: #ffc107;"></i>
                <span title="{{ implode(', ', $script->getCoinsList()) }}">
                    {{ implode(', ', array_slice($script->getCoinsList(), 0, 2)) }}{{ count($script->getCoinsList()) > 2 ? '...' : '' }}
                </span>
            </div>
            @endif
            
            <!-- Performance Metrics -->
            @php
                $hasMetrics = $script->total_trades !== null || 
                             $script->win_rate !== null || 
                             $script->profit_factor !== null ||
                             $script->overall_profit !== null ||
                             $script->average_profit !== null ||
                             $script->wins !== null ||
                             $script->losses !== null ||
                             $script->average_trade_duration !== null ||
                             $script->highest_holding_position !== null;
            @endphp
            
            @if($hasMetrics)
                <div class="mt-3 pt-2 border-top" style="border-color: #e9ecef !important;">
                    <div class="performance-metrics-compact">
                        @if($script->overall_profit !== null)
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Overall Profit:</span>
                                <span class="fw-bold" style="color: #a78bfa;">{{ number_format($script->overall_profit, 2) }} USDT</span>
                            </div>
                        @endif
                        
                        @if($script->win_rate !== null)
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Win Rate:</span>
                                <span class="fw-bold text-success">{{ number_format($script->win_rate, 2) }}%</span>
                            </div>
                        @endif
                        
                        @if($script->total_trades !== null)
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Total Trades:</span>
                                <span class="fw-bold">{{ number_format($script->total_trades) }}</span>
                            </div>
                        @endif
                        
                        @if($script->profit_factor !== null)
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Profit Factor:</span>
                                <span class="fw-bold text-success">{{ number_format($script->profit_factor, 2) }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
            

        </div>
    </div>
    
    <!-- Card Footer -->
    <div class="card-footer bg-white border-top" style="padding: 0.75rem 1.25rem; border-color: #e9ecef !important;">
        <div class="d-flex justify-content-between align-items-center gap-2">
            @if($scriptCardChartUrl)
            <a href="{{ $scriptCardChartUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary ldp-btn-gradient flex-grow-1" style="font-size: 0.85rem; padding: 0.4rem 0.8rem;" onclick="event.stopPropagation();">
                <i class="fas fa-chart-line me-1"></i>{{ lang('chart', 'general') }}
            </a>
            @endif
            <a href="{{ $script->getUrl() }}" class="btn btn-sm btn-primary ldp-btn-gradient flex-grow-1" style="font-size: 0.85rem; padding: 0.4rem 0.8rem;" onclick="event.stopPropagation();">
                <i class="fas fa-eye me-1"></i>View
            </a>
        </div>
    </div>
</div>
