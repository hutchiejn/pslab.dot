@props(['items'])

@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce

@php
    $trail = array_values($items);
    $lastIndex = count($trail) - 1;
    $collapse = count($trail) > 3;
    $homeUrl = route('home');
@endphp

@if ($trail)
<nav class="public-crumb" aria-label="Breadcrumb" data-public-breadcrumb>
    <ol class="public-crumb-list" role="list">
        @foreach ($trail as $index => $crumb)
            @if ($collapse && $index === 2)
                <li class="public-crumb-collapse">
                    <details>
                        <summary aria-label="Show intermediate breadcrumb levels" title="Show intermediate breadcrumb levels">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg>
                        </summary>
                        <ul class="public-crumb-menu" role="list">
                            @foreach (array_slice($trail, 2, -1) as $ancestor)
                                <li><a href="{{ $ancestor['item'] }}">{{ $ancestor['name'] }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                </li>
            @endif
            @php
                $shortLabel = \App\Services\Blog\PublicBreadcrumbs::label($crumb);
                $fullLabel = $shortLabel === $crumb['name'] ? $crumb['name'] : $shortLabel.' — '.$crumb['name'];
            @endphp
            <li class="public-crumb-item{{ $collapse && $index >= 2 && $index < $lastIndex ? ' public-crumb-intermediate' : '' }}{{ $index === $lastIndex ? ' public-crumb-last' : '' }}">
                @if ($index === $lastIndex)
                    <span aria-current="page" title="{{ $crumb['name'] }}"><span class="public-crumb-label">{{ $shortLabel }}</span><span class="visually-hidden">{{ $shortLabel !== $crumb['name'] ? ' — '.$crumb['name'] : '' }}</span></span>
                @elseif ($index === 0 && $crumb['item'] === $homeUrl)
                    <a href="{{ $crumb['item'] }}" aria-label="{{ $crumb['name'] }}" title="{{ $crumb['name'] }}" class="public-crumb-home">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>
                    </a>
                @else
                    <a href="{{ $crumb['item'] }}" aria-label="{{ $fullLabel }}" title="{{ $crumb['name'] }}"><span class="public-crumb-label">{{ $shortLabel }}</span></a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
@endif
