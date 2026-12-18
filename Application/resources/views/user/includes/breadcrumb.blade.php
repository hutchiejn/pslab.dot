@php
    $segments = '';
    $routeBot = request()->route('bot');
    $routeBotKey = $routeBot instanceof \App\Models\Bot ? $routeBot->getRouteKey() : null;
    $visibleSegments = collect(request()->segments())
        ->reject(fn ($segment) => $segment === getLang())
        ->reject(fn ($segment) => request()->routeIs('user.settings.subscription.success') && $segment === request()->route('checkout_id'))
        ->values();
@endphp
<nav aria-label="breadcrumb">
    <ol class="breadcrumb mb-0" @if ($routeBotKey) style="--bs-breadcrumb-divider: '›';" @endif>
        @foreach ($visibleSegments as $index => $segment)
            @php
                $segments .= '/' . $segment;
                $isLast = $index === ($visibleSegments->count() - 1);
                $isUserDashboardSegment = $index === 1
                    && $visibleSegments->get(0) === 'user'
                    && $segment === 'dashboard';
                $label = $segment === 'user' ? 'dashboard' : $segment;
                if (request()->routeIs('user.settings.subscription.success') && $segment === 'success') {
                    $label = 'Confirmation';
                }
                $usesRouteModelLabel = false;

                if ($routeBotKey && $segment === $routeBotKey) {
                    $label = $routeBot->name;
                    $usesRouteModelLabel = true;
                }

                if (!$usesRouteModelLabel) {
                    $label = ucwords(str_replace(['-', '_'], ' ', $label));
                }

                $url = match (true) {
                    $usesRouteModelLabel => route('user.bots.show', $routeBot),
                    $segment === 'user' => route('user.dashboard.index'),
                    default => url($segments),
                };
            @endphp
            @continue($isUserDashboardSegment)
            <li class="breadcrumb-item @unless ($usesRouteModelLabel) capitalize @endunless @if ($isLast) active @endif" @if ($isLast) aria-current="page" @endif>
                @if (!$isLast)
                    <a href="{{ $url }}">{{ $label }}</a>
                @else
                    {{ $label }}
                @endif
            </li>
        @endforeach
    </ol>
</nav>
