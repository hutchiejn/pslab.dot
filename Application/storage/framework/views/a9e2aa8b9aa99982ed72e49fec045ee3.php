<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['type', 'data']));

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

foreach (array_filter((['type', 'data']), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
use App\Helpers\SeoHelper;

$output = match($type) {
    'software' => SeoHelper::softwareApplicationSchema($data),
    'webpage-list' => SeoHelper::webPageWithItemListSchema($data),
    'breadcrumb' => SeoHelper::breadcrumbSchema($data),
    default => ''
};
?>

<?php echo $output; ?>

<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\seo\structured-data.blade.php ENDPATH**/ ?>