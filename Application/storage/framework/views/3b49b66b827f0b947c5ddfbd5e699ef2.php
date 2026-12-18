<?php
    $primaryItems = \App\Services\Navigation\PrimaryNavigation::resolve(
        $navbarMenuLinks,
        $marketplaceAvailable,
        $includePublicExtras,
        route('public-bots.index'),
        route('copy-trading'),
        route('affiliates'),
        lang('Marketplace'),
        lang('Copy Trading'),
        lang('Affiliate'),
        auth()->check()
    );
    $navigationCurrentUrl = request()->url();
    $navigationTopics = [];
    foreach (config('guide-clusters', []) as $key => $cluster) {
        if (\Illuminate\Support\Facades\Route::has($key . '.index')) {
            $navigationTopics[] = ['label' => $cluster['heading'], 'url' => route($key . '.index'), 'children' => []];
        }
    }
    $navigationLinks = [
        'copy' => route('copy-trading'), 'marketplace' => route('public-bots.index'),
        'tools' => route('tools'), 'learn' => route('learn.index'), 'pricing' => route('pricing'),
        'blog' => route('blog.index'), 'affiliate' => route('affiliates'),
        'dashboard' => route('user.dashboard.index'), 'bots' => route('user.bots.index'),
    ];
    $navigationTools = app(\App\Services\ToolsDirectoryService::class)->catalog()->all();
    $primaryItems = \App\Services\Navigation\NavigationPresentation::organize(
        $primaryItems, auth()->check(), $navigationLinks, $navigationTools, $navigationTopics,
        ['dashboard' => lang('Dashboard', 'dashboard'), 'bots' => lang('Trading Bots'),
         'learn' => lang('Learn'), 'more' => lang('More'), 'allTools' => lang('Explore all tools'),
         'learning' => lang('Learning resources'), 'product' => lang('Product and community'),
         'additional' => lang('Additional links')],
        \App\Services\Navigation\PrimaryNavigation::hasDestination($navbarMenuLinks, $navigationLinks['learn'])
    );
?>
<?php $__currentLoopData = $primaryItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php if($loop->first): ?>
        <div class="nav-mobile-section-label"><?php echo e(auth()->check() ? lang('Workspace') : lang('Explore')); ?></div>
    <?php elseif(auth()->check() && $loop->index === 2): ?>
        <div class="nav-mobile-section-label nav-mobile-discover"><?php echo e(lang('Discover')); ?></div>
    <?php endif; ?>
    <?php if(isset($item['groups'])): ?>
        <?php
            $groupActive = false;
            foreach ($item['groups'] as $group) {
                foreach ($group['items'] as $child) {
                    $groupActive = $groupActive || \App\Services\Navigation\NavigationPresentation::active($child['url'], $navigationCurrentUrl);
                }
            }
            if (isset($item['footer'])) {
                $groupActive = $groupActive || \App\Services\Navigation\NavigationPresentation::active($item['footer']['url'], $navigationCurrentUrl);
            }
        ?>
        <div class="drop-down nav-section-dropdown nav-section-<?php echo e($item['kind']); ?>" data-dropdown data-dropdown-position="top" data-nav-section="<?php echo e($item['kind']); ?>">
            <button type="button" class="drop-down-btn<?php echo e($groupActive ? ' nav-current' : ''); ?>" aria-expanded="false" title="<?php echo e($item['label']); ?>" aria-controls="navbar-dropdown-<?php echo e($loop->index); ?>">
                <i class="fa-solid fa-<?php echo e(['tools' => 'calculator', 'learn' => 'book-open', 'more' => 'ellipsis'][$item['kind']] ?? 'link'); ?> nav-mobile-icon" aria-hidden="true"></i>
                <span><?php echo e($item['label']); ?></span>
                <i class="fa fa-angle-down" aria-hidden="true"></i>
            </button>
            <div class="drop-down-menu nav-section-panel" id="navbar-dropdown-<?php echo e($loop->index); ?>">
                <div class="nav-section-groups">
                    <?php $__currentLoopData = $item['groups']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="nav-section-group">
                            <div class="nav-section-label"><?php echo e($group['label']); ?></div>
                            <?php $__currentLoopData = $group['items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $childActive = \App\Services\Navigation\PrimaryNavigation::isCurrent($child['url'], $navigationCurrentUrl);
                                ?>
                                <a href="<?php echo e($child['url']); ?>" class="drop-down-item<?php echo e($childActive ? ' nav-current' : ''); ?>" <?php if($childActive): ?> aria-current="page" <?php endif; ?>>
                                    <?php if(!empty($child['icon'])): ?><i class="fas fa-<?php echo e($child['icon']); ?>" aria-hidden="true"></i><?php endif; ?>
                                    <span><?php echo e($child['label']); ?></span>
                                </a>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
                <?php if(isset($item['footer'])): ?>
                    <a href="<?php echo e($item['footer']['url']); ?>" class="drop-down-item nav-section-footer" <?php if(\App\Services\Navigation\PrimaryNavigation::isCurrent($item['footer']['url'], $navigationCurrentUrl)): ?> aria-current="page" <?php endif; ?>>
                        <span><?php echo e($item['footer']['label']); ?></span><i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <?php
            $itemActive = \App\Services\Navigation\NavigationPresentation::active($item['url'], $navigationCurrentUrl);
            $itemCurrent = \App\Services\Navigation\PrimaryNavigation::isCurrent($item['url'], $navigationCurrentUrl);
        ?>
        <a href="<?php echo e($item['url']); ?>" title="<?php echo e($item['label']); ?>" class="link<?php echo e($itemActive ? ' nav-current' : ''); ?>" <?php if($itemCurrent): ?> aria-current="page" <?php endif; ?>>
            <div class="link-title"><i class="fa-solid fa-<?php echo e([route('user.dashboard.index') => 'gauge', route('user.bots.index') => 'robot', route('public-bots.index') => 'store', route('copy-trading') => 'copy', route('pricing') => 'credit-card'][$item['url']] ?? 'link'); ?> nav-mobile-icon" aria-hidden="true"></i><span><?php echo e($item['label']); ?></span></div>
        </a>
    <?php endif; ?>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\navigation\primary.blade.php ENDPATH**/ ?>