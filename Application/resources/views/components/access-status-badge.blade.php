{{-- TradingView Logo Badge with Status Dot --}}
{{-- Status data provided by AccessStatusComposer --}}
<div class="access-status-badge-wrapper"
     data-user-id="{{ auth()->check() ? auth()->id() : '' }}"
     data-initial-status="{{ $accessStatus ?? 'not-submitted' }}"
     role="button"
     tabindex="0"
     aria-label="{{ __('TradingView access status: :status. Click to view details.', ['status' => $accessStatusText ?? __('Not Submitted')]) }}"
     aria-expanded="false"
     aria-controls="access-status-panel"
     title="{{ __('TradingView Access: :status', ['status' => $accessStatusText ?? __('Not Submitted')]) }}">
    <img src="{{ asset('images/icon-logo.svg') }}"
         alt="TradingView"
         class="tradingview-logo-icon"
         width="20"
         height="20">
    <span class="access-status-dot status-{{ $accessStatus ?? 'not-submitted' }}"></span>
</div>
