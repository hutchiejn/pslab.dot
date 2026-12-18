<x-modal id="tradingviewUsernameModal" title="TradingView Username" bodyClass="">
    <form id="tradingviewUsernameForm" action="{{route('user.settings.set-tradingview-username')}}" method="post" data-ajax-submit>
        @csrf
        @if (isset($canAddUsername) && !$canAddUsername)
            <div class="alert alert-warning mb-3 text-center text-dark">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>{{ lang('You have reached the maximum number of usernames for this plan.', 'account') }}</strong>
                <p class="mb-0 mt-2">
                    <a href="{{ route('pricing') }}" target="_blank" class="fw-bold text-decoration-underline" style="color: #0fe922 !important;">
                        {{ lang('Upgrade', 'account') }}
                    </a>
                    {{ lang('to add more usernames', 'account') }}.
                </p>
            </div>
        @endif

        <div class="mb-3">
            <label for="tradingviewUsername" class="form-label">Username</label>
            <input
              type="text"
              class="form-control"
              id="tradingviewUsername"
              name="tradingview_username"
              placeholder="e.g. ronardtrades"
              autocomplete="off"
              required
              minlength="3"
              maxlength="30"
              pattern="^[A-Za-z0-9_]{3,30}$"
              @if (isset($canAddUsername) && !$canAddUsername) disabled @endif
            >
            <div class="form-text">Letters, numbers, and underscore only (3–30 chars).</div>
            <div class="invalid-feedback">Please enter a valid TradingView username.</div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary ldp-btn-gradient" data-processing-submit data-processing-text="Saving..." @if (isset($canAddUsername) && !$canAddUsername) disabled @endif>Save</button>
        </div>
    </form>
</x-modal>
