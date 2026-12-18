<?php
    $toolTrail = [
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Tools', 'item' => route('tools')],
    ];
    if ($current !== 'Tools') {
        $toolTrail[] = ['name' => $current, 'item' => url()->current()];
    }
?>
<?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => $toolTrail]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($toolTrail)]); ?>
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
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\tools\partials\breadcrumb.blade.php ENDPATH**/ ?>