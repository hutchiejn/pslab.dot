{{-- Public Bot Plan Access: visibility is enforced before this allowed detail page renders; copying is also plan-gated. --}}
<div class="card-v border p-4 card-no-hover">
    <h5 class="mb-3">
        <i class="fa-solid fa-user-shield text-purple me-2" aria-hidden="true"></i>
        Plan Access
    </h5>

    <p class="script-access-note mb-3">
        @if ($publicAccessAllPlans)
            Available to all active subscription plans.
        @else
            Available only to the selected subscription plans below.
        @endif
    </p>

    <div class="d-flex flex-wrap gap-2">
        @forelse ($publicAccessPlans as $plan)
            <span class="badge bg-primary">
                {{ $plan->name }} &middot; {{ $plan->interval_label }}
            </span>
        @empty
            <span class="text-muted small">No eligible plans are currently available.</span>
        @endforelse
    </div>
</div>
