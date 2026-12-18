<nav class="affiliate-tabs mb-4" aria-label="Affiliate tools">
    <a href="{{ route('user.settings.affiliate') }}" class="{{ request()->routeIs('user.settings.affiliate') ? 'active' : '' }}" @if(request()->routeIs('user.settings.affiliate')) aria-current="page" @endif><i class="fa-solid fa-chart-line me-2" aria-hidden="true"></i>Affiliate Center</a>
    <a href="{{ route('user.settings.affiliate.materials') }}" class="{{ request()->routeIs('user.settings.affiliate.materials') ? 'active' : '' }}" @if(request()->routeIs('user.settings.affiliate.materials')) aria-current="page" @endif><i class="fa-regular fa-images me-2" aria-hidden="true"></i>Marketing Materials</a>
</nav>
