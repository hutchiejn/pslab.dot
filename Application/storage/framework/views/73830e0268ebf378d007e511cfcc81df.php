<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'id' => null,
    'title' => '',
    'size' => 'default', // default, lg, xl
    'backdrop' => 'static',
    'keyboard' => false,
    'headerBg' => true, // Whether to use the background on header/footer
    'footerAlign' => 'end', // start, center, end
    'showCloseButton' => true,
    'theme' => 'light', // light, dark
    'bodyClass' => null, // Override body padding, e.g. "" for no padding, "p-0"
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
    'id' => null,
    'title' => '',
    'size' => 'default', // default, lg, xl
    'backdrop' => 'static',
    'keyboard' => false,
    'headerBg' => true, // Whether to use the background on header/footer
    'footerAlign' => 'end', // start, center, end
    'showCloseButton' => true,
    'theme' => 'light', // light, dark
    'bodyClass' => null, // Override body padding, e.g. "" for no padding, "p-0"
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $modalId = $id ?? 'modal_' . uniqid();
    $sizeClass = match($size) {
        'lg' => 'modal-lg',
        'xl' => 'modal-xl',
        default => '',
    };
    
    // Determine theme classes
    $themeClasses = $theme === 'dark' ? 'bot-ui' : '';
    $contentClasses = $theme === 'dark' ? 'bot-panel shadow-lg border-0' : 'shadow-lg border-0';
    $headerFooterBg = $headerBg ? 'style="background: rgba(0,0,0,0.2);"' : '';
    $borderClass = $theme === 'dark' ? 'border-secondary' : 'border-light';
    $titleClass = $theme === 'dark' ? 'text-white' : 'text-dark';

?>

<div class="modal fade <?php echo e($themeClasses); ?>" 
     id="<?php echo e($modalId); ?>" 
     tabindex="-1" 
     aria-labelledby="<?php echo e($modalId); ?>Label"
     aria-hidden="true" 
     data-bs-backdrop="<?php echo e($backdrop); ?>" 
     data-bs-keyboard="<?php echo e($keyboard ? 'true' : 'false'); ?>">
    <div class="modal-dialog modal-dialog-centered <?php echo e($sizeClass); ?>">
        <div class="modal-content <?php echo e($contentClasses); ?>">
            
            <?php if($title || $showCloseButton || isset($header)): ?>
            <div class="modal-header <?php echo e($borderClass); ?> p-3" <?php echo $headerFooterBg; ?>>
                <?php if(isset($header)): ?>
                    <?php echo e($header); ?>

                <?php else: ?>
                    <h5 class="modal-title <?php echo e($titleClass); ?>" id="<?php echo e($modalId); ?>Label"><?php echo e($title); ?></h5>
                <?php endif; ?>
                
                <?php if($showCloseButton): ?>
                    <button type="button" 
                            class="btn-close <?php echo e($theme === 'dark' ? 'btn-close-white' : ''); ?>" 
                            data-bs-dismiss="modal" 
                            aria-label="Close"></button>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            
            <div class="modal-body <?php echo e($theme === 'dark' ? 'bot-panel-body' : ''); ?> <?php echo e($bodyClass ?? 'p-4'); ?>">
                <?php echo e($slot); ?>

            </div>

            
            <?php if(isset($footer)): ?>
            <div class="modal-footer <?php echo e($borderClass); ?> p-3 d-flex justify-content-<?php echo e($footerAlign); ?> gap-2" <?php echo $headerFooterBg; ?>>
                <?php echo e($footer); ?>

            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\components\modal.blade.php ENDPATH**/ ?>