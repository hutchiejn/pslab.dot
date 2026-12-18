<?php $__env->startSection('title', $bot->public_title ?: $bot->name); ?>


<?php
    $siteName = data_get($settings ?? null, 'general.site_name') ?: config('app.name', 'Tradeless');
    $marketplaceShareTitle = $bot->public_title ?: $bot->name;
    $marketplaceShareDescription = \Illuminate\Support\Str::limit(
        trim((string) ($bot->public_short_description
            ?: strip_tags((string) ($bot->public_description ?: 'Copy this Marketplace bot with your own exchange account.')))),
        160
    );
    $marketplaceSeoKeywords = trim((string) ($bot->public_seo_keywords ?: implode(', ', array_filter([
        ($bot->symbol ? $bot->symbol . ' trading bot' : null),
        ($bot->bot_type ? ucfirst($bot->bot_type) . ' trading bot' : null),
        'copy trading bot',
        'automated trading',
        $siteName . ' Marketplace',
    ]))));
    $marketplaceShareScreenshots = $bot->getScreenshotUrls();
    $marketplaceShareImage = $bot->getPreviewImageUrl()
        ?: ($marketplaceShareScreenshots[0] ?? null)
        ?: asset(data_get($settings ?? null, 'media.social_image', 'images/social.png'));
    $marketplaceShareUrl = route('public-bots.show', $bot->public_slug);
?>

<?php $__env->startSection('description', $marketplaceShareDescription); ?>
<?php $__env->startSection('keywords', $marketplaceSeoKeywords); ?>
<?php $__env->startSection('og_image', $marketplaceShareImage); ?>
<?php $__env->startSection('twitter_card', 'summary_large_image'); ?>
<?php $__env->startSection('canonical', $marketplaceShareUrl); ?>

<?php $__env->startPush('head'); ?>
    <?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'software','data' => [
        'name' => $marketplaceShareTitle,
        'description' => $marketplaceShareDescription,
        'category' => 'FinanceApplication',
        'os' => 'Web',
        'features' => collect($bot->public_features ?? [])->filter()->values()->all(),
        'screenshot' => $marketplaceShareImage,
        'url' => $marketplaceShareUrl,
    ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'software','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
        'name' => $marketplaceShareTitle,
        'description' => $marketplaceShareDescription,
        'category' => 'FinanceApplication',
        'os' => 'Web',
        'features' => collect($bot->public_features ?? [])->filter()->values()->all(),
        'screenshot' => $marketplaceShareImage,
        'url' => $marketplaceShareUrl,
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
        ['name' => 'Marketplace', 'url' => route('public-bots.index')],
        ['name' => $marketplaceShareTitle, 'url' => $marketplaceShareUrl],
    ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
        ['name' => 'Home', 'url' => route('home')],
        ['name' => 'Marketplace', 'url' => route('public-bots.index')],
        ['name' => $marketplaceShareTitle, 'url' => $marketplaceShareUrl],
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

<?php $__env->startPush('styles_libs'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/public-bots.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/public-bots.css'))); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $features = collect($bot->public_features ?? []);
        $previewUrl = $bot->getPreviewImageUrl();
        $screenshots = $bot->getScreenshotUrls();
        $title = $bot->public_title ?: $bot->name;
    ?>

    
    <section class="section forced-start pt-5 pb-3 script-detail-section marketplace-detail-page">
        <div class="container">
            <div class="section-header mb-4">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item">
                            <a href="<?php echo e(route('home')); ?>">Home</a>
                        </li>
                        <li class="breadcrumb-item">
                            <a href="<?php echo e(route('public-bots.index')); ?>">Marketplace</a>
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">
                            <?php echo e($title); ?>

                        </li>
                    </ol>
                </nav>

                
                <div class="row g-3 align-items-center">
                    <div class="col-12 col-lg">
                        <h1 class="item-single-title h2 mb-2"><?php echo e($title); ?></h1>

                        <div class="row row-cols-auto g-2 mb-2">
                            <div class="col">
                                <span class="badge bg-primary"><?php echo e($bot->symbol); ?></span>
                                <span class="badge bg-secondary"><?php echo e(ucfirst($bot->bot_type)); ?></span>
                                <span class="badge <?php echo e($bot->is_live ? 'bg-success' : 'bg-info'); ?>">
                                    <?php echo e($bot->is_live ? 'Live' : 'Testnet'); ?>

                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="section-body">
                <div class="row g-4">
                    
                    <div class="col-12 col-lg-8 col-xl-8 col-xxl-8">
                        
                        <div class="card-v border p-4 mb-4 card-no-hover">
                            <div class="item-single-preview marketplace-item-preview">
                                <?php if($previewUrl): ?>
                                    <div class="item-single-img">
                                        <img
                                            src="<?php echo e($previewUrl); ?>"
                                            alt="<?php echo e($title); ?> - Preview Image"
                                            loading="eager">
                                    </div>
                                <?php else: ?>
                                    <div class="item-single-img placeholder marketplace-preview-placeholder">
                                        <div class="text-center">
                                            <i class="fas fa-robot" aria-hidden="true"></i>
                                            <div class="placeholder-text">No bot preview image available</div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if(!empty($screenshots)): ?>
                                    <div class="marketplace-screenshot-grid mt-3">
                                        <?php $__currentLoopData = $screenshots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <a
                                                href="<?php echo e($screenshot); ?>"
                                                data-fancybox="itemSlide"
                                                aria-label="View screenshot <?php echo e($index + 1); ?> in full size"
                                                class="marketplace-screenshot-link">
                                                <img
                                                    src="<?php echo e($screenshot); ?>"
                                                    alt="<?php echo e($title); ?> screenshot <?php echo e($index + 1); ?>"
                                                    loading="lazy">
                                            </a>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        
                        <div class="card-v border p-4 card-no-hover script-tabs-card marketplace-tabs-card">
                            <?php echo $__env->make('public-bots.partials.performance-tabs', [
                                'bot' => $bot,
                                'features' => $features,
                                'performance' => $publicBotPerformance,
                                'copierSummary' => $publicCopierSummary,
                            ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>
                    </div>

                    
                    <div class="col-12 col-lg-4 col-xl-4 col-xxl-4 sidebar-sticky">
                        <div class="card-v border p-4 mb-4 card-no-hover">
                            <h5 class="mb-3">Configuration</h5>

                            <div class="script-info-list">
                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-coins text-purple"></i>
                                        <span>Symbol</span>
                                    </div>
                                    <div class="script-info-value">
                                        <span class="badge bg-primary"><?php echo e($bot->symbol); ?></span>
                                    </div>
                                </div>

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-building-columns text-purple"></i>
                                        <span>Exchange</span>
                                    </div>
                                    <div class="script-info-value">
                                        <?php echo e($bot->exchangeApiKey?->exchange?->displayLabel() ?: '-'); ?>

                                    </div>
                                </div>

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-chart-line text-purple"></i>
                                        <span>Market</span>
                                    </div>
                                    <div class="script-info-value">
                                        <?php echo e(ucfirst($bot->exchangeApiKey?->exchange?->marketType() ?: $bot->bot_type)); ?>

                                    </div>
                                </div>

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-wallet text-purple"></i>
                                        <span>Investment Type</span>
                                    </div>
                                    <div class="script-info-value">
                                        <?php echo e($bot->investment_type); ?>

                                    </div>
                                </div>

                                

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-gauge-high text-purple"></i>
                                        <span>Leverage</span>
                                    </div>
                                    <div class="script-info-value">
                                        <?php echo e((int) $bot->leverage); ?>x
                                    </div>
                                </div>

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-shield-halved text-purple"></i>
                                        <span>SL/TP</span>
                                    </div>
                                    <div class="script-info-value">
                                        <span class="badge <?php echo e($bot->sl_tp_active ? 'bg-success' : 'bg-secondary'); ?>">
                                            <?php echo e($bot->sl_tp_active ? 'Enabled' : 'Disabled'); ?>

                                        </span>
                                    </div>
                                </div>

                                <div class="script-info-item">
                                    <div class="script-info-label">
                                        <i class="fa-solid fa-copy text-purple"></i>
                                        <span>Copiers</span>
                                    </div>
                                    <div class="script-info-value">
                                        <?php echo e((int) $bot->marketplace_copiers_count); ?>

                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php echo $__env->make('public-bots.partials.plan-access', [
                            'publicAccessPlans' => $publicAccessPlans,
                            'publicAccessAllPlans' => $publicAccessAllPlans,
                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        
                        <div class="card-v border p-4 card-no-hover mt-4">
                            <h5 class="mb-3">
                                <i class="fa-solid fa-copy text-purple me-2" aria-hidden="true"></i>
                                Copy Bot
                            </h5>

                            <?php if(!$bot->isActive()): ?>
                                <p class="script-access-note mb-0" role="status">
                                    This bot is not currently running. Copying is unavailable until it is active again.
                                </p>
                            <?php else: ?>
                            <?php if(auth()->guard()->check()): ?>
                                <form action="<?php echo e(route('public-bots.copy', $bot->public_slug)); ?>" method="POST">
                                    <?php echo csrf_field(); ?>
                                    <button
                                        type="submit"
                                        class="btn btn-purple ldp-btn-gradient btn-sm w-100 script-action-btn">
                                        <i class="fa-solid fa-copy me-2" aria-hidden="true"></i>
                                        Copy to My Account
                                    </button>
                                </form>
                                <p class="script-access-note mb-0 mt-2">
                                    Your copy uses your own exchange account and bot configuration.
                                </p>
                            <?php else: ?>
                                <a
                                    href="<?php echo e(route('login')); ?>"
                                    class="btn btn-purple ldp-btn-gradient btn-sm w-100 script-action-btn">
                                    <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>
                                    Sign in to Copy
                                </a>
                                <p class="script-access-note mb-0 mt-2">
                                    Sign in before copying this Marketplace bot to your account.
                                </p>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        
                        <div class="card-v border p-4 card-no-hover mt-4 marketplace-share-card">
                            <h5 class="mb-3">
                                <i class="fa-solid fa-share-nodes text-purple me-2" aria-hidden="true"></i>
                                <?php echo e(lang('Share')); ?>

                            </h5>

                            <?php echo $__env->make('partials.share-buttons', [
                                'link' => $marketplaceShareUrl,
                                'title' => $marketplaceShareTitle,
                                'image' => $marketplaceShareImage,
                            ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

                            <div class="mt-3">
                                <button
                                    type="button"
                                    class="btn btn-outline-purple ldp-btn-gradient btn-sm w-100 copy-link-btn"
                                    data-link="<?php echo e($marketplaceShareUrl); ?>">
                                    <i class="fa-solid fa-copy me-2" aria-hidden="true"></i>
                                    <?php echo e(lang('Copy Link')); ?>

                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if($relatedBots->isNotEmpty()): ?>
        
        <section class="section section-start marketplace-related-section">
            <div class="container">
                <div class="card-v border p-4 card-no-hover">
                    <div class="section-header mb-4">
                        <div class="section-title mb-0">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fa-solid fa-layer-group section-title-icon text-purple"></i>
                                <h2 class="section-title-text">Related Marketplace Bots</h2>
                            </div>
                            <div class="section-title-divider"></div>
                        </div>
                    </div>

                    <div class="section-body">
                        <div class="scripts-grid">
                            <?php $__currentLoopData = $relatedBots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $related): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $relatedPreview = $related->getPreviewImageUrl();
                                ?>

                                <article class="trading-strategy-card marketplace-related-card">
                                    <a
                                        href="<?php echo e(route('public-bots.show', $related->public_slug)); ?>"
                                        class="strategy-chart-preview">
                                        <?php if($relatedPreview): ?>
                                            <img
                                                src="<?php echo e($relatedPreview); ?>"
                                                alt="<?php echo e($related->public_title ?: $related->name); ?>"
                                                class="chart-image"
                                                loading="lazy">
                                        <?php else: ?>
                                            <div class="chart-placeholder">
                                                <i class="fas fa-robot" aria-hidden="true"></i>
                                                <span>Bot Preview</span>
                                            </div>
                                        <?php endif; ?>
                                    </a>

                                    <div class="strategy-info">
                                        <h3 class="strategy-title">
                                            <a
                                                href="<?php echo e(route('public-bots.show', $related->public_slug)); ?>"
                                                class="strategy-title-link">
                                                <?php echo e($related->public_title ?: $related->name); ?>

                                            </a>
                                        </h3>

                                        <div class="mb-2 d-flex gap-2 flex-wrap">
                                            <span class="badge bg-primary"><?php echo e($related->symbol); ?></span>
                                            <span class="badge bg-secondary">
                                                <?php echo e((int) $related->marketplace_copiers_count); ?> copiers
                                            </span>
                                        </div>

                                        <div class="strategy-actions mt-auto">
                                            <a
                                                href="<?php echo e(route('public-bots.show', $related->public_slug)); ?>"
                                                class="btn btn-primary ldp-btn-gradient btn-md w-100">
                                                View Details
                                            </a>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/bot-show.js'); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.Fancybox && typeof window.Fancybox.bind === 'function') {
                window.Fancybox.bind('[data-fancybox="itemSlide"]');
            }
        });
    </script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const positionsTab = document.getElementById('marketplace-positions-tab');
            const positionsPane = document.getElementById('marketplace-positions-pane');
            let retryTimer = null;

            if (!positionsTab || !positionsPane) {
                return;
            }

            const initializeMarketplacePositionsTable = function (attempt = 0) {
                const tables = window.PerformanceTables;

                if (!tables || typeof tables.initMarketplacePositions !== 'function') {
                    if (attempt < 30) {
                        window.clearTimeout(retryTimer);
                        retryTimer = window.setTimeout(function () {
                            initializeMarketplacePositionsTable(attempt + 1);
                        }, 50);
                    }

                    return;
                }

                const table = tables.initMarketplacePositions('marketplacePositionsTable');

                if (
                    table &&
                    table.columns &&
                    typeof table.columns.adjust === 'function'
                ) {
                    window.requestAnimationFrame(function () {
                        table.columns.adjust();
                        table.draw(false);
                    });
                }
            };

            positionsTab.addEventListener('shown.bs.tab', function () {
                window.setTimeout(function () {
                    initializeMarketplacePositionsTable();
                }, 25);
            });

            if (
                positionsPane.classList.contains('show') &&
                positionsPane.classList.contains('active')
            ) {
                initializeMarketplacePositionsTable();
            }
        });
    </script>

    
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const breakdownTab = document.getElementById('marketplace-breakdown-tab');

            if (!breakdownTab) {
                return;
            }

            let retryTimer = null;

            const initializeMarketplacePerformanceTables = function (attempt = 0) {
                const tables = window.PerformanceTables;

                if (!tables || typeof tables.initFromDataAttributes !== 'function') {
                    if (attempt < 20) {
                        window.clearTimeout(retryTimer);
                        retryTimer = window.setTimeout(function () {
                            initializeMarketplacePerformanceTables(attempt + 1);
                        }, 50);
                    }

                    return;
                }

                tables.initFromDataAttributes();

                window.requestAnimationFrame(function () {
                    if (typeof tables.redrawAll === 'function') {
                        tables.redrawAll();
                    }
                });
            };

            breakdownTab.addEventListener('shown.bs.tab', function () {
                window.setTimeout(initializeMarketplacePerformanceTables, 50);
            });

            document
                .querySelectorAll('#botBreakdownTabNav button[data-bs-toggle="tab"]')
                .forEach(function (tab) {
                    tab.addEventListener('shown.bs.tab', function () {
                        window.setTimeout(initializeMarketplacePerformanceTables, 50);
                    });
                });

            initializeMarketplacePerformanceTables();
        });
    </script>

    <script>
        // Marketplace social-share copy-link handler.
        document.addEventListener('DOMContentLoaded', function () {
            const button = document.querySelector('.marketplace-share-card .copy-link-btn');

            if (!button) {
                return;
            }

            const showCopied = function () {
                if (window.toastr && typeof window.toastr.success === 'function') {
                    window.toastr.success('Link copied to clipboard.');
                    return;
                }

                const originalHtml = button.innerHTML;
                button.innerHTML = '<i class="fa-solid fa-check me-2" aria-hidden="true"></i>Copied';

                window.setTimeout(function () {
                    button.innerHTML = originalHtml;
                }, 1600);
            };

            const fallbackCopy = function (value) {
                const textarea = document.createElement('textarea');
                textarea.value = value;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();

                try {
                    document.execCommand('copy');
                    showCopied();
                } finally {
                    textarea.remove();
                }
            };

            button.addEventListener('click', function () {
                const value = button.getAttribute('data-link');

                if (!value) {
                    return;
                }

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(value)
                        .then(showCopied)
                        .catch(function () {
                            fallbackCopy(value);
                        });

                    return;
                }

                fallbackCopy(value);
            });
        });
    </script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        // Marketplace public Copiers tab loader. The endpoint returns masked fields only.
        document.addEventListener('DOMContentLoaded', function () {
            const tab = document.getElementById('marketplace-copiers-tab');
            const pane = document.getElementById('marketplace-copiers-pane');
            const container = pane ? pane.querySelector('[data-public-copiers-list]') : null;
            let loaded = false;
            let loading = false;

            if (!tab || !pane || !container) {
                return;
            }

            const renderError = function () {
                container.innerHTML = '';

                const state = document.createElement('div');
                state.className = 'public-copiers-state is-error';

                const title = document.createElement('strong');
                title.textContent = 'Unable to load copiers';

                const message = document.createElement('span');
                message.textContent = 'Switch tabs and try again.';

                state.appendChild(title);
                state.appendChild(message);
                container.appendChild(state);
            };

            const appendPage = function (html) {
                const incoming = document.createElement('div');
                incoming.innerHTML = html;

                const currentBody = container.querySelector('[data-public-copiers-body]');
                const incomingRows = incoming.querySelectorAll('[data-public-copier-row]');

                if (!currentBody || incomingRows.length === 0) {
                    return;
                }

                incomingRows.forEach(function (row) {
                    currentBody.appendChild(row);
                });

                const currentPager = container.querySelector('.public-copiers-pagination');
                const nextPager = incoming.querySelector('.public-copiers-pagination');

                if (currentPager) {
                    currentPager.remove();
                }

                if (nextPager) {
                    container.appendChild(nextPager);
                }
            };

            const loadCopiers = function (url, append) {
                if (!url || loading) {
                    return;
                }

                loading = true;
                container.setAttribute('aria-busy', 'true');

                fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Accept': 'text/html',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Copiers request failed.');
                        }

                        return response.text();
                    })
                    .then(function (html) {
                        if (append) {
                            appendPage(html);
                        } else {
                            container.innerHTML = html;
                            loaded = true;
                        }
                    })
                    .catch(function () {
                        if (!append) {
                            renderError();
                        }
                    })
                    .finally(function () {
                        loading = false;
                        container.setAttribute('aria-busy', 'false');

                        const loadMoreButton = container.querySelector('[data-public-copiers-load-more]');
                        if (loadMoreButton) {
                            loadMoreButton.disabled = false;
                        }
                    });
            };

            tab.addEventListener('shown.bs.tab', function () {
                if (!loaded) {
                    loadCopiers(tab.getAttribute('data-copiers-url'), false);
                }
            });

            container.addEventListener('click', function (event) {
                const button = event.target.closest('[data-public-copiers-load-more]');

                if (!button) {
                    return;
                }

                button.disabled = true;
                loadCopiers(button.getAttribute('data-next-url'), true);
            });

            if (pane.classList.contains('show') && pane.classList.contains('active')) {
                loadCopiers(tab.getAttribute('data-copiers-url'), false);
            }
        });
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\public-bots\show.blade.php ENDPATH**/ ?>