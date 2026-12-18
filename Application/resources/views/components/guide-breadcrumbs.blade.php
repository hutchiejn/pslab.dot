@props(['items'])

@php
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(
            fn ($breadcrumb, $index) => ['@type' => 'ListItem', 'position' => $index + 1] + $breadcrumb,
            $items,
            array_keys($items)
        ),
    ];
@endphp

@push('head')
    <script type="application/ld+json">{!! \Illuminate\Support\Js::encode($schema, JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

<x-public-breadcrumbs :items="$items" />
