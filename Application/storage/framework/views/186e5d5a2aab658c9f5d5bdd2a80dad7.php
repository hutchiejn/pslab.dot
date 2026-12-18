<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['items']));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter((['items']), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(
            fn ($breadcrumb, $index) => ['@type' => 'ListItem', 'position' => $index + 1] + $breadcrumb,
            $items,
            array_keys($items)
        ),
    ];
?>

<?php $__env->startPush('head'); ?>
    <script type="application/ld+json"><?php echo \Illuminate\Support\Js::encode($schema, JSON_UNESCAPED_SLASHES); ?></script>
<?php $__env->stopPush(); ?>

<?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => $items]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($items)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $attributes = $__attributesOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__attributesOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $component = $__componentOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__componentOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\guide-breadcrumbs.blade.php ENDPATH**/ ?>