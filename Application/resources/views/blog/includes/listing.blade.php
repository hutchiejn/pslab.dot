@php
    $listingUrl = url()->current();
    $searchParams = $search !== '' ? ['search' => $search] : [];
@endphp
<main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing" aria-labelledby="editorial-blog-title" data-editorial-blog data-editorial-listing-v2>
    @php
        $listingTrail = [['name' => 'Home', 'item' => route('home')], ['name' => 'Blog', 'item' => route('blog.index')]];
        if ($blogCategory) {
            $listingTrail[] = ['name' => $blogCategory->name, 'item' => $listingUrl];
        } elseif ($listingUrl !== route('blog.index')) {
            $listingTrail[] = ['name' => 'Articles', 'item' => $listingUrl];
        }
    @endphp
    <x-public-breadcrumbs :items="$listingTrail" />
    <header class="editorial-listing-heading">
        <div>
            <p class="editorial-kicker">Tradeless / {{ lang('Blog', 'blog') }}</p>
            <h1 id="editorial-blog-title">{{ $blogCategory->name ?? ($topics[$topic] ?? 'Insights & guides') }}</h1>
            <p class="editorial-listing-lead">Practical guides to cryptocurrency, technical analysis, exchanges and automated trading.</p>
        </div>
        <form action="{{ $listingUrl }}" method="GET" role="search" aria-label="Search blog articles" class="editorial-listing-search">
            @if ($topic !== '')<input type="hidden" name="topic" value="{{ $topic }}">@endif
            <label for="editorial-blog-search" class="visually-hidden">Find an article</label>
            <button type="submit" aria-label="Search articles"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
            <input type="search" id="editorial-blog-search" name="search" value="{{ $search }}" maxlength="150" placeholder="Search articles…">
        </form>
    </header>
    <nav class="editorial-listing-tabs" aria-label="Filter by topic">
        <a href="{{ route('blog.index', $searchParams) }}" @if ($topic === '' && !$blogCategory) aria-current="page" @endif>All articles</a>
        @foreach ($topics as $key => $label)
            <a href="{{ route('blog.index', array_merge($searchParams, ['topic' => $key])) }}" @if ($topic === $key && !$blogCategory) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <a class="editorial-listing-learn" href="{{ route('learn.index') }}">Learning hub <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
    </nav>
    @if ($showFeatured)
        @php
            $featureCover = $showFeatured->editorialCoverUrl();
            $featureVisual = $featureCover || $showFeatured->silo_path === '/tradingview-automation/how-it-works';
        @endphp
        <section class="editorial-listing-feature {{ $featureVisual ? '' : 'editorial-listing-feature-text' }}" aria-labelledby="editorial-feature-title" data-editorial-feature>
            @if ($featureVisual)
                <div class="editorial-listing-art">
                    @if ($featureCover)
                        <img src="{{ $featureCover }}" alt="" loading="eager" fetchpriority="high" decoding="async">
                    @else
                        @include('blog.includes.workflow-art')
                    @endif
                </div>
            @endif
            <div class="editorial-listing-feature-copy">
                <p class="editorial-kicker">Featured guide / {{ $topics[$showFeatured->siloCluster()] ?? $showFeatured->blogCategory?->name ?? 'Blog' }}</p>
                <h2 id="editorial-feature-title"><a href="{{ $showFeatured->publicUrl() }}">{{ $showFeatured->title }}</a></h2>
                <p>{{ $showFeatured->short_description }}</p>
                @include('blog.includes.listing-meta', ['article' => $showFeatured])
                <a class="editorial-action" href="{{ $showFeatured->publicUrl() }}">Read guide <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
            </div>
        </section>
    @endif
    <section aria-labelledby="editorial-results-title">
        <div class="editorial-listing-results-heading">
            <h2 id="editorial-results-title" class="editorial-section-title mb-0">{{ $search !== '' ? 'Search results' : 'Browse articles' }}</h2>
            <span>{{ $articleCount }} articles</span>
        </div>
        @if ($blogArticles->isNotEmpty())
            <div class="editorial-listing-grid">
                @foreach ($blogArticles as $blogArticle)
                    @include('blog.includes.listing-card', ['article' => $blogArticle])
                @endforeach
            </div>
            <div class="editorial-listing-pagination">{{ $blogArticles->links() }}</div>
        @else
            <div class="editorial-listing-empty">
                <h3>{{ $showFeatured ? 'More articles coming soon' : lang('No articles found', 'blog') }}</h3>
                <p>{{ $showFeatured ? 'Explore the learning hub for more guides.' : 'Try another search or explore a different topic.' }}</p>
                <a class="editorial-action" href="{{ route('blog.index') }}">Browse all articles <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
            </div>
        @endif
    </section>
    @if ($popular->isNotEmpty())
        <section class="editorial-listing-popular" aria-labelledby="editorial-popular-title">
            <h2 class="editorial-section-title" id="editorial-popular-title">Popular articles</h2>
            <div class="editorial-listing-grid">
                @foreach ($popular as $article)
                    @include('blog.includes.listing-card', ['article' => $article])
                @endforeach
            </div>
        </section>
    @endif
    <nav class="editorial-listing-categories" aria-label="Blog categories">
        <h2>Explore categories</h2>
        <div>
            @foreach ($blogCategories as $categoryItem)
                <a href="{{ route('blog.category', $categoryItem->slug) }}" @if ($blogCategory?->id === $categoryItem->id) aria-current="page" @endif>{{ $categoryItem->name }}</a>
            @endforeach
            <a href="{{ route('blog.categories') }}">All categories <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
        </div>
    </nav>
    @if ($showListingAd)
        {!! ads_blog_page_sidebar_top() !!}
    @endif
</main>
