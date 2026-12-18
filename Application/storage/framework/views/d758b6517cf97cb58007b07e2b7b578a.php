
<?php $__env->startSection('title', $script->name); ?>
<?php $__env->startSection('og_image', $script->getPreviewImageUrl() ?: $script->getThumbnailUrl()); ?>

<?php $__env->startPush('styles_libs'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/swiper/swiper-bundle.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
<section class="section forced-start pt-5 pb-3 script-detail-section">
    <div class="container">
        <?php
            $scriptAccessState = $scriptAccessState ?? [
                'state' => 'guest',
                'label' => 'Sign in to continue',
                'description' => 'Log in to connect your plan, TradingView username, and script access.',
                'url' => route('login'),
                'icon' => 'fa-solid fa-right-to-bracket',
                'button_class' => 'btn btn-purple ldp-btn-gradient btn-sm w-100',
                'target' => null,
                'rel' => null,
                'badge_class' => 'badge-soft',
            ];
            $scriptTypeLabel = strtolower($script->getTypeLabel());
            $publicTradingviewButtonType = in_array($scriptTypeLabel, ['strategy', 'indicator'], true) ? ucfirst($scriptTypeLabel) : 'Script';
            $publicTradingviewLabel = "View {$publicTradingviewButtonType} on TradingView";
            $publicTradingviewUrl = $scriptAccessState['additional_urls']['tradingview_script_url'] ?? null;
            $publicChartUrl = $scriptAccessState['additional_urls']['chart_url'] ?? ($script->chart_url ? tradingviewAffiliateUrl($script->chart_url) : null);
        ?>
        <div class="section-header mb-4">
            
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?php echo e(route('home')); ?>"><?php echo e(lang('Home')); ?></a></li>
                    <li class="breadcrumb-item"><a href="<?php echo e(route('scripts.index')); ?>"><?php echo e(lang('Scripts')); ?></a></li>
                    <?php if($script->category && strtolower($script->category->name) !== 'general'): ?>
                    <li class="breadcrumb-item"><a href="<?php echo e(route('scripts.index', ['category' => $script->category->id])); ?>"><?php echo e($script->category->name); ?></a></li>
                    <?php endif; ?>
                    <li class="breadcrumb-item active" aria-current="page"><?php echo e($script->name); ?></li>
                </ol>
            </nav>

            
            <div class="row g-3 align-items-center">
                <div class="col-12 col-lg">
                    <h1 class="item-single-title h2 mb-2"><?php echo e($script->name); ?></h1>
                    <div class="row row-cols-auto g-2 mb-2">
                        <div class="col">
                            
                            <?php if($script->market): ?>
                            <span class="badge <?php echo e($script->getMarketBadgeClass()); ?>"><?php echo e($script->market->name); ?></span>
                            <?php endif; ?>
                            
                            
                            <?php if($script->category && strtolower($script->category->name) !== 'general'): ?>
                            <span class="badge bg-secondary"><?php echo e($script->category->name); ?></span>
                            <?php endif; ?>
                            
                            
                            <span class="badge <?php echo e($script->getTypeBadgeClass()); ?>"><?php echo e($script->getTypeLabel()); ?></span>
                        </div>
                    </div>

                </div>
                <div class="col-12 col-lg-auto">
                    <div class="row g-3">
                        <?php if($publicTradingviewUrl): ?>
                        <div class="col-auto">
                            <a href="<?php echo e($publicTradingviewUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-purple ldp-btn-gradient btn-md px-3" aria-label="<?php echo e($publicTradingviewLabel); ?> <?php echo e($script->name); ?>">
                                <i class="fas fa-chart-line" aria-hidden="true" style="color: #ffffff !important;"></i>
                                <span class="ms-1"><?php echo e($publicTradingviewLabel); ?></span>
                            </a>
                        </div>
                        <?php endif; ?>
                        <?php if($publicChartUrl): ?>
                        <div class="col-auto">
                            <a href="<?php echo e($publicChartUrl); ?>" target="_blank" class="btn btn-purple ldp-btn-gradient btn-md px-3" aria-label="<?php echo e(lang('view_chart', 'general')); ?> <?php echo e($script->name); ?>">
                                <i class="fas fa-chart-line" aria-hidden="true" style="color: #ffffff !important;"></i>
                                <span class="ms-1"><?php echo e(lang('view_chart', 'general')); ?></span>
                            </a>
                        </div>
                        <?php endif; ?>
                        <?php if(auth()->guard('admin')->check()): ?>
                        <div class="col-auto">
                            <a href="<?php echo e(route('admin.scripts.edit', $script->id)); ?>" class="btn btn-warning btn-md px-3" aria-label="<?php echo e(lang('edit', 'general')); ?> <?php echo e($script->name); ?>">
                                <i class="fa-solid fa-edit" aria-hidden="true"></i>
                                <span class="ms-1"><?php echo e(lang('edit', 'general')); ?></span>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="section-body">
            <div class="row g-4">
                
                <div class="col-12 col-lg-8 col-xl-8 col-xxl-8">
                    
                    <div class="card-v border p-4 mb-4 card-no-hover">
                        <div class="item-single-preview">
                            <?php if($script->preview_image): ?>
                            <div class="item-single-img">
                                <img src="<?php echo e($script->getPreviewImageUrl()); ?>" alt="<?php echo e($script->name); ?> - Preview Image" loading="eager" />
                            </div>
                            <?php elseif($script->thumbnail): ?>
                            <div class="item-single-img">
                                <img src="<?php echo e($script->getThumbnailUrl()); ?>" alt="<?php echo e($script->name); ?> - Thumbnail" loading="eager" />
                            </div>
                            <?php else: ?>
                            
                            <div class="item-single-img placeholder">
                                <div class="text-center">
                                    <i class="fa-regular fa-image" aria-hidden="true"></i>
                                    <div class="placeholder-text"><?php echo e(lang('No preview image available')); ?></div>
                                </div>
                            </div>
                            <?php endif; ?>

                            
                            <?php if($script->hasScreenshots()): ?>
                            <div class="item-swiper mt-3 mb-4">
                                <div class="swiper-actions">
                                    <button type="button" id="itemSwiperPrev" aria-label="Previous screenshot">
                                        <i class="fa fa-chevron-left" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="swiper">
                                    <div class="swiper-wrapper">
                                        <?php $__currentLoopData = $script->getScreenshotUrls(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <div class="swiper-slide">
                                            <a href="<?php echo e($screenshot); ?>" data-fancybox="itemSlide" aria-label="View screenshot <?php echo e($index + 1); ?> in full size">
                                                <img src="<?php echo e($screenshot); ?>" alt="<?php echo e($script->name); ?> - Screenshot <?php echo e($index + 1); ?>" loading="lazy" />
                                            </a>
                                        </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                </div>
                                <div class="swiper-actions">
                                    <button type="button" id="itemSwiperNext" aria-label="Next screenshot">
                                        <i class="fa fa-chevron-right" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>

                            
                            <?php if($script->isPaid()): ?>
                            <div class="item-badge item-badge-sale" role="status" aria-label="Premium script">
                                <i class="fa-solid fa-tag me-1" aria-hidden="true"></i>
                                <?php echo e(lang('Premium')); ?>

                            </div>
                            <?php else: ?>
                            <div class="item-badge item-badge-free" role="status" aria-label="Free script">
                                <i class="fa-regular fa-heart me-1" aria-hidden="true"></i>
                                <?php echo e(lang('Free')); ?>

                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-v border p-4 card-no-hover script-tabs-card">
                        
                        <ul class="nav nav-tabs nav-tabs-purple mb-4" id="scriptTabs" role="tablist" aria-label="Script information tabs">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab" aria-controls="overview" aria-selected="true" aria-label="Overview tab">
                                    <i class="fa-solid fa-info-circle me-2" aria-hidden="true"></i><?php echo e(lang('Overview')); ?>

                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="features-tab" data-bs-toggle="tab" data-bs-target="#features" type="button" role="tab" aria-controls="features" aria-selected="false" aria-label="Features tab">
                                    <i class="fa-solid fa-star me-2" aria-hidden="true"></i><?php echo e(lang('Features')); ?>

                                </button>
                            </li>
                            <?php if($script->upload_path): ?>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button" role="tab" aria-controls="performance" aria-selected="false" aria-label="Performance tab">
                                    <i class="fa-solid fa-chart-line me-2" aria-hidden="true"></i><?php echo e(lang('Performance')); ?>

                                </button>
                            </li>
                            <?php endif; ?>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="settings-tab" data-bs-toggle="tab" data-bs-target="#settings" type="button" role="tab" aria-controls="settings" aria-selected="false" aria-label="Settings tab">
                                    <i class="fa-solid fa-cog me-2" aria-hidden="true"></i><?php echo e(lang('Settings')); ?>

                                </button>
                            </li>
                        </ul>

                        
                        <div class="tab-content" id="scriptTabsContent">
                            <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab">
                                
                                <div class="quick-info-section mb-4">
                                    <h5 class="mb-3">
                                        <i class="fa-solid fa-info-circle text-purple me-2"></i><?php echo e(lang('Quick Info')); ?>

                                    </h5>
                                    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-tag text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label"><?php echo e(lang('Type')); ?></div>
                                                    <div class="quick-info-value"><?php echo e($script->getTypeLabel()); ?></div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php if($script->category && strtolower($script->category->name) !== 'general'): ?>
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-folder text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label"><?php echo e(lang('Category')); ?></div>
                                                    <div class="quick-info-value"><?php echo e($script->category->name); ?></div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if($script->instrument): ?>
                                        <div class="col">
                                            <div class="quick-info-card">
                                                <i class="fa-solid fa-coins text-purple"></i>
                                                <div class="quick-info-content">
                                                    <div class="quick-info-label"><?php echo e(lang('Instrument')); ?></div>
                                                    <div class="quick-info-value"><?php echo e($script->instrument); ?></div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                
                                <?php if($script->description): ?>
                                <div class="description-section">
                                    <h5 class="mb-3">
                                        <i class="fa-solid fa-file-lines text-purple me-2"></i><?php echo e(lang('Description')); ?>

                                    </h5>
                                    <div class="item-single-paragraph">
                                        <?php echo $script->description; ?>

                                    </div>
                                </div>
                                <?php endif; ?>

                                
                                <?php if($script->backtesting_info || ($script->win_rate || $script->profit_factor || $script->total_trades)): ?>
                                <div class="backtesting-section mt-4">
                                    <div class="performance-metrics">
                                        <div class="performance-section">
                                            <div class="section-head">
                                                <div class="section-icon">
                                                    <i class="fa-solid fa-flask fw-bold"></i>
                                                </div>
                                                <div>
                                                    <p class="section-title"><?php echo e(lang('Backtesting Information')); ?></p>
                                                    <p class="section-sub"><?php echo e(lang('Historical performance metrics')); ?></p>
                                                </div>
                                            </div>
                                            
                                            
                                            <?php if($script->win_rate || $script->profit_factor || $script->total_trades): ?>
                                            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3 mt-3">
                                                <?php if($script->win_rate): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="good">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Win Rate')); ?></div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-good"><?php echo e(number_format($script->win_rate, 2)); ?></span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if($script->profit_factor): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="violet">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Profit Factor')); ?></div>
                                                            <span class="metric-value color-violet"><?php echo e(number_format($script->profit_factor, 3)); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if($script->return_on_initial_capital): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="good">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Total Return')); ?></div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-good"><?php echo e(number_format($script->return_on_initial_capital, 2)); ?></span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if($script->max_equity_dd_pct): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="bad">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Max Drawdown')); ?></div>
                                                            <div class="d-flex align-items-baseline">
                                                                <span class="metric-value color-bad"><?php echo e(number_format($script->max_equity_dd_pct, 2)); ?></span>
                                                                <span class="metric-unit">%</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if($script->total_trades): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="info">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Total Trades')); ?></div>
                                                            <span class="metric-value color-info"><?php echo e(number_format($script->total_trades)); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if($script->timeframe): ?>
                                                <div class="col">
                                                    <div class="metric-card" data-tone="warn">
                                                        <div class="metric-card-content">
                                                            <div class="metric-label"><?php echo e(lang('Timeframe')); ?></div>
                                                            <span class="metric-value color-warn"><?php echo e($script->timeframe); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                            
                                            
                                            <?php if($script->backtesting_info): ?>
                                            <div class="backtesting-content mt-4 p-3 border rounded" style="background: rgba(139, 92, 246, 0.05); border-color: rgba(139, 92, 246, 0.2) !important;">
                                                <?php echo nl2br(e($script->backtesting_info ?? '')); ?>

                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                
                                <?php
                                    $prosCons = $script->getProsCons();
                                    $whoItsFor = $script->getWhoItsFor();
                                    $notFor = $script->getNotFor();
                                    $ctaCopy = $script->getMarketplaceCta();
                                    $warningLevel = $script->getWarningLevel();
                                ?>

                                <?php if((count($prosCons['pros']) > 0) || (count($prosCons['cons']) > 0) || (count($whoItsFor) > 0) || (count($notFor) > 0) || $ctaCopy || $script->important_note): ?>
                                <div class="pros-cons-section mt-4">
                                    
                                    <?php if(count($prosCons['pros']) > 0 || count($prosCons['cons']) > 0): ?>
                                    <div class="row g-4 mb-4">
                                        
                                        <?php if(count($prosCons['pros']) > 0): ?>
                                        <div class="col-12 col-md-6">
                                            <div class="pros-card">
                                                <h5 class="mb-3">
                                                    <i class="fa-solid fa-thumbs-up text-success me-2" aria-hidden="true"></i><?php echo e(lang('Pros')); ?>

                                                </h5>
                                                <ul class="pros-list">
                                                    <?php $__currentLoopData = $prosCons['pros']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pro): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <li>
                                                        <i class="fa-solid fa-check-circle text-success me-2" aria-hidden="true"></i>
                                                        <span><?php echo e($pro); ?></span>
                                                    </li>
                                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                </ul>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        
                                        <?php if(count($prosCons['cons']) > 0): ?>
                                        <div class="col-12 col-md-6">
                                            <div class="cons-card">
                                                <h5 class="mb-3">
                                                    <i class="fa-solid fa-thumbs-down text-danger me-2" aria-hidden="true"></i><?php echo e(lang('Cons')); ?>

                                                </h5>
                                                <ul class="cons-list">
                                                    <?php $__currentLoopData = $prosCons['cons']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $con): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <li>
                                                        <i class="fa-solid fa-times-circle text-danger me-2" aria-hidden="true"></i>
                                                        <span><?php echo e($con); ?></span>
                                                    </li>
                                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                </ul>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>

                                    
                                    <?php if(count($whoItsFor) > 0): ?>
                                    <div class="who-its-for-section mb-4">
                                        <h5 class="mb-3">
                                            <i class="fa-solid fa-user-check text-primary me-2" aria-hidden="true"></i><?php echo e(lang('Best for who')); ?>

                                        </h5>
                                        <ul class="who-its-for-list">
                                            <?php $__currentLoopData = $whoItsFor; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <li>
                                                <i class="fa-solid fa-arrow-right text-primary me-2" aria-hidden="true"></i>
                                                <span><?php echo e($item); ?></span>
                                            </li>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </ul>
                                    </div>
                                    <?php endif; ?>

                                    
                                    <?php if(count($notFor) > 0): ?>
                                    <div class="not-for-section mb-4">
                                        <h5 class="mb-3">
                                            <i class="fa-solid fa-user-xmark text-warning me-2" aria-hidden="true"></i><?php echo e(lang('Not For')); ?>

                                        </h5>
                                        <ul class="not-for-list">
                                            <?php $__currentLoopData = $notFor; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <li>
                                                <i class="fa-solid fa-exclamation-triangle text-warning me-2" aria-hidden="true"></i>
                                                <span><?php echo e($item); ?></span>
                                            </li>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </ul>
                                    </div>
                                    <?php endif; ?>

                                    
                                    <?php if($ctaCopy): ?>
                                    <div class="marketplace-cta-section mb-4">
                                        <div class="alert alert-<?php echo e($warningLevel === 'high' ? 'danger' : ($warningLevel === 'medium' ? 'warning' : 'info')); ?> d-flex align-items-start">
                                            <i class="fa-solid fa-<?php echo e($warningLevel === 'high' ? 'exclamation-triangle' : 'info-circle'); ?> me-3 mt-1" aria-hidden="true"></i>
                                            <div>
                                                <strong><?php echo e(lang('Strategy Profile:')); ?></strong>
                                                <p class="mb-0 mt-2"><?php echo e($ctaCopy); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                    
                                    <?php if($script->important_note): ?>
                                    <div class="important-note-section">
                                        <div class="alert alert-info d-flex align-items-start">
                                            <i class="fa-solid fa-info-circle me-3 mt-1" aria-hidden="true"></i>
                                            <div>
                                                <strong><?php echo e(lang('Important Note:')); ?></strong>
                                                <p class="mb-0 mt-2"><?php echo e($script->important_note); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="tab-pane fade" id="features" role="tabpanel" aria-labelledby="features-tab">
                                <?php if($script->features && count((array)$script->features) > 0): ?>
                                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
                                    <?php
                                        // Extended icon pool to prevent repetition
                                        $featureIcons = [
                                            'fa-check-circle', 'fa-star', 'fa-bolt', 'fa-shield-alt', 'fa-rocket', 'fa-gem',
                                            'fa-chart-line', 'fa-bullseye', 'fa-trophy', 'fa-fire', 'fa-crown', 'fa-medal',
                                            'fa-lightbulb', 'fa-magic', 'fa-cog', 'fa-sliders', 'fa-gauge-high', 'fa-crosshairs',
                                            'fa-brain', 'fa-atom', 'fa-fingerprint', 'fa-microchip', 'fa-network-wired', 'fa-cube'
                                        ];
                                        $usedIcons = [];
                                        $iconIndex = 0;
                                    ?>
                                    <?php $__currentLoopData = (array)$script->features; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <div class="col">
                                        <div class="feature-card">
                                            <div class="feature-icon">
                                                <?php
                                                    // Get next unused icon, or use a unique one if all are used
                                                    if ($iconIndex < count($featureIcons)) {
                                                        $currentIcon = $featureIcons[$iconIndex];
                                                    } else {
                                                        // Fallback to default icon if we run out
                                                        $currentIcon = 'fa-circle-check';
                                                    }
                                                ?>
                                                <i class="fa-solid <?php echo e($currentIcon); ?>"></i>
                                            </div>
                                            <div class="feature-text">
                                                <?php if(is_string($feature)): ?>
                                                    <?php echo e($feature); ?>

                                                <?php elseif(is_numeric($feature)): ?>
                                                    <?php echo e($feature); ?>

                                                <?php elseif(is_array($feature)): ?>
                                                    <?php echo e(implode(', ', array_filter($feature, fn($v) => is_string($v) || is_numeric($v)))); ?>

                                                <?php elseif(is_object($feature)): ?>
                                                    <?php echo e($feature->title ?? $feature->label ?? $feature->name ?? $feature->value ?? ''); ?>

                                                <?php else: ?>
                                                    
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php $iconIndex++; ?>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                                <?php else: ?>
                                <div class="empty-state">
                                    <i class="fa-regular fa-star"></i>
                                    <p><?php echo e(lang('No features available for this script.')); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="tab-pane fade" id="performance" role="tabpanel" aria-labelledby="performance-tab">
                                <?php echo $__env->make('scripts.partials.performance-tab', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                            </div>

                            <div class="tab-pane fade" id="settings" role="tabpanel" aria-labelledby="settings-tab">
                                <?php if($script->settings && isset($script->settings->name) && is_array($script->settings->name) && count($script->settings->name) > 0): ?>
                                    <div class="settings-metrics-wrapper">
                                        <?php $__currentLoopData = $script->settings->name; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $settingName): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php
                                                $settingValue = $script->settings->value[$index] ?? '';
                                            ?>
                                            <div class="settings-metric-item">
                                                <div class="metric-content">
                                                    <div class="metric-label">
                                                        <i class="fa-solid fa-cog me-2"></i>
                                                        <span><?php echo e($settingName); ?></span>
                                                    </div>
                                                    <div class="metric-value">
                                                        <?php echo e($settingValue); ?>

                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                <?php else: ?>
                                <div class="empty-state">
                                    <i class="fa-regular fa-cog"></i>
                                    <p><?php echo e(lang('No settings available for this script.')); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                
                <div class="col-12 col-lg-4 col-xl-4 col-xxl-4 sidebar-sticky">
                    <div class="card-v border p-4 mb-4 card-no-hover">
                        <h5 class="mb-3"><?php echo e(lang('Script Information')); ?></h5>
                        <div class="script-info-list">
                            
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-tag text-purple"></i>
                                    <span><?php echo e(lang('Type')); ?></span>
                                </div>
                                <div class="script-info-value">
                                    <span class="badge <?php echo e($script->getTypeBadgeClass()); ?>"><?php echo e($script->getTypeLabel()); ?></span>
                                </div>
                            </div>
                            
                            
                            <?php if($script->category && strtolower($script->category->name) !== 'general'): ?>
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-folder text-purple"></i>
                                    <span><?php echo e(lang('Category')); ?></span>
                                </div>
                                <div class="script-info-value">
                                    <a href="<?php echo e($script->category->getLink()); ?>" class="category-link"><?php echo e($script->category->name); ?></a>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            
                            <?php if($script->market): ?>
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-chart-line text-purple"></i>
                                    <span><?php echo e(lang('Market')); ?></span>
                                </div>
                                <div class="script-info-value">
                                    <span class="badge <?php echo e($script->getMarketBadgeClass()); ?>"><?php echo e($script->market->name); ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            
                            <?php if($script->instrument): ?>
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-coins text-purple"></i>
                                    <span><?php echo e(lang('Instrument')); ?></span>
                                </div>
                                <div class="script-info-value">
                                    <?php echo e($script->instrument); ?>

                                </div>
                            </div>
                            <?php endif; ?>
                            
                            
                            <?php if($script->coins && count($script->getCoinsList()) > 0): ?>
                            <div class="script-info-item">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-coins text-purple"></i>
                                    <span><?php echo e(lang('Coins')); ?></span>
                                </div>
                                <div class="script-info-value">
                                    <div class="coin-badges">
                                        <?php $__currentLoopData = $script->getCoinsList(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $coin): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <span class="coin-badge"><?php echo e($coin); ?></span>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if(($availablePlans ?? collect())->isNotEmpty()): ?>
                            <div class="script-info-item script-info-item-plans">
                                <div class="script-info-label">
                                    <i class="fa-solid fa-layer-group text-purple"></i>
                                    <span><?php echo e(lang('Available In Plans')); ?></span>
                                </div>
                                <div class="script-info-value script-info-value-plans">
                                    <div class="coin-badges">
                                        <?php $__currentLoopData = $availablePlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $availablePlan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <span class="coin-badge"><?php echo e($availablePlan->name); ?></span>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        
                        <div class="script-action-buttons mt-4">
                            <?php if($publicTradingviewUrl): ?>
                            <a href="<?php echo e($publicTradingviewUrl); ?>"
                               class="btn btn-purple ldp-btn-gradient btn-sm w-100 script-action-btn"
                               target="_blank"
                               rel="noopener noreferrer">
                                <i class="fa-solid fa-chart-line me-2"></i><?php echo e($publicTradingviewLabel); ?>

                            </a>
                            <?php else: ?>
                            
                            <a href="<?php echo e(tradingviewAffiliateUrl($scriptAccessState['url'])); ?>"
                               class="<?php echo e($scriptAccessState['button_class']); ?> script-action-btn"
                               <?php if(!empty($scriptAccessState['target'])): ?> target="<?php echo e($scriptAccessState['target']); ?>" <?php endif; ?>
                               <?php if(!empty($scriptAccessState['rel'])): ?> rel="<?php echo e($scriptAccessState['rel']); ?>" <?php endif; ?>>
                                <i class="<?php echo e($scriptAccessState['icon']); ?> me-2"></i><?php echo e($scriptAccessState['label']); ?>

                            </a>
                            <?php endif; ?>

                            
                            <?php if($publicChartUrl): ?>
                            <a href="<?php echo e($publicChartUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-purple btn-sm w-100 script-action-btn <?php echo e($scriptAccessState['state'] === 'open' ? '' : 'mt-2'); ?>">
                                <i class="fa-solid fa-chart-line me-2"></i>View Live Chart on TradingView
                            </a>
                            <?php endif; ?>
                            <p class="script-access-note mb-0 mt-2"><?php echo e($scriptAccessState['description']); ?></p>
                        </div>
                    </div>

                    <div class="card-v border p-4 card-no-hover">
                        <h5 class="mb-3">
                            <i class="fa-solid fa-share-nodes text-purple me-2"></i><?php echo e(lang('Share')); ?>

                        </h5>
                        <?php echo $__env->make('partials.share-buttons', ['link' => $script->getUrl()], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        
                        
                        <div class="mt-3">
                            <button type="button" class="btn btn-outline-purple ldp-btn-gradient btn-sm w-100 copy-link-btn" data-link="<?php echo e(url($script->getUrl())); ?>">
                                <i class="fa-solid fa-copy me-2"></i><?php echo e(lang('Copy Link')); ?>

                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


<?php if($relatedScripts->count() > 0): ?>
<section class="section section-start">
    <div class="container">
        <div class="card-v border p-4 card-no-hover">
            <div class="section-header mb-4">
                <div class="section-title mb-0">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-layer-group section-title-icon text-purple"></i>
                        <h2 class="section-title-text"><?php echo e(lang('Related Scripts')); ?></h2>
                    </div>
                    <div class="section-title-divider"></div>
                </div>
            </div>
            <div class="section-body">
                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" id="relatedScriptsGrid">
                    <?php $__currentLoopData = $relatedScripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $relatedScript): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="col">
                        <?php echo $__env->make('scripts.partials.script-card', ['script' => $relatedScript], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
                
                
                <div class="text-center mt-4">
                    <a href="<?php echo e(route('scripts.index')); ?>" class="btn ldp-btn-gradient btn-lg px-5">
                        <?php echo e(lang('View All Scripts')); ?> <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
<?php else: ?>

<section class="section section-start">
    <div class="container">
        <div class="card-v border p-4 card-no-hover">
            <div class="section-header mb-4">
                <div class="section-title mb-0">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-layer-group section-title-icon text-purple"></i>
                        <h2 class="section-title-text"><?php echo e(lang('Related Scripts')); ?></h2>
                    </div>
                    <div class="section-title-divider"></div>
                </div>
            </div>
            <div class="section-body">
                <div class="related-scripts-empty-state">
                    <i class="fa-regular fa-folder-open"></i>
                    <h4><?php echo e(lang('No Related Scripts Found')); ?></h4>
                    <p><?php echo e(lang('There are currently no related scripts available for this item.')); ?></p>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>


<?php echo $__env->make('scripts.partials.setup-section', ['hideInteractiveElements' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>


<?php echo $__env->make('scripts.partials.strategy-cta-section', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>


<?php echo $__env->make('landing.partials.faq', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<div class="copy-toast-container toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;">
    <div id="copyToast" class="toast align-items-center" role="alert" aria-live="polite" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fa-solid fa-check-circle me-2"></i><?php echo e(lang('Link copied to clipboard!')); ?>

            </div>
            <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>


<?php if(auth()->guard()->guest()): ?>
<div class="ldp-modal" id="guestPerformanceModal" role="dialog" aria-labelledby="guestModalTitle" aria-modal="true" style="display: none;">
  <div class="ldp-modal-backdrop"></div>
  <div class="ldp-modal-content ldp-glass" role="document" style="max-width: 500px;">
    <button type="button" class="ldp-modal-close" data-modal-close aria-label="Close modal">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <line x1="18" y1="6" x2="6" y2="18"></line>
        <line x1="6" y1="6" x2="18" y2="18"></line>
      </svg>
    </button>
    
    <div class="ldp-modal-header text-center">
      <div class="mb-3">
        <i class="fas fa-lock fa-3x text-primary"></i>
      </div>
      <h2 id="guestModalTitle" class="h4 fw-semibold mb-3"><?php echo e(lang('Unlock Custom Performance Metrics')); ?></h2>
      <p class="text-muted mb-3"><?php echo e(lang('Sign up or log in to recalculate strategy performance using your own order size, leverage, and custom settings.')); ?></p>
    </div>
    
    <div class="ldp-modal-body">
      <div class="d-grid gap-2">
        <a href="<?php echo e(route('register')); ?>" class="btn ldp-btn-gradient btn-lg">
          <i class="fas fa-user-plus me-2"></i><?php echo e(lang('Create Free Account')); ?>

        </a>
        <a href="<?php echo e(route('login')); ?>" class="btn btn-outline-primary btn-lg">
          <i class="fas fa-sign-in-alt me-2"></i><?php echo e(lang('Log In')); ?>

        </a>
      </div>
      
      <div class="text-center mt-3">
        <a href="javascript:void(0)" class="text-decoration-underline" data-modal-close style="cursor: pointer;">
          <?php echo e(lang('Continue Viewing Default')); ?>

        </a>
      </div>
      
      <div class="text-center mt-2">
        <small class="text-muted"><?php echo e(lang('You can still view the default performance metrics above.')); ?></small>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/swiper/swiper-bundle.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/chartjs/chart.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/user.js'); ?>
    <?php
        $metaPixelViewContentPayload = [
            'content_ids' => [$script->id],
            'content_name' => $script->name,
            'content_type' => 'product',
            'currency' => strtoupper((string) (settings('currency')->code ?? '')),
        ];
    ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof window.trackMetaPixelEvent !== 'function') {
                return;
            }

            window.trackMetaPixelEvent('ViewContent', <?php echo json_encode($metaPixelViewContentPayload, 15, 512) ?>);
        });
    </script>
<?php $__env->stopPush(); ?>


<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\view.blade.php ENDPATH**/ ?>