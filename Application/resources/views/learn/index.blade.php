@extends('layouts.single')
@section('editorial_listing', '1')
@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce

@section('title', 'Learn Crypto, Trading and Automation')
@section('description', 'Explore cryptocurrency guides, exchange reviews, technical indicators and TradingView automation tutorials. Search the Tradeless learning hub.')
@section('canonical', $canonical)
@if ($filtered)
    @section('robots_noindex', '1')
@endif
@push('head')
@if (!$filtered)
    @php
        $schemaArticles = $articles->getCollection();
        if ($discover && $featured) {
            $schemaArticles = collect([$featured])->concat($schemaArticles);
        }
    @endphp
    <script type="application/ld+json">{!! \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::collection('Learn Crypto, Trading and Automation', $canonical, $schemaArticles->map(fn ($article) => ['name' => $article->title, 'url' => $article->publicUrl()])->all())) !!}</script>
@endif
<x-seo.structured-data type="breadcrumb" :data="[['name' => 'Home', 'url' => route('home')], ['name' => 'Learn', 'url' => route('learn.index')]]" />
@endpush

@section('content')
<main class="section-body editorial-blog editorial-listing editorial-learning" id="main-content" tabindex="-1" aria-labelledby="learn-title" data-editorial-learning-v2>
    <x-public-breadcrumbs :items="[
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Learn', 'item' => route('learn.index')],
    ]" />
    <header class="editorial-listing-heading">
        <div>
            <p class="editorial-kicker">Tradeless / Learn</p>
            <h1 id="learn-title">Build your trading knowledge.</h1>
            <p class="editorial-listing-lead">Explore crypto fundamentals, compare exchanges, understand indicators and learn how trading automation works.</p>
            <p class="editorial-guide-count">{{ array_sum(array_column($topics, 'count')) }} published guides · {{ count($topics) }} topics</p>
        </div>
        <form action="{{ route('learn.index') }}" method="GET" role="search" aria-label="Search learning guides" id="learn-filter-form" class="editorial-learn-form">
            <div class="editorial-listing-search">
                <label for="learn-search" class="visually-hidden">Find a guide</label>
                <button type="submit" aria-label="Search guides"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
                <input type="search" name="q" id="learn-search" maxlength="120" value="{{ $search }}" placeholder="Search guides…">
            </div>
            <label for="learn-topic" class="visually-hidden">Filter by topic</label>
            <select id="learn-topic" name="topic" class="editorial-filter-select">
                <option value="">All topics</option>
                @foreach ($topics as $key => $item)<option value="{{ $key }}" @selected($key === $topic)>{{ $item['label'] }}</option>@endforeach
            </select>
            <label for="learn-difficulty" class="visually-hidden">Difficulty</label>
            <select id="learn-difficulty" name="difficulty" class="editorial-filter-select">
                <option value="">All difficulty levels</option>
                @foreach (\App\Models\BlogArticle::DIFFICULTIES as $level)<option value="{{ $level }}" @selected($difficulty === $level)>{{ ucfirst($level) }}</option>@endforeach
            </select>
            @if ($tag !== '')<input type="hidden" name="tag" value="{{ $tag }}">@endif
            <button class="editorial-action editorial-filter-submit" type="submit">Apply filters <span aria-hidden="true">→</span></button>
        </form>
    </header>
    <nav class="editorial-listing-tabs" aria-label="Filter learning topics">
        @php
            $otherFilters = array_filter(['q' => $search, 'difficulty' => $difficulty, 'tag' => $tag], fn ($value) => $value !== '');
        @endphp
        <a href="{{ route('learn.index', $otherFilters) }}" @if ($topic === '') aria-current="page" @endif>All topics</a>
        @foreach ($topics as $key => $item)
            <a href="{{ route('learn.index', array_merge($otherFilters, ['topic' => $key])) }}" @if ($topic === $key) aria-current="page" @endif>{{ $item['label'] }}</a>
        @endforeach
        <a class="editorial-listing-learn" href="{{ route('blog.index') }}">Blog <span aria-hidden="true">→</span></a>
    </nav>
    @if ($discover && $featured)
        @include('guides.editorial-feature', [
            'featureHeadingId' => 'featured-title', 'featureTitle' => $featured->title,
            'featureSummary' => $featured->short_description, 'featureUrl' => $featured->publicUrl(),
            'featureTopic' => $topics[$featured->siloCluster()]['label'], 'featureArticle' => $featured,
            'featureCover' => $featured->editorialCoverUrl(),
            'featureWorkflow' => $featured->silo_path === '/tradingview-automation/how-it-works',
        ])
    @endif
    @if ($discover)
        <section class="editorial-guide-section" aria-labelledby="topics-title">
            <h2 id="topics-title" class="editorial-section-title">Explore by topic</h2>
            <div class="editorial-topic-directory">
                @foreach ($topics as $item)
                    <a href="{{ $item['url'] }}"><span><strong>{{ $item['label'] }}</strong><small>{{ $item['count'] }} {{ Str::plural('guide', $item['count']) }}</small></span><span aria-hidden="true">→</span></a>
                @endforeach
            </div>
        </section>
    @endif
    <section aria-labelledby="articles-title" class="editorial-guide-section">
        <div class="editorial-listing-results-heading">
            <h2 id="articles-title" class="editorial-section-title mb-0">{{ $search !== '' ? 'Search results' : ($topic !== '' ? $topics[$topic]['label'] : 'Browse guides') }}</h2>
            <span>{{ $guideCount }} {{ Str::plural('guide', $guideCount) }}@if ($search !== '') matching “{{ $search }}”@endif @if ($tag !== '') · Tag: {{ $tag }} @endif @if ($difficulty !== '') · {{ ucfirst($difficulty) }} @endif</span>
            @if ($filtered)<a class="editorial-action" href="{{ route('learn.index') }}">Clear filters</a>@endif
        </div>
        @if ($articles->count())
            <div class="editorial-listing-grid">
                @foreach ($articles as $article)
                    @include('blog.includes.listing-card', ['article' => $article, 'topicLabel' => $topics[$article->siloCluster()]['label'], 'showTags' => true])
                @endforeach
            </div>
            <div class="editorial-listing-pagination">{{ $articles->links() }}</div>
        @else
            <div class="editorial-listing-empty"><h3>{{ $discover && $featured ? 'More guides coming soon' : 'No guides found' }}</h3><p>{{ $discover && $featured ? 'Explore the other topics for more resources.' : 'Try a different search or browse all topics.' }}</p><a class="editorial-action" href="{{ route('learn.index') }}">Browse all guides →</a></div>
        @endif
    </section>
    <section class="editorial-guide-section editorial-guide-tools" aria-labelledby="tools-title">
        <h2 id="tools-title" class="editorial-section-title">Put your knowledge into practice</h2>
        <p>Explore calculators and strategy analysis tools to understand trade planning and risk.</p>
        <a class="editorial-action" href="{{ route('tools') }}">Explore tools →</a>
    </section>
</main>
@endsection
