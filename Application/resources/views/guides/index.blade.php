@extends('layouts.single')
@section('editorial_listing', '1')
@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce

@section('title', $cluster['title'])
@section('description', $cluster['description'])
@section('canonical', route($clusterKey . '.index'))

@section('content')
    <main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing editorial-learning" data-editorial-topic-v2 aria-labelledby="guide-hub-title">
        @include('guides.hub-header', ['headingId' => 'guide-hub-title', 'intro' => $cluster['intro']])

        @include('guides.cards')
        @include('guides.related-tools')

        <nav class="editorial-listing-categories editorial-guide-links" aria-label="Continue learning">
            @if (isset($cluster['tutorial']) && data_get($settings, 'actions.blog_status'))
                <a class="link text-reset text-decoration-underline" href="{{ route('blog.article', $cluster['tutorial']) }}">TradingView Integration Tutorial</a>
            @endif
            @foreach ($cluster['hub_links'] as $name => $label)
                <a class="link text-reset text-decoration-underline" href="{{ route($name) }}">{{ $label }}</a>
            @endforeach
        </nav>
    </main>
@endsection
