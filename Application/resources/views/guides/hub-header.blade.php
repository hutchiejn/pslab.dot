@push('head')
    <script type="application/ld+json">{!! \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::collection($cluster['heading'], route($clusterKey.'.index'), array_map(fn ($item) => ['name' => $item['label'], 'url' => $item['url']], array_values($hubGuides)))) !!}</script>
@endpush
<x-guide-breadcrumbs :items="[
    ['name' => 'Home', 'item' => route('home')],
    ['name' => 'Learn', 'item' => route('learn.index')],
    ['name' => $cluster['heading'], 'item' => route($clusterKey.'.index')],
]" />
<header class="editorial-listing-heading">
    <div>
        <p class="editorial-kicker">Tradeless / Learn</p>
        <h1 id="{{ $headingId }}">{{ $cluster['heading'] }}</h1>
        <p class="editorial-listing-lead">{{ $intro }}</p>
        <p class="editorial-guide-count">{{ count($hubGuides) }} core {{ Str::plural('guide', count($hubGuides)) }} · {{ $publishedCount }} published {{ Str::plural('article', $publishedCount) }}</p>
    </div>
    <form action="{{ route('learn.index') }}" method="GET" role="search" aria-label="Search this topic" class="editorial-listing-search">
        <input type="hidden" name="topic" value="{{ $clusterKey }}">
        <label for="topic-search" class="visually-hidden">Search this topic</label>
        <button type="submit" aria-label="Find guides"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
        <input type="search" name="q" id="topic-search" maxlength="120" placeholder="Search this topic…">
    </form>
</header>
<nav class="editorial-listing-tabs" aria-label="Learning topics">
    <a href="{{ route('learn.index') }}">All topics</a>
    @foreach (config('guide-clusters') as $key => $item)
        <a href="{{ route($key.'.index') }}" @if ($key === $clusterKey) aria-current="page" @endif>{{ $item['heading'] }}</a>
    @endforeach
</nav>
