@extends('layouts.single')

@php
    $pillarUrl = route($clusterKey . '.show', $slug);
    $canonical = isset($articleSlug) ? route($clusterKey . '.article', [$slug, $articleSlug]) : $pillarUrl;
    $breadcrumbs = [
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Learn', 'item' => route('learn.index')],
        ['name' => $cluster['heading'], 'item' => route($clusterKey . '.index')],
    ];

    if (isset($parentGuide)) {
        $breadcrumbs[] = ['name' => $parentGuide['label'], 'item' => $pillarUrl];
    } elseif (isset($guide['parent'])) {
        $breadcrumbs[] = [
            'name' => config($clusterKey . '.' . $guide['parent'] . '.label'),
            'item' => route($clusterKey . '.show', $guide['parent']),
        ];
    }
    $breadcrumbs[] = ['name' => $guide['label'], 'item' => $canonical];
@endphp

@section('title', $guide['title'])
@section('description', $guide['summary'])
@section('canonical', $canonical)

@section('content')
    <main class="section-body text-muted" aria-labelledby="guide-title">
        <x-guide-breadcrumbs :items="$breadcrumbs" />

        <article class="card-v text-muted">
            <header class="mb-4">
                <h1 id="guide-title">{{ $guide['title'] }}</h1>
                <p class="mb-0">{{ $guide['summary'] }}</p>
            </header>

            @unless (isset($parentGuide))
                @include('guides.supporting')
            @endunless

            @foreach ($guide['sections'] as $section)
                <section class="mb-4">
                    <h2 class="h4">{{ $section['heading'] }}</h2>
                    <p class="mb-0">
                        {{ $section['text'] }}
                        @if (isset($section['source']))
                            <a class="link text-reset text-decoration-underline" href="{{ $section['source'][1] }}">{{ $section['source'][0] }}</a>
                        @endif
                    </p>
                </section>
            @endforeach

            <nav aria-label="Related guides">
                <h2 class="h4">Related guides</h2>
                <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
                    @foreach ($guide['related'] as $related)
                        @continue(($guide['parent'] ?? null) === $related)
                        @continue(isset($guides) && !isset($guides[$related]) && !isset($parentGuide))
                        <li>
                            @isset($parentGuide)
                                <a class="link text-reset text-decoration-underline" href="{{ route($clusterKey . '.article', [$slug, $related]) }}">{{ $parentGuide['articles'][$related]['label'] }}</a>
                            @else
                                <a class="link text-reset text-decoration-underline" href="{{ route($clusterKey . '.show', $related) }}">{{ config($clusterKey . '.' . $related . '.label') }}</a>
                            @endisset
                        </li>
                    @endforeach
                    @foreach ($cluster['guide_links'] as $name => $label)
                        <li><a class="link text-reset text-decoration-underline" href="{{ route($name) }}">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>
        </article>
    </main>
@endsection
