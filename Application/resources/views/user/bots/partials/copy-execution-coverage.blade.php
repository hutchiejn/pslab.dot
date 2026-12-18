{{-- Latest persisted completed copy signal only; no live balance assumption. --}}
@if (!empty($coverage) && ($coverage['target_count'] ?? 0) > 0)
    @php
        $coverageStatus = $coverage['completion_status'] ?? 'unknown';
        $coverageClass = $coverageStatus === 'complete' ? 'bot-badge-active' : ($coverageStatus === 'partial' ? 'bot-badge-paused' : 'bot-badge-error');
    @endphp
    <div class="p-3 rounded-3 border border-secondary-subtle mt-2" data-copy-execution-coverage>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <strong class="bot-row-value">Last copied signal</strong>
            <span class="bot-badge {{ $coverageClass }}">{{ ucfirst($coverageStatus) }}</span>
            <strong class="bot-row-value">{{ $coverage['successful_target_count'] }}/{{ $coverage['target_count'] }} succeeded</strong>
        </div>
        <div class="bot-row-meta mb-2">
            {{ strtoupper(str_replace('_', ' ', $coverage['action'] ?? '')) }}
            @if(!empty($coverage['symbol'])) · {{ $coverage['symbol'] }} @endif
            @if(!empty($coverage['created_at'])) · {{ $coverage['created_at']->format('Y-m-d H:i') }} @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            @foreach(($coverage['targets'] ?? []) as $target)
                @php
                    $targetStatus = $target['status'] ?? 'failed';
                    $targetClass = $targetStatus === 'success' ? 'bot-badge-active' : ($targetStatus === 'pending' ? 'bot-badge-draft' : 'bot-badge-paused');
                    $targetLabel = match ($targetStatus) {
                        'success' => 'Executed',
                        'skipped_insufficient_balance' => 'Skipped: Insufficient funds',
                        'skipped_missed_entry' => 'Skipped: Missed entry',
                        'ignored' => 'Ignored',
                        'pending' => 'Pending',
                        default => 'Unsuccessful',
                    };
                @endphp
                <span class="bot-badge {{ $targetClass }}" title="Execution target #{{ $target['target_id'] ?? '?' }}">
                    {{ $target['label'] ?? 'Unknown exchange' }}: {{ $targetLabel }}
                </span>
            @endforeach
        </div>
        @if(!empty($coverage['has_funds_skip']))
            <p class="bot-muted small mt-2 mb-0">
                <i class="fas fa-exclamation-triangle text-warning me-1" aria-hidden="true"></i>
                One or more accounts lacked sufficient balance or margin for this signal.
                The skipped order will not replay automatically after a deposit. Check funds before the next signal;
                any previously opened positions remain separate.
            </p>
        @endif
        <div class="bot-row-meta mt-2">Historical result, not a live account balance or a guarantee for the next order.</div>
    </div>
@endif
