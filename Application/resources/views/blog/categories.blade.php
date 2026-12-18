@extends('layouts.single')
@section('title', lang('Blog categories', 'blog'))
@section('editorial_listing', '1')
@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce
@section('content')
    {!! ads_blog_page_top() !!}
    <main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing" aria-labelledby="editorial-blog-title" data-editorial-blog data-editorial-listing-v2>
        <x-public-breadcrumbs :items="[
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Blog', 'item' => route('blog.index')],
            ['name' => 'Categories', 'item' => route('blog.categories')],
        ]" />
        <header class="editorial-listing-heading">
            <div>
                <p class="editorial-kicker">Tradeless / {{ lang('Blog', 'blog') }}</p>
                <h1 id="editorial-blog-title">{{ lang('Categories', 'blog') }}</h1>
                <p class="editorial-listing-lead">Browse articles by category.</p>
            </div>
            <a class="editorial-action" href="{{ route('blog.index') }}"><span aria-hidden="true" class="editorial-listing-arrow">←</span> Browse all articles</a>
        </header>
        <div class="editorial-listing-grid">
            @forelse ($blogCategories as $blogCategory)
                <article class="editorial-listing-card">
                    <h2 class="editorial-section-title"><a href="{{ route('blog.category', $blogCategory->slug) }}">{{ $blogCategory->name }}</a></h2>
                    <div class="editorial-listing-card-footer"><span>Browse articles</span><span aria-hidden="true" class="editorial-listing-arrow">→</span></div>
                </article>
            @empty
                <p>{{ lang('No categories found', 'blog') }}</p>
            @endforelse
        </div>
    </main>
    {!! ads_blog_page_bottom() !!}
@endsection
