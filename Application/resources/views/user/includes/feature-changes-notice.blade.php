@php
    $featureChangesNotice = $featureChangesNotice ?? [];
@endphp
@if (!empty($featureChangesNotice))
    <aside class="bot-plan-notice {{ data_get($featureChangesNotice, 'class', 'alert alert-info') }} feature-changes-notice" aria-labelledby="feature-changes-notice-title">
        <div class="bot-plan-notice__grid">
            <div class="bot-plan-notice__content">
                <h5 id="feature-changes-notice-title" class="mb-2">
                    <span class="bot-plan-notice__status-icon" aria-hidden="true">
                        <i class="{{ data_get($featureChangesNotice, 'icon', 'fa-solid fa-circle-info') }}"></i>
                    </span>
                    {{ data_get($featureChangesNotice, 'title', 'Plan update notification') }}
                </h5>
                <p class="mb-2">{{ data_get($featureChangesNotice, 'message') }}</p>
                @if (!empty($featureChangesNotice['details']) && is_array($featureChangesNotice['details']))
                    <ul class="mb-0 ps-3">
                        @foreach ($featureChangesNotice['details'] as $detail)
                            <li>{{ $detail }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if (!empty($featureChangesNotice['current_plan']['name']))
                <div class="bot-plan-notice__plan">
                    <span>{{ data_get($featureChangesNotice, 'current_plan.label', 'Current Plan') }}</span>
                    <strong>{{ data_get($featureChangesNotice, 'current_plan.name') }}</strong>
                    <small>{{ data_get($featureChangesNotice, 'current_plan.summary', 'Protected until renewal') }}</small>
                </div>
            @endif
        </div>
        <div class="bot-plan-notice__actions">
            @if (!empty($featureChangesNotice['action']['url']) && !empty($featureChangesNotice['action']['label']))
                <a href="{{ $featureChangesNotice['action']['url'] }}" class="btn btn-sm bot-plan-notice__primary-action">
                    {{ $featureChangesNotice['action']['label'] }}
                    <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            @endif
            @if (!empty($featureChangesNotice['upgrade_action']['url']) && !empty($featureChangesNotice['upgrade_action']['label']))
                <a href="{{ $featureChangesNotice['upgrade_action']['url'] }}" class="btn btn-sm ldp-btn-gradient bot-plan-notice__upgrade">
                    <i class="{{ data_get($featureChangesNotice, 'upgrade_action.icon', 'fa-solid fa-rocket') }} me-1" aria-hidden="true"></i>
                    {{ $featureChangesNotice['upgrade_action']['label'] }}
                </a>
            @endif
        </div>
    </aside>
@endif
