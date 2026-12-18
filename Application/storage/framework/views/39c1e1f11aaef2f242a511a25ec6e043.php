<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'type' => 'button', // button, submit, reset
    'variant' => 'primary', // primary, secondary, success, danger, warning, info, bot-details
    'size' => 'sm', // sm, md, lg
    'form' => null,
    'processingText' => null,
    'dismiss' => false,
    'disabled' => false,
]));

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

foreach (array_filter(([
    'type' => 'button', // button, submit, reset
    'variant' => 'primary', // primary, secondary, success, danger, warning, info, bot-details
    'size' => 'sm', // sm, md, lg
    'form' => null,
    'processingText' => null,
    'dismiss' => false,
    'disabled' => false,
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $btnClass = match($variant) {
        'primary' => 'btn-primary',
        'secondary' => 'btn-secondary',
        'success' => 'btn-success',
        'danger' => 'btn-danger',
        'warning' => 'btn-warning',
        'info' => 'btn-info',
        'bot-details' => 'btn-bot-details',
        default => 'btn-primary',
    };
    
    $sizeClass = match($size) {
        'sm' => 'btn-sm',
        'lg' => 'btn-lg',
        default => '',
    };
    
    $extraAttrs = [];
    
    if ($form) {
        $extraAttrs['form'] = $form;
    }
    
    if ($dismiss) {
        $extraAttrs['data-bs-dismiss'] = 'modal';
    }
    
    if ($processingText) {
        $extraAttrs['data-processing-submit'] = true;
        $extraAttrs['data-processing-text'] = $processingText;
    }
    
    if ($disabled) {
        $extraAttrs['disabled'] = true;
    }
?>

<button 
    type="<?php echo e($type); ?>" 
    class="btn <?php echo e($btnClass); ?> <?php echo e($sizeClass); ?> px-4 <?php echo e($attributes->get('class')); ?>"
    <?php $__currentLoopData = $extraAttrs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php if(is_bool($value)): ?>
            <?php echo e($key); ?>

        <?php else: ?>
            <?php echo e($key); ?>="<?php echo e($value); ?>"
        <?php endif; ?>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <?php echo e($attributes->except(['class'])); ?>>
    <?php echo e($slot); ?>

</button>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\modal-button.blade.php ENDPATH**/ ?>