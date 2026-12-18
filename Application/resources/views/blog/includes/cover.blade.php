@php
    $clusterKey = $article->siloCluster();
    $editorialCover = $article->editorialCoverUrl();
    $coverIcon = match ($clusterKey) {
        'cryptocurrencies' => 'fa-solid fa-coins',
        'crypto-exchanges' => 'fa-solid fa-arrow-right-arrow-left',
        'trading-indicators' => 'fa-solid fa-chart-line',
        'tradingview-automation' => 'fa-solid fa-robot',
        default => 'fa-solid fa-book-open',
    };
    $coverLabel = config('guide-clusters.'.$clusterKey.'.heading', lang('Blog', 'blog'));
@endphp
<div class="editorial-cover {{ !empty($compact) ? 'editorial-cover-compact' : '' }}" @unless ($editorialCover) data-editorial-placeholder="{{ $clusterKey ?? 'blog' }}" @endunless>
    @if ($editorialCover)
        <img src="{{ $editorialCover }}" alt="" loading="{{ !empty($eager) ? 'eager' : 'lazy' }}" decoding="async" @if (!empty($eager)) fetchpriority="high" @endif>
    @else
        <i class="{{ $coverIcon }}" aria-hidden="true"></i>
        @empty($compact)<span>{{ $coverLabel }}</span>@endempty
    @endif
</div>
