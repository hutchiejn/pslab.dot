<?php
    // Resolve the same public catalog if a caller renders this view without data.
    $tools = $tools ?? app(\App\Services\ToolsDirectoryService::class)->catalog();
?>
<?php $__env->startSection('title', 'Free Crypto Tools, Calculators and Strategy Backtesting'); ?>
<?php $__env->startSection('description', 'Plan a trade, compare exchange costs, track Bitcoin sentiment and test a strategy with free crypto calculators and market tools.'); ?>
<?php $__env->startSection('canonical', route('tools')); ?>
<?php $__env->startPush('head'); ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'webpage-list','data' => ['name' => 'Free crypto tools', 'url' => route('tools'), 'items' => $tools->values()->all()]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'webpage-list','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(['name' => 'Free crypto tools', 'url' => route('tools'), 'items' => $tools->values()->all()])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $attributes = $__attributesOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($__componentOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $component = $__componentOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__componentOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'breadcrumb','data' => [['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')]]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')]])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $attributes = $__attributesOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($__componentOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $component = $__componentOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__componentOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>
<?php $__env->startPush('styles'); ?>
<link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap/bootstrap-icons/bootstrap-icons.min.css')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/crypto-tools.css')); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
<script type="module" src="<?php echo e(asset('assets/extra/js/tools-directory.js')); ?>"></script>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<main id="main-content" class="ct-page ct-directory container py-5">
    <?php echo $__env->make('tools.partials.breadcrumb', ['current' => 'Tools'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php
        $groups = $tools->groupBy('group');
        $showPerformanceTable = canAccessStrategyPerformanceTable();
        $totalTools = $tools->count() + (int) $showPerformanceTable;
        $groupDescriptions = [
            'Trade planning' => 'Plan position size, potential returns and trade risk.',
            'Costs & holdings' => 'Understand fees, conversions and portfolio value.',
            'Market research' => 'Explore market conditions and test trading ideas.',
            'Strategy analysis' => 'Review historical strategy and marketplace performance.',
        ];
    ?>
    <header class="ct-hero ct-directory-hero">
        <span class="ct-eyebrow">Trading workspace</span>
        <h1>Free crypto tools</h1>
        <p>Plan trades, calculate costs, explore market data and analyze strategies — all in one place.</p>
        <div class="ct-directory-meta">
            <span><i class="bi bi-grid" aria-hidden="true"></i> <?php echo e($totalTools); ?> available tools</span>
            <span><?php echo e($groups->count()); ?> categories</span>
        </div>
    </header>
    <div class="ct-filter-shell" id="tool-filters" hidden>
        <div class="ct-toolbar">
            <label class="ct-search"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search tools</span><input type="search" id="tool-search" placeholder="Search by name or purpose…" autocomplete="off"></label>
            <label class="ct-category-select"><span class="visually-hidden" id="tool-category-label">Category</span><select id="tool-category" aria-labelledby="tool-category-label" class="form-select">
                <option value="">All categories</option>
                <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group => $items): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e(Str::slug($group)); ?>"><?php echo e($group); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select></label>
            <span class="ct-scale" id="tool-count" role="status"></span>
        </div>
        <div class="ct-category-chips" role="group" aria-label="Filter by category">
            <button type="button" data-category="" aria-pressed="true">All tools <span><?php echo e($totalTools); ?></span></button>
            <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group => $items): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <button type="button" data-category="<?php echo e(Str::slug($group)); ?>" aria-pressed="false"><?php echo e($group); ?> <span><?php echo e($items->count() + (int) ($group === 'Strategy analysis' && $showPerformanceTable)); ?></span></button>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
    <div id="tool-empty" class="ct-empty" hidden>
        <i class="bi bi-search" aria-hidden="true"></i>
        <h2>No matching tools</h2>
        <p>Try a different search or category.</p>
        <button type="button" class="btn btn-outline-secondary">Clear filters</button>
    </div>
    <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group => $items): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <section class="ct-group" id="<?php echo e(Str::slug($group)); ?>">
            <header class="ct-group-head">
                <div><h2><?php echo e($group); ?></h2><p><?php echo e($groupDescriptions[$group] ?? ''); ?></p></div>
                <span class="ct-group-count"><?php echo e($items->count() + (int) ($group === 'Strategy analysis' && $showPerformanceTable)); ?> tools</span>
            </header>
            <div class="ct-grid">
                <?php $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <a class="ct-card" href="<?php echo e($item['url']); ?>">
                        <span class="ct-card-icon"><i class="bi bi-<?php echo e(['coins'=>'cash-coin','balance-scale'=>'rulers','bullseye'=>'bullseye','shield-alt'=>'shield','percent'=>'percent','calendar-alt'=>'calendar3','exchange-alt'=>'arrow-left-right','chart-pie'=>'pie-chart','columns'=>'layout-split','chart-line'=>'graph-up','cube'=>'box','tachometer-alt'=>'speedometer2','file-import'=>'file-earmark-spreadsheet'][$item['icon']] ?? 'grid'); ?>" aria-hidden="true"></i></span>
                        <h3><?php echo e($item['name']); ?></h3>
                        <p><?php echo e($item['description']); ?></p>
                        <span class="ct-card-action">Open tool <span aria-hidden="true">→</span></span>
                    </a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if($group === 'Strategy analysis' && $showPerformanceTable): ?>
                    <a class="ct-card" href="<?php echo e(route('tools.strategy-performance-table')); ?>">
                        <span class="ct-card-icon"><i class="bi bi-table" aria-hidden="true"></i></span>
                        <h3>Marketplace Bot Performance Table</h3>
                        <p>Compare marketplace bots over a shared date range.</p>
                        <span class="ct-card-action">Open tool <span aria-hidden="true">→</span></span>
                    </a>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\tools.blade.php ENDPATH**/ ?>