@php
    $usernameDetails = collect($usernameDetails ?? []);
    $approvedUsernameCount = $usernameDetails->where('status_tone', 'complete')->count();
    $pendingUsernameCount = $usernameDetails->where('status_tone', 'pending')->count();
    $declinedUsernameCount = $usernameDetails->where('status_tone', 'danger')->count();
@endphp

<div class="modal fade" id="activationUsernamesModal" tabindex="-1" aria-labelledby="activationUsernamesModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered activation-usernames-modal-dialog">
    <div class="modal-content activation-usernames-modal-shell">
      <button
        type="button"
        class="activation-usernames-modal-close ldp-modal-close"
        data-bs-dismiss="modal"
        data-activation-usernames-close
        aria-label="Close">
        <i class="fas fa-times"></i>
      </button>

      <div class="modal-body activation-usernames-modal-body">
        <div class="activation-usernames-modal-intro text-center">
          <div class="activation-usernames-modal-icon">
            <i class="fas fa-user-check"></i>
          </div>

          <h5 class="activation-usernames-modal-title mb-3" id="activationUsernamesModalLabel">TradingView Usernames</h5>
          <p class="activation-usernames-modal-copy mb-0">
            Review every username linked to your account and see which ones are approved, pending, or need follow-up.
          </p>
        </div>

        <div class="activation-usernames-summary-strip">
          <div class="activation-usernames-summary-pill">
            <span class="activation-usernames-summary-pill-value">{{ $usernameDetails->count() }}</span>
            <span class="activation-usernames-summary-pill-label">Linked</span>
          </div>
          <div class="activation-usernames-summary-pill">
            <span class="activation-usernames-summary-pill-value">{{ $approvedUsernameCount }}</span>
            <span class="activation-usernames-summary-pill-label">Approved</span>
          </div>
          <div class="activation-usernames-summary-pill">
            <span class="activation-usernames-summary-pill-value">{{ $pendingUsernameCount }}</span>
            <span class="activation-usernames-summary-pill-label">Pending</span>
          </div>
          @if($declinedUsernameCount > 0)
            <div class="activation-usernames-summary-pill activation-usernames-summary-pill-danger">
              <span class="activation-usernames-summary-pill-value">{{ $declinedUsernameCount }}</span>
              <span class="activation-usernames-summary-pill-label">Declined</span>
            </div>
          @endif
        </div>

        @if($usernameDetails->isNotEmpty())
          <div class="activation-usernames-list-card">
            @foreach($usernameDetails as $username)
              <article class="activation-username-item activation-username-item-{{ $username['status_tone'] }}">
                <div class="activation-username-item-step">{{ $loop->iteration }}</div>

                <div class="activation-username-item-copy">
                  <div class="activation-username-item-head">
                    <h6 class="activation-username-item-name mb-0">{{ $username['name'] }}</h6>
                    <span class="activation-username-status activation-username-status-{{ $username['status_tone'] }}">
                      {{ $username['status_label'] }}
                    </span>
                  </div>

                  <p class="activation-username-item-summary mb-0">
                    {{ $username['summary'] ?: 'No script access updates yet.' }}
                  </p>

                  <div class="activation-username-item-meta-row">
                    <span class="activation-username-item-meta">
                      {{ $username['requested_at'] ? 'Requested ' . dateFormat($username['requested_at']) : 'Request date not available' }}
                    </span>
                  </div>
                </div>
              </article>
            @endforeach
          </div>
        @else
          <div class="activation-usernames-list-card activation-usernames-empty">
            <h6 class="activation-usernames-empty-title mb-2">No usernames linked yet</h6>
            <p class="activation-usernames-empty-copy mb-0">
              Add your TradingView username to start the approval process and track script access updates here.
            </p>
          </div>
        @endif

        <div class="activation-usernames-actions">
          <a href="{{ route('user.settings.access') }}" class="btn ldp-btn-gradient activation-usernames-action-btn activation-usernames-action-btn-primary">
            <i class="fas fa-id-badge me-2"></i>Manage in My Access
          </a>
          <button
            type="button"
            class="btn activation-usernames-action-btn activation-usernames-action-btn-secondary"
            data-bs-dismiss="modal"
            data-activation-usernames-close>
            <i class="fas fa-times-circle me-2"></i>Close
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

@once
  @push('scripts')
    <script>
      document.addEventListener('click', function (event) {
        const closeTrigger = event.target.closest('[data-activation-usernames-close]');
        if (!closeTrigger) return;

        const modalElement = document.getElementById('activationUsernamesModal');
        if (!modalElement || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;

        bootstrap.Modal.getOrCreateInstance(modalElement).hide();
      });
    </script>
  @endpush
@endonce
