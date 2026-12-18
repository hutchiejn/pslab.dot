@php
    
    $SeoConfiguration = $SeoConfiguration ?? null;
    $sharedSettings = $settings ?? null;
    $languages = $languages ?? collect();
@endphp
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta http-equiv="X-UA-Compatible" content="ie=edge" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
@auth
@php
    $authenticatedUser = auth()->user();
    $hasActiveSubscription = $authenticatedUser->isSubscribed()
        && $authenticatedUser->subscription
        && $authenticatedUser->subscription->isActive();
@endphp
<meta name="user-authenticated" content="true" />
<meta name="user-has-plan" content="{{ $hasActiveSubscription ? 'true' : 'false' }}" />
@endauth
@php
    $sharedSettings = $settings ?? null;
    $siteName = data_get($sharedSettings, 'general.site_name', config('app.name', 'Tradeless'));
    $primaryThemeColor = data_get($sharedSettings, 'colors.primary_color', data_get(settings('colors'), 'primary_color', '#6f42c1'));
    $socialImage = data_get($sharedSettings, 'media.social_image', 'images/social.png');
@endphp
<meta name="theme-color" content="{{ $primaryThemeColor }}">
@php
$title = ($contentTitle ?? null) ?: ($__env->yieldContent('title') ? $siteName . ' - ' . $__env->yieldContent('title') : $siteName);
$description = $__env->yieldContent('description') ? $__env->yieldContent('description') : $SeoConfiguration->description ?? '';
$keywords = $__env->yieldContent('keywords') ? $__env->yieldContent('keywords') : ($SeoConfiguration->keywords ?? '');
$robots = $SeoConfiguration ? $SeoConfiguration->robots_index . ', ' . $SeoConfiguration->robots_follow_links : 'index, follow';
if ($__env->yieldContent('robots_noindex') === '1') {
    $robots = 'noindex, ' . ($SeoConfiguration->robots_follow_links ?? 'follow');
}
$canonicalUrl = $__env->yieldContent('canonical') ?: url()->current();
$localeAlternate = $SeoConfiguration ? $SeoConfiguration->language->code . '_' . strtoupper($SeoConfiguration->language->code) : getLang() . '_' . strtoupper(getLang());
$customOgImage = trim((string) $__env->yieldContent('og_image'));
$ogImage = $customOgImage !== '' ? $customOgImage : asset($socialImage);
$twitterCard = trim((string) $__env->yieldContent('twitter_card')) ?: 'summary';
@endphp
<meta name="title" content="{{ $title }}">
<meta name="description" content="{{ $description }}">
<meta name="keywords" content="{{ $keywords }}">
@if(data_get($sharedSettings, 'actions.language_type', false))
@foreach ($languages as $language)
<link rel="alternate" hreflang="{{ $language->code }}" href="{{ url($language->code) }}" />
@endforeach
@endif
<meta name="robots" content="{{ $robots }}">
<meta name="language" content="{{ $SeoConfiguration->language->name ?? getLang() }}">
<meta name="author" content="{{ $siteName }}">
<meta property="og:url" content="{{ $canonicalUrl }}">
{{-- Page-specific social-card support. --}}
<meta property="og:image" content="{{ $ogImage }}">
<meta property="og:image:alt" content="{{ $title }}">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="{{ $SeoConfiguration->language->code ?? getLang() }}">
<meta property="og:locale:alternate" content="{{ $localeAlternate }}">
<meta property="og:type" content="{{ $__env->yieldContent('og_type') ?: 'website' }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
@if($customOgImage === '')
<meta property="og:image:width" content="600">
<meta property="og:image:height" content="315">
@endif
<meta name="twitter:card" content="{{ $twitterCard }}">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:image" content="{{ $ogImage }}">
<meta name="twitter:image:src" content="{{ $ogImage }}">
<meta name="twitter:image:alt" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="google-site-verification" content="erF7wF3FDNm2Rra4V0OhZODMZ9eeNT49fodpsl3x3mw" />
{{-- Canonical URL - Auto-generated from current URL --}}
<link rel="canonical" href="{{ $canonicalUrl }}" />
@stack('head')
