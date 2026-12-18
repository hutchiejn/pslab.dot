@php
    $compact = $compact ?? false;
    $title = $title ?? 'Approval timeline';
@endphp

@if(!empty($timeline) && !empty($timeline['steps']))
    @php
        $wrapperClass = $compact ? 'ldp-soft' : 'card-v';
        $wrapperSpacing = $compact ? 'mt-3' : 'mb-3';
    @endphp
    <div class="{{ $wrapperClass }} p-3 p-lg-4 {{ $wrapperSpacing }} approval-timeline-card approval-timeline">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <h5 class="mb-1 timeline-title">{{ $title }}</h5>
                @if(!empty($timeline['subtitle']))
                    <p class="text-muted mb-0 ldp-tiny timeline-subtitle">{{ $timeline['subtitle'] }}</p>
                @endif
            </div>
            <div class="d-flex align-items-center gap-2 approval-timeline-controls">
                @if(!empty($timeline['usernames']) && count($timeline['usernames']) > 1)
                    <div class="approval-timeline-select-wrap">
                        <select class="form-select form-select-sm approval-timeline-select" aria-label="Select TradingView username"
                                onchange="if(this.value){ window.location = this.value; }">
                            @foreach($timeline['usernames'] as $username)
                                <option value="{{ request()->fullUrlWithQuery(['tv_username' => $username['id']]) }}"
                                        @if(!empty($timeline['selected_id']) && (int) $timeline['selected_id'] === (int) $username['id']) selected @endif>
                                    {{ $username['username'] }} — {{ $username['status_label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @elseif(!empty($timeline['username']))
                    <span class="badge-soft">TradingView: {{ $timeline['username'] }}</span>
                @endif
                @if(!empty($timeline['status_label']))
                    <span class="{{ $timeline['status_badge_class'] ?? 'badge-soft' }}">{{ $timeline['status_label'] }}</span>
                @endif
            </div>
        </div>

        <div class="row g-2 approval-timeline-steps">
            @foreach($timeline['steps'] as $step)
                <div class="col-12 col-md-4 approval-timeline-step">
                    <div class="ldp-soft p-3 h-100 approval-timeline-step-card">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="ldp-tiny text-muted timeline-step-label">Step {{ $loop->iteration }}</span>
                            <span class="{{ $step['badge_class'] ?? 'badge-soft' }}">{{ $step['state_label'] ?? '' }}</span>
                        </div>
                        <div class="fw-semibold mb-1 timeline-step-title">{{ $step['title'] }}</div>
                        <div class="ldp-tiny text-muted timeline-step-desc">{{ $step['description'] }}</div>
                        @if(
                            $loop->first &&
                            ($step['state'] ?? null) === 'action' &&
                            !empty($timeline['next_action']['url']) &&
                            !empty($timeline['next_action']['button_label'])
                        )
                            <a href="{{ $timeline['next_action']['url'] }}"
                               class="timeline-step-link ldp-tiny d-inline-block mt-2"
                               @if(!empty($timeline['next_action']['target'])) target="{{ $timeline['next_action']['target'] }}" @endif
                               @if(!empty($timeline['next_action']['rel'])) rel="{{ $timeline['next_action']['rel'] }}" @endif>
                                <span>{{ $timeline['next_action']['button_label'] }}</span>
                            </a>
                        @endif
                        @if(!empty($step['timestamp']))
                            <div class="ldp-tiny mt-2 timeline-step-time">{{ dateFormat($step['timestamp']) }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
