@php
    $contentTitle = request()->routeIs('blog.*', 'page')
        ? html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES, 'UTF-8')
        : null;
@endphp
@include('configurations.metaTags')
<title>{{ $contentTitle ?: pageTitle($__env) }}</title>
<link rel="icon" type="image/x-icon" href="{{ asset(data_get($settings ?? null, 'media.favicon', 'images/favicon.ico')) }}">
@include('global.theme-init')
@include('global.apple-touch-icon')
