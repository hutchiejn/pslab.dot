@extends('layouts.single')
@section('editorial_listing', '1')
@section('canonical', $canonical)
@if ($filtered)
    @section('robots_noindex', '1')
@endif
@section('title', lang('Blog Articles', 'blog'))
@pushOnce('styles', 'public-editorial-styles')
    <link rel="stylesheet" href="{{ asset('assets/landing/css/blog-article.css') }}?v={{ filemtime(public_path('assets/landing/css/blog-article.css')) }}">
@endPushOnce
@section('content')
    {!! ads_blog_page_top() !!}
    @include('blog.includes.listing')
    {!! ads_blog_page_bottom() !!}
@endsection
