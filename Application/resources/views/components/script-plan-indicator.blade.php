{{-- Script Plan Availability Indicator Component --}}
@php
    $indicatorHeading = $planInfo['available'] ? 'Included plans' : 'Availability';
@endphp

<div class="plan-indicator-container">
    @if($planInfo['available'])
        <div class="plan-indicator-shell">
            <span class="plan-indicator-heading">{{ $indicatorHeading }}</span>
            <div class="plan-indicator {{ $planInfo['badge_class'] }} {{ $getSizeClasses() }}"
                  role="status"
                  @if($showTooltip)
                  tabindex="0"
                  data-bs-toggle="tooltip" 
                  data-bs-placement="top" 
                  data-bs-custom-class="plan-availability-tooltip"
                  data-bs-html="true"
                  title="<div class='text-start'>
                            <strong>Available in:</strong><br>
                            @foreach($script->getIncludedPlans() as $plan)
                                <span class='plan-tooltip-badge {{ $plan->is_free ? 'plan-tooltip-free' : 'plan-tooltip-premium' }}'>
                                    {{ $plan->name }}
                                    @if(!$plan->is_free)
                                        (${{ number_format($plan->price, 2) }}/{{ strtolower(formatInterval($plan->interval)) }})
                                    @else
                                        (Free)
                                    @endif
                                </span><br>
                            @endforeach
                         </div>"
                  @endif>
                <span class="plan-indicator-icon-wrap" aria-hidden="true">
                    <i class="{{ $planInfo['icon'] }}"></i>
                </span>
                <span class="plan-indicator-copy">{{ $planInfo['display_text'] }}</span>
            </div>
        </div>
        
        @if($showDetails)
            <div class="mt-2">
                <small class="plan-details-label">Available in {{ $script->getIncludedPlans()->count() }} plan(s):</small>
                <div class="d-flex flex-wrap gap-1 mt-1">
                    @foreach($script->getIncludedPlans() as $plan)
                        <span class="plan-detail-badge {{ $plan->is_free ? 'plan-detail-free' : 'plan-detail-premium' }}">
                            {{ $plan->name }}
                            @if(!$plan->is_free)
                                <small class="plan-price">${{ number_format($plan->price, 2) }}</small>
                            @endif
                        </span>
                    @endforeach
                </div>
            </div>
        @endif
    @else
        <div class="plan-indicator-shell">
            <span class="plan-indicator-heading">{{ $indicatorHeading }}</span>
            <div class="plan-indicator {{ $planInfo['badge_class'] }} {{ $getSizeClasses() }}"
                  role="status"
                  @if($showTooltip)
                  tabindex="0"
                  data-bs-toggle="tooltip" 
                  data-bs-placement="top" 
                  data-bs-custom-class="plan-availability-tooltip"
                  title="This script is not currently available in any subscription plan"
                  @endif>
                <span class="plan-indicator-icon-wrap" aria-hidden="true">
                    <i class="{{ $planInfo['icon'] }}"></i>
                </span>
                <span class="plan-indicator-copy">{{ $planInfo['display_text'] }}</span>
            </div>
        </div>
    @endif
</div>

{{-- Initialize tooltips if enabled --}}
@if($showTooltip)
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize Bootstrap tooltips for plan indicators
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl, {
                    html: true,
                    sanitize: false
                });
            });
        });
    </script>
    @endpush
@endif
