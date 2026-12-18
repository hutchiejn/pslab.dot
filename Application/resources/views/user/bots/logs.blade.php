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
@endphp

@section('title', $bot->name . ' Logs')
@section('back', route('user.bots.show', $bot))

@section('content')
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-stream"></i> {{ $bot->symbol }} <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i> Bot Activity</span>
                <h5 class="mb-2">{{ $bot->name }} Logs</h5>
                <p class="mb-0">Review every trade and alert log with filtering and pagination.</p>
            </div>
            <div class="bot-card-actions">
                <span class="bot-badge {{ $statusClass }}">{{ $statusLabel }}</span>
                <a href="{{ route('user.bots.show', $bot) }}" class="btn btn-light btn-sm">Back To Bot Detail</a>
            </div>
        </div>

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Activity Logs</h6>
                    <p class="bot-panel-subtitle mb-0">Consolidated trade, alert, and bot status timeline.</p>
                </div>
                <form method="GET" class="bot-log-filter-form">
                    <label for="logFilterSelect" class="bot-row-meta bot-log-filter-label mb-0">Filter</label>
                    <select id="logFilterSelect" name="log_filter" class="form-select form-select-sm bot-log-filter-select" onchange="this.form.submit()">
                        <option value="all" {{ ($logFilter ?? 'all') === 'all' ? 'selected' : '' }}>All</option>
                        <option value="trade" {{ ($logFilter ?? 'all') === 'trade' ? 'selected' : '' }}>Trade</option>
                        <option value="alert" {{ ($logFilter ?? 'all') === 'alert' ? 'selected' : '' }}>Alert</option>
                        <option value="status" {{ ($logFilter ?? 'all') === 'status' ? 'selected' : '' }}>Bot</option>
                    </select>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table bot-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Category</th>
                            <th>Event</th>
                            <th>Result</th>
                            <th>Description</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($activityLogs as $activity)
                            @php
                                 $detailContext = $activity->detail_context ?? [];
                                 $isAlertActivity = $activity->type === 'alert';
                                 $isStatusActivity = $activity->type === 'status';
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
                                    @if($activity->executionTarget?->exchangeApiKey)
                                        <div class="bot-row-meta">{{ $activity->executionTarget->exchangeApiKey->exchange?->displayLabel() ?? 'Exchange' }} — {{ $activity->executionTarget->exchangeApiKey->name }}</div>
                                    @endif
                                    @if(($detailContext['close_reason'] ?? null) === 'take_profit')
                                        <span class="bot-badge bot-badge-active ms-2" style="font-size: 10px;">TP</span>
                                    @elseif(($detailContext['close_reason'] ?? null) === 'stop_loss')
                                        <span class="bot-badge bot-badge-error ms-2" style="font-size: 10px;">SL</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="{{ $resultTone }}">{{ $resultLabel }}</span>
                                    @foreach ($resultContext['amounts'] ?? [] as $label => $amount)
                                        <small class="d-block bot-muted">{{ $label }} · {{ $amount }}</small>
                                    @endforeach
                                </td>
                                <td class="bot-table-message bot-muted">{{ $activity->description ?: '--' }}</td>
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
                                <td colspan="6">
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
            @if ($activityLogs->hasPages())
                <div class="p-3 border-top border-secondary">
                    {{ $activityLogs->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection

@push('modals')
    <x-modal id="detailsModal" theme="dark" size="lg" bodyClass="p-0" footerAlign="end">
        <x-slot:header>
            <h5 id="detailsModalTitle" class="modal-title text-white">Details</h5>
        </x-slot:header>

        <div id="resolvedSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="bot-panel-title mb-0" style="font-size: 0.9rem; font-weight: 600;">Interpretation</h6>
                <span class="badge bot-log-system-badge px-2" style="font-size: 10px;">SYSTEM RESOLVED</span>
            </div>
            <div id="resolvedGrid" class="row g-3"></div>
        </div>
        <div id="messageSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <h6 class="bot-panel-title mb-2" style="font-size: 0.9rem; font-weight: 600;">Reason</h6>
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
@endpush

@push('scripts')
    @vite('resources/js/bot-show.js')
@endpush

@include('user.bots.partials.ui-styles')
@include('user.bots.partials.copy-script')
