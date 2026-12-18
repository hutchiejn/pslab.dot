@extends('layouts.single')
@section('title', $blogArticle->title)
@section('description', $blogArticle->short_description)
@section('canonical', $blogArticle->publicUrl())
@section('og_type', 'article')
@php
    $readerCover = $blogArticle->editorialCoverUrl();
@endphp
@push('head')
    <script type="application/ld+json">{!! \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::article($blogArticle->title, $blogArticle->publicUrl(), $blogArticle->short_description, $blogArticle->lang, $readerCover)) !!}</script>
@endpush
@if ($readerCover)
    @section('og_image', $readerCover)
@endif
@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce
@section('editorial_listing', '1')
@section('content')
    <main id="main-content" tabindex="-1" class="section-body article-reader article-reader-v2" aria-labelledby="article-reader-title" data-article-reader data-article-reader-v2>
        <div class="reader-grid">
            <article class="article-reader-main blog-post">
                @if (!empty($breadcrumbs))
                    <x-guide-breadcrumbs :items="$breadcrumbs" />
                @else
                    @php
                        $blogTrail = [
                            ['name' => 'Home', 'item' => route('home')],
                            ['name' => 'Blog', 'item' => route('blog.index')],
                        ];
                        if ($blogArticle->blogCategory) {
                            $blogTrail[] = ['name' => $blogArticle->blogCategory->name, 'item' => route('blog.category', $blogArticle->blogCategory->slug)];
                        }
                        $blogTrail[] = ['name' => $blogArticle->title, 'item' => $blogArticle->publicUrl()];
                    @endphp
                    <x-public-breadcrumbs :items="$blogTrail" />
                @endif
                <header class="article-reader-header">
                    @if ($blogArticle->blogCategory)
                        <a class="reader-topic" href="{{ $blogArticle->siloCluster() ? route('learn.index', ['topic' => $blogArticle->siloCluster()]) : route('blog.category', $blogArticle->blogCategory->slug) }}">{{ $blogArticle->blogCategory->name }}</a>
                    @endif
                    @if ($blogArticle->silo_path && !$blogArticle->parent_article_id)
                        <span class="reader-core" data-silo-pillar-intro>Core guide</span>
                    @endif
                    <h1 class="reader-title" id="article-reader-title">{{ $blogArticle->title }}</h1>
                    @php
                        $publisher = trim(($blogArticle->admin?->firstname ?? '').' '.($blogArticle->admin?->lastname ?? ''));
                    @endphp
                    <div class="reader-meta" data-article-reader-meta>
                        @if (!$blogArticle->silo_path && $publisher !== '')
                            <span><i class="fa-regular fa-user me-1" aria-hidden="true"></i> Published by {{ $publisher }}</span>
                        @endif
                        @if ($blogArticle->created_at)
                            <span><i class="fa-regular fa-calendar me-1" aria-hidden="true"></i> Added <time datetime="{{ $blogArticle->created_at->toDateString() }}">{{ dateFormat($blogArticle->created_at) }}</time></span>
                        @endif
                        @if ($blogArticle->updated_at && $blogArticle->created_at && $blogArticle->updated_at->gt($blogArticle->created_at))
                            <span>Updated <time datetime="{{ $blogArticle->updated_at->toDateString() }}">{{ dateFormat($blogArticle->updated_at) }}</time></span>
                        @endif
                        <span><i class="fa-regular fa-clock me-1" aria-hidden="true"></i> {{ $readingMinutes }} min read</span>
                    </div>
                    @if ($blogArticle->difficulty)<p class="reader-difficulty">Difficulty: {{ ucfirst($blogArticle->difficulty) }}</p>@endif
                    @if ($blogArticle->tags)
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            @foreach ($blogArticle->tags as $tag)
                                @if ($blogArticle->silo_path)<a class="small link link-primary" href="{{ route('learn.index', ['tag' => $tag]) }}">#{{ $tag }}</a>@else<span class="small text-muted">#{{ $tag }}</span>@endif
                            @endforeach
                        </div>
                    @endif
                    @if ($blogArticle->short_description && (!$blogArticle->silo_path || $blogArticle->parent_article_id))
                        <p class="article-reader-summary">{{ $blogArticle->short_description }}</p>
                    @endif
                </header>
                @if (count($readingSections) > 0)
                    <details class="article-reader-mobile-toc d-lg-none reader-mobile-toc">
                        <summary>On this page ({{ count($readingSections) }} sections)</summary>
                        @include('blog.includes.article-toc')
                    </details>
                @endif
                @if ($readerCover)
                    <figure class="reader-figure">
                        <img src="{{ $readerCover }}" alt="{{ $blogArticle->title }}" class="article-reader-cover" @unless ($blogArticle->hasEditorialCover()) width="1200" height="675" @endunless decoding="async" fetchpriority="high">
                    </figure>
                @elseif ($blogArticle->silo_path === '/tradingview-automation/how-it-works')
                    <figure class="reader-figure reader-workflow editorial-listing-art" data-reader-workflow>
                        @include('blog.includes.workflow-art')
                        <figcaption class="reader-workflow-caption">TradingView alert → Tradeless validation → Exchange execution check</figcaption>
                    </figure>
                @endif
                <div class="blog-content article-reader-content" data-article-reader-content>
                    {!! ads_blog_page_article_top() !!}
                    {!! $renderedContent !!}
                    {!! ads_blog_page_article_Bottom() !!}
                </div>
                @php
                    $readerLinks = [];
                    foreach ($supportingArticles ?? [] as $guide) {
                        $readerLinks[$guide->publicUrl()] = ['title' => $guide->title, 'summary' => $guide->short_description, 'kind' => 'Supporting guide'];
                    }
                    foreach ($relatedArticles ?? [] as $guide) {
                        $readerLinks[$guide->publicUrl()] ??= ['title' => $guide->title, 'summary' => $guide->short_description, 'kind' => 'Related article'];
                    }
                    foreach (array_merge($relatedGuideLinks ?? [], $guideLinks ?? []) as $guide) {
                        $readerLinks[$guide['url']] ??= ['title' => $guide['label'], 'summary' => null, 'kind' => 'Guide'];
                    }
                    if ($blogArticle->siloCluster() === 'crypto-exchanges' && !$blogArticle->parent_article_id && data_get($settings, 'actions.blog_status')) {
                        $readerLinks[route('blog.article', 'tradingview-integration-tutorial')] ??= ['title' => 'TradingView integration tutorial', 'summary' => null, 'kind' => 'Tutorial'];
                    }
                    unset($readerLinks[$blogArticle->publicUrl()]);
                @endphp
                @if (!empty($readerLinks))
                    <nav class="reader-resources" aria-labelledby="reader-resources-title" data-reader-resources @if (isset($supportingArticles) && $supportingArticles->isNotEmpty()) data-silo-supporting-grid @endif>
                        <h2 id="reader-resources-title">Continue learning</h2>
                        <div class="reader-resource-list" data-article-related-guides>
                            @foreach ($readerLinks as $url => $guide)
                                <a class="reader-resource" href="{{ $url }}">
                                    <span><span class="reader-resource-kind">{{ $guide['kind'] }}</span><strong>{{ $guide['title'] }}</strong>@if ($guide['summary'])<span class="reader-resource-summary">{{ $guide['summary'] }}</span>@endif</span>
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </a>
                            @endforeach
                        </div>
                    </nav>
                @endif
                @if (!empty($articleTools))
                    <section class="reader-tools" aria-labelledby="article-tools-title" data-article-related-tools>
                        <h2 id="article-tools-title">Put your knowledge into practice</h2>
                        @foreach ($articleTools as $tool)
                            <a class="reader-resource" href="{{ $tool['url'] }}"><span><strong>{{ $tool['label'] }}</strong><span class="reader-resource-summary">{{ $tool['description'] }}</span></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        @endforeach
                    </section>
                @endif
                <div class="share reader-share" role="group" aria-label="Share article">
                    <a href="https://www.facebook.com/sharer/sharer.php?u={{ url()->current() }}"
                        class="social-btn social-facebook" aria-label="Share on Facebook" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="https://twitter.com/intent/tweet?text={{ url()->current() }}"
                        class="social-btn social-twitter" aria-label="Share on Twitter" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="https://www.linkedin.com/shareArticle?mini=true&url={{ url()->current() }}"
                        class="social-btn social-linkedin" aria-label="Share on Linkedin" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-linkedin"></i>
                    </a>
                    <a href="https://wa.me/?text={{ url()->current() }}" class="social-btn social-whatsapp" aria-label="Share on Whatsapp"
                        target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-whatsapp"></i>
                    </a>
                    <a href="https://pinterest.com/pin/create/button/?url={{ url()->current() }}"
                        class="social-btn social-pinterest" aria-label="Share on Pinterest" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-pinterest"></i>
                    </a>
                </div>
                <details class="reader-discussion" data-reader-comments @if ($errors->any()) open @endif>
                    <summary><i class="far fa-comments me-2" aria-hidden="true"></i>{{ lang('Comments', 'blog') }} ({{ $blogArticleComments->count() }})</summary>
                    <div class="comments reader-comments">
                        @forelse ($blogArticleComments as $blogArticleComment)
                            <div class="comment">
                                <div class="comment-img">
                                    <img src="{{ asset($blogArticleComment->user->avatar) }}"
                                        alt="{{ $blogArticleComment->user->name }}" loading="lazy" decoding="async">
                                </div>
                                <div class="comment-info">
                                    <div class="d-flex flex-column">
                                        <h6 class="comment-title mb-1">
                                            {{ $blogArticleComment->user->name }}</h6>
                                        <time
                                            class="comment-time text-muted mb-2">{{ dateFormat($blogArticleComment->created_at) }}</time>
                                    </div>
                                    <p class="comment-text mb-0 text-muted">{!! allowBr($blogArticleComment->comment) !!}</p>
                                </div>
                            </div>
                        @empty
                            <span class="text-muted">{{ lang('No comments found', 'blog') }}</span>
                        @endforelse
                    </div>
                    <div class="reader-comment-form">
                        @auth
                            <h5 class="card-v-title mb-4">{{ lang('Leave a comment', 'blog') }}</h5>
                            <form action="{{ route('blog.article', $blogArticle->slug) }}" method="POST">
                                @csrf
                                <div class="mb-3">
                                    <label for="reader-comment" class="visually-hidden">{{ lang('Your comment', 'blog') }}</label>
                                    <textarea id="reader-comment" name="comment" class="form-control" rows="6" placeholder="{{ lang('Your comment', 'blog') }}" required></textarea>
                                </div>
                                <x-captcha />
                                <button class="btn btn-primary ldp-btn-gradient btn-md">{{ lang('Publish', 'blog') }}</button>
                            </form>
                        @else
                            <span class="text-muted text-center">
                                {{ lang('Login or create account to leave comments', 'blog') }}
                            </span>
                        @endauth
                    </div>
                </details>
                {{-- Preserve the previously configured sidebar advertisement placement in the reading flow. --}}
                {!! ads_blog_page_sidebar_top() !!}
            </article>
            <aside class="article-reader-aside d-none d-lg-block" aria-label="Article navigation">
                <div class="article-reader-sidebar">
                    @if (count($readingSections) > 0)
                        <div class="reader-desktop-toc" data-article-desktop-toc>
                            <h2>On this page</h2>
                            @include('blog.includes.article-toc')
                        </div>
                    @endif
                    <a class="article-reader-return" href="{{ $blogArticle->siloCluster() ? route('learn.index') : route('blog.index') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> {{ $blogArticle->siloCluster() ? 'Back to learning hub' : 'Back to blog' }}</a>
                </div>
            </aside>
        </div>
    </main>
@endsection

@push('scripts')
<script>
(() => {
    const reader = document.querySelector('[data-article-reader-v2]');
    if (!reader) return;
    const links = [...reader.querySelectorAll('.article-toc-link')];
    const headings = [...reader.querySelectorAll('[data-article-reader-content] :is(h2,h3,h4)[id]')];
    if (!links.length || !headings.length) return;
    let frame = 0;
    const update = () => {
        frame = 0;
        let active = headings[0];
        for (const heading of headings) {
            if (heading.getBoundingClientRect().top <= (parseFloat(getComputedStyle(heading).scrollMarginTop) || 112) + 16) active = heading;
            else break;
        }
        for (const link of links) {
            if (link.getAttribute('href') === '#' + active.id) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        }
    };
    const schedule = () => { if (!frame) frame = requestAnimationFrame(update); };
    addEventListener('scroll', schedule, { passive: true });
    addEventListener('resize', schedule);
    addEventListener('hashchange', schedule);
    schedule();
})();
</script>
@endpush
