<?php
    $scriptCardChartUrl = $script->script_access_state['additional_urls']['chart_url'] ?? null;
?>


<div class="card h-100 border-0 shadow-sm script-card-modern overflow-hidden">
    <div class="position-relative script-preview-container">
        <!-- Main Preview Image -->
        <?php if($script->preview_image): ?>
        <a href="<?php echo e($script->getUrl()); ?>">
            <img src="<?php echo e($script->getPreviewImageUrl()); ?>" 
                 class="card-img-top script-main-preview" 
                 alt="<?php echo e($script->name); ?>" 
                 style="height: 200px; object-fit: cover;">
        </a>
        <?php elseif($script->thumbnail): ?>
        <a href="<?php echo e($script->getUrl()); ?>">
            <img src="<?php echo e($script->getThumbnailUrl()); ?>" 
                 class="card-img-top script-main-preview" 
                 alt="<?php echo e($script->name); ?>" 
                 style="height: 200px; object-fit: cover;">
        </a>
        <?php else: ?>
        <div class="card-img-top script-main-preview" 
             style="height: 200px; background: #8b5cf6; display: flex; align-items: center; justify-content: center;">
            <i class="fas fa-chart-line text-white" style="font-size: 3rem; opacity: 0.8;"></i>
        </div>
        <?php endif; ?>
        
        <!-- Screenshot Thumbnails Overlay -->
        <?php if($script->hasScreenshots()): ?>
        <div class="script-screenshots-overlay">
            <div class="d-flex gap-2 p-3">
                <?php $__currentLoopData = array_slice($script->getScreenshotUrls(), 0, 6); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="screenshot-thumb <?php echo e($index >= 5 ? 'screenshot-more' : ''); ?>" 
                     style="width: 50px; height: 50px; border: 2px solid rgba(255,255,255,0.8); border-radius: 4px; overflow: hidden; background: #000; cursor: pointer;">
                    <img src="<?php echo e($screenshot); ?>" 
                         alt="Screenshot <?php echo e($index + 1); ?>" 
                         style="width: 100%; height: 100%; object-fit: cover; opacity: 0.9;">
                    <?php if($index == 5 && count($script->getScreenshotUrls()) > 6): ?>
                    <div class="screenshot-count-overlay">
                        +<?php echo e(count($script->getScreenshotUrls()) - 5); ?>

                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Status Badge -->
        <div class="position-absolute top-0 end-0 m-2">
            <?php if($script->isPaid()): ?>
            <span class="badge bg-success px-2 py-1" style="font-size: 0.75rem;">
                <i class="fas fa-star me-1"></i>Premium
            </span>
            <?php else: ?>
            <span class="badge bg-primary px-2 py-1" style="font-size: 0.75rem;">
                <i class="fas fa-gift me-1"></i>Free
            </span>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Card Body -->
    <div class="card-body d-flex flex-column" style="padding: 1.25rem;">
        <!-- Type and Category Badges -->
        <div class="mb-2 d-flex gap-2 flex-wrap">
            <span class="badge <?php echo e($script->getTypeBadgeClass()); ?>" style="font-size: 0.75rem; font-weight: 600;">
                <?php echo e($script->getTypeLabel()); ?>

            </span>
            <?php if($script->category && strtolower($script->category->name) !== 'general'): ?>
            <span class="badge bg-secondary" style="font-size: 0.75rem; font-weight: 600;">
                <?php echo e($script->category->name); ?>

            </span>
            <?php endif; ?>
        </div>
        
        <!-- Plan Availability Indicator -->
        <div class="mb-2">
            <?php if (isset($component)) { $__componentOriginal7d085d1f474736cbac6ad2a9570add8e = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal7d085d1f474736cbac6ad2a9570add8e = $attributes; } ?>
<?php $component = App\View\Components\ScriptPlanIndicator::resolve(['script' => $script,'size' => 'sm','showTooltip' => true] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('script-plan-indicator'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\App\View\Components\ScriptPlanIndicator::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal7d085d1f474736cbac6ad2a9570add8e)): ?>
<?php $attributes = $__attributesOriginal7d085d1f474736cbac6ad2a9570add8e; ?>
<?php unset($__attributesOriginal7d085d1f474736cbac6ad2a9570add8e); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal7d085d1f474736cbac6ad2a9570add8e)): ?>
<?php $component = $__componentOriginal7d085d1f474736cbac6ad2a9570add8e; ?>
<?php unset($__componentOriginal7d085d1f474736cbac6ad2a9570add8e); ?>
<?php endif; ?>
        </div>
        
        <!-- Title -->
        <h6 class="card-title mb-2" style="font-weight: 700; line-height: 1.4; min-height: 2.8em;">
            <a href="<?php echo e($script->getUrl()); ?>" class="text-decoration-none text-dark" style="color: inherit !important;">
                <?php echo e(Str::limit($script->name, 50)); ?>

            </a>
        </h6>
        
        <!-- Short Description -->
        <?php if($script->short_description): ?>
        <p class="card-text text-muted mb-3" style="font-size: 0.85rem; line-height: 1.4; min-height: 2.8em;">
            <?php echo e(Str::limit($script->short_description, 80)); ?>

        </p>
        <?php endif; ?>
        
        <!-- Meta Info -->
        <div class="mt-auto pt-2 border-top" style="border-color: #e9ecef !important;">
            <?php if($script->instrument): ?>
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-coins me-2" style="width: 16px; color: #8b5cf6;"></i>
                <span><?php echo e(Str::limit($script->instrument, 30)); ?></span>
            </div>
            <?php endif; ?>
            
            <?php if($script->timeframe): ?>
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-clock me-2" style="width: 16px; color: #17a2b8;"></i>
                <span><?php echo e($script->timeframe); ?></span>
            </div>
            <?php endif; ?>
            
            <?php if($script->coins && count($script->getCoinsList()) > 0): ?>
            <div class="d-flex align-items-center text-muted small mb-2" style="font-size: 0.8rem;">
                <i class="fas fa-coins me-2" style="width: 16px; color: #ffc107;"></i>
                <span title="<?php echo e(implode(', ', $script->getCoinsList())); ?>">
                    <?php echo e(implode(', ', array_slice($script->getCoinsList(), 0, 2))); ?><?php echo e(count($script->getCoinsList()) > 2 ? '...' : ''); ?>

                </span>
            </div>
            <?php endif; ?>
            
            <!-- Performance Metrics -->
            <?php
                $hasMetrics = $script->total_trades !== null || 
                             $script->win_rate !== null || 
                             $script->profit_factor !== null ||
                             $script->overall_profit !== null ||
                             $script->average_profit !== null ||
                             $script->wins !== null ||
                             $script->losses !== null ||
                             $script->average_trade_duration !== null ||
                             $script->highest_holding_position !== null;
            ?>
            
            <?php if($hasMetrics): ?>
                <div class="mt-3 pt-2 border-top" style="border-color: #e9ecef !important;">
                    <div class="performance-metrics-compact">
                        <?php if($script->overall_profit !== null): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Overall Profit:</span>
                                <span class="fw-bold" style="color: #a78bfa;"><?php echo e(number_format($script->overall_profit, 2)); ?> USDT</span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->win_rate !== null): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Win Rate:</span>
                                <span class="fw-bold text-success"><?php echo e(number_format($script->win_rate, 2)); ?>%</span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->total_trades !== null): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Total Trades:</span>
                                <span class="fw-bold"><?php echo e(number_format($script->total_trades)); ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->profit_factor !== null): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.8rem;">
                                <span class="text-muted">Profit Factor:</span>
                                <span class="fw-bold text-success"><?php echo e(number_format($script->profit_factor, 2)); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            

        </div>
    </div>
    
    <!-- Card Footer -->
    <div class="card-footer bg-white border-top" style="padding: 0.75rem 1.25rem; border-color: #e9ecef !important;">
        <div class="d-flex justify-content-between align-items-center gap-2">
            <?php if($scriptCardChartUrl): ?>
            <a href="<?php echo e($scriptCardChartUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary ldp-btn-gradient flex-grow-1" style="font-size: 0.85rem; padding: 0.4rem 0.8rem;" onclick="event.stopPropagation();">
                <i class="fas fa-chart-line me-1"></i><?php echo e(lang('chart', 'general')); ?>

            </a>
            <?php endif; ?>
            <a href="<?php echo e($script->getUrl()); ?>" class="btn btn-sm btn-primary ldp-btn-gradient flex-grow-1" style="font-size: 0.85rem; padding: 0.4rem 0.8rem;" onclick="event.stopPropagation();">
                <i class="fas fa-eye me-1"></i>View
            </a>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\script-card-modern.blade.php ENDPATH**/ ?>