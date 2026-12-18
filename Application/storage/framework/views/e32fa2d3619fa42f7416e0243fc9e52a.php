<?php
    
    $SeoConfiguration = $SeoConfiguration ?? null;
    $sharedSettings = $settings ?? null;
    $languages = $languages ?? collect();
?>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta http-equiv="X-UA-Compatible" content="ie=edge" />
<meta name="csrf-token" content="<?php echo e(csrf_token()); ?>" />
<?php if(auth()->guard()->check()): ?>
<?php
    $authenticatedUser = auth()->user();
    $hasActiveSubscription = $authenticatedUser->isSubscribed()
        && $authenticatedUser->subscription
        && $authenticatedUser->subscription->isActive();
?>
<meta name="user-authenticated" content="true" />
<meta name="user-has-plan" content="<?php echo e($hasActiveSubscription ? 'true' : 'false'); ?>" />
<?php endif; ?>
<?php
    $sharedSettings = $settings ?? null;
    $siteName = data_get($sharedSettings, 'general.site_name', config('app.name', 'Tradeless'));
    $primaryThemeColor = data_get($sharedSettings, 'colors.primary_color', data_get(settings('colors'), 'primary_color', '#6f42c1'));
    $socialImage = data_get($sharedSettings, 'media.social_image', 'images/social.png');
?>
<meta name="theme-color" content="<?php echo e($primaryThemeColor); ?>">
<?php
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
?>
<meta name="title" content="<?php echo e($title); ?>">
<meta name="description" content="<?php echo e($description); ?>">
<meta name="keywords" content="<?php echo e($keywords); ?>">
<?php if(data_get($sharedSettings, 'actions.language_type', false)): ?>
<?php $__currentLoopData = $languages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $language): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<link rel="alternate" hreflang="<?php echo e($language->code); ?>" href="<?php echo e(url($language->code)); ?>" />
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php endif; ?>
<meta name="robots" content="<?php echo e($robots); ?>">
<meta name="language" content="<?php echo e($SeoConfiguration->language->name ?? getLang()); ?>">
<meta name="author" content="<?php echo e($siteName); ?>">
<meta property="og:url" content="<?php echo e($canonicalUrl); ?>">

<meta property="og:image" content="<?php echo e($ogImage); ?>">
<meta property="og:image:alt" content="<?php echo e($title); ?>">
<meta property="og:site_name" content="<?php echo e($siteName); ?>">
<meta property="og:locale" content="<?php echo e($SeoConfiguration->language->code ?? getLang()); ?>">
<meta property="og:locale:alternate" content="<?php echo e($localeAlternate); ?>">
<meta property="og:type" content="<?php echo e($__env->yieldContent('og_type') ?: 'website'); ?>">
<meta property="og:title" content="<?php echo e($title); ?>">
<meta property="og:description" content="<?php echo e($description); ?>">
<?php if($customOgImage === ''): ?>
<meta property="og:image:width" content="600">
<meta property="og:image:height" content="315">
<?php endif; ?>
<meta name="twitter:card" content="<?php echo e($twitterCard); ?>">
<meta name="twitter:title" content="<?php echo e($title); ?>">
<meta name="twitter:image" content="<?php echo e($ogImage); ?>">
<meta name="twitter:image:src" content="<?php echo e($ogImage); ?>">
<meta name="twitter:image:alt" content="<?php echo e($title); ?>">
<meta name="twitter:description" content="<?php echo e($description); ?>">
<meta name="google-site-verification" content="erF7wF3FDNm2Rra4V0OhZODMZ9eeNT49fodpsl3x3mw" />

<link rel="canonical" href="<?php echo e($canonicalUrl); ?>" />
<?php echo $__env->yieldPushContent('head'); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views/configurations/metaTags.blade.php ENDPATH**/ ?>