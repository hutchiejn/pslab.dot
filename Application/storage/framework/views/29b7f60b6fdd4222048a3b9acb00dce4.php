<?php
    $scriptCardChartUrl = $script->script_access_state['additional_urls']['chart_url'] ?? null;
?>

<div class="trading-strategy-card" data-strategy-id="<?php echo e($script->id); ?>">
    <!-- Chart Preview -->
    <div class="strategy-chart-preview">
        <?php if($script->preview_image): ?>
            <img src="<?php echo e($script->getPreviewImageUrl()); ?>" alt="<?php echo e($script->name); ?>" class="chart-image">
        <?php elseif($script->thumbnail): ?>
            <img src="<?php echo e($script->getThumbnailUrl()); ?>" alt="<?php echo e($script->name); ?>" class="chart-image">
        <?php else: ?>
            <div class="chart-placeholder">
                <i class="fas fa-chart-line"></i>
                <span>Chart Preview</span>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Strategy Info -->
    <div class="strategy-info">
        <h3 class="strategy-title">
            
            <a href="<?php echo e($script->getUrl()); ?>" class="strategy-title-link">
                <?php echo e($script->name); ?>

            </a>
        </h3>
        
        <!-- Market Badge -->
        <?php if($script->market): ?>
        <div class="mb-2">
            <span class="badge <?php echo e($script->getMarketBadgeClass()); ?>">
                <?php echo e($script->market->name); ?>

            </span>
        </div>
        <?php endif; ?>
        
        <!-- Enhanced Instrument & Timeframe -->
        <div class="strategy-details">
            <?php if($script->instrument || $script->timeframe): ?>
                <div class="detail-item enhanced">
                    <?php if($script->instrument): ?>
                        <div class="detail-section">
                            <i class="fas fa-chart-bar"></i>
                            <span class="detail-label">INSTRUMENT:</span>
                            <span class="detail-value-enhanced"><?php echo e($script->instrument); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if($script->timeframe): ?>
                        <div class="detail-section">
                            <i class="fas fa-clock"></i>
                            <span class="detail-label">TIMEFRAME:</span>
                            <span class="detail-value-enhanced"><?php echo e($script->timeframe); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <!-- Plan Availability Indicator -->
            <div class="plan-availability-section mt-2">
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
        </div>
        
        <!-- Performance Metrics -->
        <?php
            // Check if script has calculated metrics
            $hasMetrics = $script->total_trades !== null || 
                         $script->win_rate !== null || 
                         $script->profit_factor !== null ||
                         $script->overall_profit !== null ||
                         $script->average_profit !== null ||
                         $script->wins !== null ||
                         $script->losses !== null ||
                         $script->average_trade_duration !== null ||
                         $script->highest_holding_position !== null ||
                         $script->order_size !== null ||
                         $script->leverage !== null;
        ?>
        
        <?php if($hasMetrics): ?>
            <div class="performance-metrics">
                <!-- Row 1: Order Size & Leverage -->
                <?php if($script->order_size !== null || $script->leverage !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->order_size !== null): ?>
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Order Size</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet"><?php echo e(number_format($script->order_size, 2)); ?></span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->leverage !== null): ?>
                            <div class="metric-card" data-tone="warn">
                                <div class="metric-card-content">
                                    <div class="metric-label">Leverage</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-warn"><?php echo e($script->leverage); ?></span>
                                        <span class="metric-unit">x</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Row 2: Overall Profit & Avg Profit/Month -->
                <?php if($script->overall_profit !== null || $script->average_profit !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->overall_profit !== null): ?>
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Overall Profit</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet"><?php echo e(number_format($script->overall_profit, 2)); ?></span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->average_profit !== null): ?>
                            <div class="metric-card" data-tone="violet">
                                <div class="metric-card-content">
                                    <div class="metric-label">Avg. Profit/Month</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-violet"><?php echo e(number_format($script->average_profit, 2)); ?></span>
                                        <span class="metric-unit">USDT</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Row 3: Total Trades & Win Rate -->
                <?php if($script->total_trades !== null || $script->win_rate !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->total_trades !== null): ?>
                            <div class="metric-card" data-tone="info">
                                <div class="metric-card-content">
                                    <div class="metric-label">Total Trades</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-info"><?php echo e(number_format($script->total_trades)); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->win_rate !== null): ?>
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Win Rate</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good"><?php echo e(number_format($script->win_rate, 2)); ?></span>
                                        <span class="metric-unit">%</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Row 4: Wins & Losses -->
                <?php if($script->wins !== null || $script->losses !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->wins !== null): ?>
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Wins</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good"><?php echo e(number_format($script->wins)); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->losses !== null): ?>
                            <div class="metric-card" data-tone="bad">
                                <div class="metric-card-content">
                                    <div class="metric-label">Losses</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-bad"><?php echo e(number_format($script->losses)); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Row 5: Avg Trade Duration & Highest Holding Position -->
                <?php if($script->average_trade_duration !== null || $script->highest_holding_position !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->average_trade_duration !== null): ?>
                            <div class="metric-card" data-tone="info">
                                <div class="metric-card-content">
                                    <div class="metric-label">Avg Trade Duration</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-info"><?php echo e(number_format($script->average_trade_duration, 2)); ?></span>
                                        <span class="metric-unit"><?php echo e($script->average_trade_duration == 1 ? 'DAY' : 'DAYS'); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->highest_holding_position !== null): ?>
                            <div class="metric-card" data-tone="warn">
                                <div class="metric-card-content">
                                    <div class="metric-label">Highest Holding Position</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-warn"><?php echo e(number_format($script->highest_holding_position, 2)); ?></span>
                                        <span class="metric-unit"><?php echo e($script->highest_holding_position == 1 ? 'DAY' : 'DAYS'); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Row 6: Profit Factor & Max Drawdown -->
                <?php if($script->profit_factor !== null || $script->max_drawdown_percent !== null): ?>
                    <div class="metrics-row">
                        <?php if($script->profit_factor !== null): ?>
                            <div class="metric-card" data-tone="good">
                                <div class="metric-card-content">
                                    <div class="metric-label">Profit Factor</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-good"><?php echo e(number_format($script->profit_factor, 2)); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($script->max_drawdown_percent !== null): ?>
                            <div class="metric-card" data-tone="bad">
                                <div class="metric-card-content">
                                    <div class="metric-label">Max Drawdown</div>
                                    <div class="d-flex align-items-baseline">
                                        <span class="metric-value color-bad"><?php echo e(number_format($script->max_drawdown_percent, 2)); ?></span>
                                        <span class="metric-unit">%</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <!-- Backtesting Info -->
        <?php if($script->backtesting_info): ?>
        <div class="strategy-disclaimer">
            <i class="fas fa-info-circle"></i>
            <span><?php echo e($script->backtesting_info); ?></span>
        </div>
        <?php endif; ?>
        
        <!-- Action Buttons -->
        <div class="strategy-actions">
            <div class="button-group">
                <?php if($scriptCardChartUrl): ?>
                    <a href="<?php echo e($scriptCardChartUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn ldp-btn-gradient btn-md">
                        <i class="fas fa-chart-line"></i>
                        View Chart
                    </a>
                <?php endif; ?>
                
                <a href="<?php echo e($script->getUrl()); ?>" class="btn ldp-btn-gradient btn-md">
                    View details
                </a>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\partials\script-card.blade.php ENDPATH**/ ?>