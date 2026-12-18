{{-- Mobile Sticky CTA Bar --}}
<div class="ldp-mobile-cta d-md-none fixed-bottom">
  <div class="container py-3">
    @auth
      <a href="{{ route('user.dashboard.index') }}" class="ldp-btn-gradient ldp-btn-gradient w-100 btn-lg text-center">
        Go to Dashboard
      </a>
    @else
      <a href="{{ route('register') }}" class="ldp-btn-gradient ldp-btn-gradient w-100 btn-lg text-center">
        Get Started Now
      </a>
    @endauth
  </div>
</div>

