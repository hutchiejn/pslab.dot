<?php
    $siteName = data_get($settings ?? null, 'general.site_name') ?: config('app.name', 'Tradeless');
    $marketplaceSeoDescription = 'Browse automated trading bots for copy trading, compare strategies and connect Marketplace bots through your own exchange account.';
    $marketplaceSeoKeywords = 'trading bots, copy trading bots, automated trading, crypto trading bots, algorithmic trading, ' . $siteName . ' marketplace';
    $marketplaceCanonicalUrl = route('public-bots.index');
    $marketplaceSeoItems = collect($bots->items())
        ->map(function ($bot) {
            $description = trim((string) ($bot->public_short_description ?: ''));

            if ($description === '') {
                $description = \Illuminate\Support\Str::limit(
                    trim(strip_tags((string) ($bot->public_description ?: 'Copy this Marketplace bot with your own exchange account.'))),
                    160
                );
            }

            return [
                'name' => $bot->public_title ?: $bot->name,
                'description' => $description,
                'category' => 'FinanceApplication',
                'url' => route('public-bots.show', $bot->public_slug),
                'screenshot' => $bot->getPreviewImageUrl(),
            ];
        })
        ->values()
        ->all();
?>

<?php $__env->startSection('title', 'Trading Bots Marketplace'); ?>
<?php $__env->startSection('description', $marketplaceSeoDescription); ?>
<?php $__env->startSection('keywords', $marketplaceSeoKeywords); ?>
<?php $__env->startSection('canonical', $marketplaceCanonicalUrl); ?>
<?php $__env->startSection('twitter_card', 'summary_large_image'); ?>

<?php $__env->startPush('head'); ?>
    <?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'webpage-list','data' => [
        'name' => 'Trading Bots Marketplace',
        'description' => $marketplaceSeoDescription,
        'url' => $marketplaceCanonicalUrl,
        'items' => $marketplaceSeoItems,
    ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'webpage-list','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
        'name' => 'Trading Bots Marketplace',
        'description' => $marketplaceSeoDescription,
        'url' => $marketplaceCanonicalUrl,
        'items' => $marketplaceSeoItems,
    ])]); ?>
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
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'breadcrumb','data' => [
        ['name' => 'Home', 'url' => route('home')],
        ['name' => 'Marketplace', 'url' => $marketplaceCanonicalUrl],
    ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
        ['name' => 'Home', 'url' => route('home')],
        ['name' => 'Marketplace', 'url' => $marketplaceCanonicalUrl],
    ])]); ?>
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
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/public-bots.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/public-bots.css'))); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $activeSort = request('sort', 'newest');
    ?>

    
    <header class="header marketplace-header">
        <div class="wrapper">
            <div class="container">
                <div class="wrapper-content">
                    <div class="wrapper-container">
                        <div class="text-center">
                            <h1 class="title mb-3">Trading Bots Marketplace</h1>
                            <p class="mb-0 text-muted">
                                Browse, compare, and copy Marketplace bots through your own exchange account.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    
    <div class="section pt-4 pb-0">
        <div class="container">
            <div class="card-v border p-4 mb-4 card-no-hover">
                <form method="GET" action="<?php echo e(route('public-bots.index')); ?>">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="text-dark form-label">Search</label>
                            <input
                                type="search"
                                name="search"
                                class="form-control"
                                value="<?php echo e(request('search')); ?>"
                                placeholder="Search bots...">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Sort</label>
                            <select name="sort" class="form-select">
                                <option value="newest" <?php echo e($activeSort === 'newest' ? 'selected' : ''); ?>>Newest</option>
                                <option value="top_performance" <?php echo e($activeSort === 'top_performance' ? 'selected' : ''); ?>>Top Performance</option>
                                <option value="most_copied" <?php echo e($activeSort === 'most_copied' ? 'selected' : ''); ?>>Most Copied</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Exchange</label>
                            <select name="exchange" class="form-select">
                                <option value="">All Exchanges</option>
                                <?php $__currentLoopData = $exchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option
                                        value="<?php echo e($exchange->id); ?>"
                                        <?php echo e((string) request('exchange') === (string) $exchange->id ? 'selected' : ''); ?>>
                                        <?php echo e($exchange->displayLabel()); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="text-dark form-label">Type</label>
                            <select name="bot_type" class="form-select">
                                <option value="">All Types</option>
                                <?php $__currentLoopData = $botTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $botType): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option
                                        value="<?php echo e($botType); ?>"
                                        <?php echo e(request('bot_type') === $botType ? 'selected' : ''); ?>>
                                        <?php echo e(ucfirst($botType)); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <button type="submit" class="btn btn-primary ldp-btn-gradient w-100">
                                <i class="fas fa-search me-1" aria-hidden="true"></i>
                                Filter
                            </button>
                        </div>
                    </div>

                    
                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <a
                            href="<?php echo e(route('public-bots.index', array_filter([
                                'search' => request('search'),
                                'sort' => 'top_performance',
                                'exchange' => request('exchange'),
                                'bot_type' => request('bot_type'),
                            ]))); ?>"
                            class="btn btn-sm ldp-btn-gradient <?php echo e($activeSort === 'top_performance' ? 'btn-primary' : 'btn-outline-primary'); ?>">
                            <i class="fas fa-chart-line me-1" aria-hidden="true"></i>
                            Top Performance
                        </a>

                        <a
                            href="<?php echo e(route('public-bots.index', array_filter([
                                'search' => request('search'),
                                'sort' => 'most_copied',
                                'exchange' => request('exchange'),
                                'bot_type' => request('bot_type'),
                            ]))); ?>"
                            class="btn btn-sm ldp-btn-gradient <?php echo e($activeSort === 'most_copied' ? 'btn-primary' : 'btn-outline-primary'); ?>">
                            <i class="fas fa-copy me-1" aria-hidden="true"></i>
                            Most Copied
                        </a>

                        <?php if(request()->hasAny(['search', 'sort', 'exchange', 'bot_type'])): ?>
                            <a
                                href="<?php echo e(route('public-bots.index')); ?>"
                                class="btn btn-sm btn-outline-secondary ldp-btn-gradient ms-auto">
                                <i class="fas fa-times me-1" aria-hidden="true"></i>
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    
    <div class="section pt-0 marketplace-index-section">
        <div class="container">
            <div class="section-inner">
                <?php if($bots->count() > 0): ?>
                    <div class="section-body">
                        <div class="scripts-grid" id="marketplaceGrid">
                            <?php $__currentLoopData = $bots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $pnl = (float) ($bot->cumulative_pnl ?? 0)
                                        + (float) ($bot->tradingview_imported_pnl ?? 0);
                                    $trades = (int) ($bot->total_trades ?? 0)
                                        + (int) ($bot->tradingview_imported_trades_count ?? 0);
                                    $wins = (int) ($bot->total_wins ?? 0)
                                        + (int) ($bot->tradingview_imported_wins_count ?? 0);
                                    $winRate = $trades > 0 ? round(($wins / $trades) * 100, 1) : 0;
                                    $canViewMetrics = $bot->canShowPublicMetricsTo(request()->user());
                                    $previewUrl = $bot->getPreviewImageUrl();
                                    $cardFeatures = collect($bot->public_features ?? [])
                                        ->map(function ($feature) {
                                            if (is_string($feature) || is_numeric($feature)) {
                                                return trim((string) $feature);
                                            }

                                            if (is_array($feature)) {
                                                return trim(implode(', ', array_filter($feature, 'is_scalar')));
                                            }

                                            if (is_object($feature)) {
                                                return trim((string) ($feature->title
                                                    ?? $feature->label
                                                    ?? $feature->name
                                                    ?? $feature->value
                                                    ?? ''));
                                            }

                                            return '';
                                        })
                                        ->filter()
                                        ->take(3);
                                ?>

                                <article class="public-bot-script-card marketplace-bot-card">
                                    <div class="marketplace-bot-media">
                                        <a
                                            href="<?php echo e(route('public-bots.show', $bot->public_slug)); ?>"
                                            class="marketplace-bot-media-link"
                                            aria-label="View <?php echo e($bot->public_title ?: $bot->name); ?>">
                                            <?php if($previewUrl): ?>
                                                <img
                                                    src="<?php echo e($previewUrl); ?>"
                                                    alt="Preview for <?php echo e($bot->public_title ?: $bot->name); ?>"
                                                    loading="lazy">
                                            <?php else: ?>
                                                <span class="marketplace-bot-media-placeholder">
                                                    <i class="fas fa-robot" aria-hidden="true"></i>
                                                    <span>Strategy preview</span>
                                                </span>
                                            <?php endif; ?>
                                        </a>
                                    </div>

                                    <div class="marketplace-bot-identity">
                                        <div class="marketplace-bot-title-row">
                                            <h3 class="strategy-title">
                                                <a
                                                    href="<?php echo e(route('public-bots.show', $bot->public_slug)); ?>"
                                                    class="strategy-title-link">
                                                    <?php echo e($bot->public_title ?: $bot->name); ?>

                                                </a>
                                            </h3>
                                            <span
                                                class="marketplace-bot-title-mark"
                                                aria-label="Marketplace listed"
                                                title="Marketplace listed">
                                                <i class="fas fa-check" aria-hidden="true"></i>
                                            </span>
                                        </div>
                                        <?php if (! ($bot->isActive())): ?>
                                            <span class="badge bg-secondary mb-2">Not running · Copy unavailable</span>
                                        <?php endif; ?>
                                        <p>
                                            <?php echo e(\Illuminate\Support\Str::limit(
                                                trim((string) ($bot->public_short_description
                                                    ?: strip_tags((string) ($bot->public_description ?: 'Copy this Marketplace bot with your own exchange account.')))),
                                                120
                                            )); ?>

                                        </p>
                                    </div>

                                    <?php if($cardFeatures->isNotEmpty()): ?>
                                        <ul class="marketplace-bot-features" aria-label="Strategy features">
                                            <?php $__currentLoopData = $cardFeatures; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <li>
                                                    <span class="marketplace-bot-feature-mark" aria-hidden="true">
                                                        <i class="fas fa-check"></i>
                                                    </span>
                                                    <span><?php echo e(\Illuminate\Support\Str::limit($feature, 72)); ?></span>
                                                </li>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </ul>
                                    <?php endif; ?>

                                    <section class="marketplace-bot-performance" aria-label="Strategy performance">
                                        <?php if($canViewMetrics): ?>
                                            <div class="marketplace-bot-primary-metric">
                                                <span>All-time PnL</span>
                                                <div class="<?php echo e($pnl < 0 ? 'is-negative' : 'is-positive'); ?>">
                                                    <strong><?php echo e($pnl > 0 ? '+' : ''); ?><?php echo e(number_format($pnl, 2)); ?></strong>
                                                    <small>USDT</small>
                                                </div>
                                            </div>

                                            <dl class="marketplace-bot-metrics">
                                                <div class="is-win-rate">
                                                    <dt>
                                                        <span>Win rate</span>
                                                        <i class="fas fa-percentage" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd><?php echo e($winRate); ?>%</dd>
                                                </div>
                                                <div class="is-trades">
                                                    <dt>
                                                        <span>Trades</span>
                                                        <i class="fas fa-exchange-alt" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd><?php echo e($trades); ?></dd>
                                                </div>
                                                <div class="is-copiers">
                                                    <dt>
                                                        <span>Copiers</span>
                                                        <i class="fas fa-users" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd><?php echo e((int) $bot->marketplace_copiers_count); ?></dd>
                                                </div>
                                            </dl>
                                        <?php else: ?>
                                            <div class="marketplace-bot-locked">
                                                <span class="marketplace-bot-lock-icon" aria-hidden="true">
                                                    <i class="fas fa-lock"></i>
                                                </span>
                                                <div class="is-copiers">
                                                    <strong>Performance locked</strong>
                                                    <span>Sign in to view metrics and compare this strategy.</span>
                                                </div>
                                                <a href="<?php echo e(route('login')); ?>">Sign in</a>
                                            </div>

                                            <dl class="marketplace-bot-metrics is-locked">
                                                <div>
                                                    <dt>
                                                        <span>Copiers</span>
                                                        <i class="fas fa-users" aria-hidden="true"></i>
                                                    </dt>
                                                    <dd><?php echo e((int) $bot->marketplace_copiers_count); ?></dd>
                                                </div>
                                            </dl>
                                        <?php endif; ?>
                                    </section>

                                    <footer class="marketplace-bot-card-footer">
                                        <a href="<?php echo e(route('public-bots.show', $bot->public_slug)); ?>" class="btn btn-primary marketplace-bot-cta w-100">
                                            View strategy <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                        </a>
                                    </footer>
                                </article>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>

                        <?php if($bots->hasPages()): ?>
                            <div class="d-flex justify-content-center mt-5">
                                <?php echo e($bots->appends(request()->query())->links()); ?>

                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="section-body">
                        <div class="card-v border p-5 text-center card-no-hover">
                            <i class="fas fa-robot fa-3x text-muted mb-3" aria-hidden="true"></i>
                            <h4>No Marketplace bots found</h4>
                            <p class="text-muted">
                                Try adjusting your filters or check back after more bots are listed.
                            </p>
                            <a
                                href="<?php echo e(route('public-bots.index')); ?>"
                                class="btn btn-primary ldp-btn-gradient mt-3">
                                View All Marketplace Bots
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\public-bots\index.blade.php ENDPATH**/ ?>