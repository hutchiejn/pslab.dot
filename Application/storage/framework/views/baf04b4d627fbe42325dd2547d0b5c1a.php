
<?php $__env->startSection('title', admin_lang('Edit script')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.scripts.index')); ?>
<?php $__env->startSection('custom_buttons'); ?>
    <a href="<?php echo e(route('scripts.show', $script->slug)); ?>" target="_blank" class="btn btn-outline-primary me-2">
        <i class="fas fa-eye me-1"></i><?php echo e(admin_lang('View Script')); ?>

    </a>
<?php $__env->stopSection(); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form"
          action="<?php echo e(route('admin.scripts.update', $script->id)); ?>"
          method="POST"
          enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>  
        
        
        <input type="hidden" name="analysis_data" id="analysisDataField" value="<?php echo e(old('analysis_data', $script->analysis_data ? json_encode($script->analysis_data) : '')); ?>">
        <?php if($script->upload_path): ?>
            <input type="hidden" id="savedFilePath" value="<?php echo e($script->upload_path); ?>">
        <?php endif; ?>

        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Market')); ?> : <span
                            class="red">*</span></label>
                    <select name="market" class="form-select" required>
                        <option value="" disabled><?php echo e(admin_lang('Select Market')); ?></option>
                        <?php $__currentLoopData = $markets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $market): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($market->id); ?>" <?php if(old('market', $script->market_id) == $market->id): echo 'selected'; endif; ?>>
                                <?php echo e($market->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Script type')); ?> : <span
                            class="red">*</span></label>
                    <select name="type" class="form-select" required>
                        <?php $__currentLoopData = \App\Models\Script::getTypes(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php if(old('type', $script->type ?? 'indicator') == $value): echo 'selected'; endif; ?>>
                                <?php echo e($label); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Script name')); ?> : <span
                            class="red">*</span></label>
                    <input type="text" name="name" class="form-control"
                        value="<?php echo e($script->name); ?>" required autofocus />
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Slug')); ?> : <span class="red">*</span></label>
                    <div class="input-group vironeer-input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><?php echo e(url('scripts/')); ?>/</span>
                        </div>
                        <input type="text" name="slug" class="form-control"
                            value="<?php echo e($script->slug); ?>" required />
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Status')); ?> :</label>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_enabled" id="isEnabled" 
                            value="1" <?php if(old('is_enabled', $script->is_enabled ?? true)): echo 'checked'; endif; ?>>
                        <label class="form-check-label" for="isEnabled">
                            <?php echo e(admin_lang('Enable script (visible on website)')); ?>

                        </label>
                    </div>
                    <small class="text-muted"><?php echo e(admin_lang('When disabled, script will be hidden from all users and subscription plans')); ?></small>
                </div>
                <div class="ckeditor-lg mb-0">
                    <label class="form-label"><?php echo e(admin_lang('Script content')); ?> : <span
                            class="red">*</span></label>
                    <textarea name="content" rows="10" class="form-control ckeditor"><?php echo e($script->description); ?></textarea>
                </div>


            </div>

        </div>

        <?php echo $__env->make('admin.scripts.includes.files-box', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Script category')); ?> : <span
                            class="red">*</span></label>
                    <select id="articleCategory" name="category" class="form-select" required1>
                        <option value="" selected disabled><?php echo e(admin_lang('Choose')); ?></option>
                        <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category->id); ?>" <?php if($script->category_id == $category->id): echo 'selected'; endif; ?>>
                                <?php echo e($category->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label d-block"><strong><?php echo e(admin_lang('Assign to Plans')); ?> :</strong></label>
                    <small><?php echo e(admin_lang('Select which subscription plans will include this script. Users with these plans will have access to this script.')); ?></small>
                    <select name="plans[]" id="scriptPlansSelect" class="form-select script-plans-select mt-2" multiple="multiple">
                        <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php
                                $isSelected = in_array($plan->id, old('plans', $assignedPlans ?? []), false);
                            ?>
                            <option value="<?php echo e($plan->id); ?>" <?php echo e($isSelected ? 'selected' : ''); ?>>
                                <?php echo e($plan->name); ?> (<?php echo e(formatInterval($plan->interval)); ?>)
                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <?php if(config('app.debug')): ?>
                        <small class="text-muted d-block mt-1">Debug: Assigned Plans = <?php echo e(json_encode($assignedPlans ?? [])); ?></small>
                    <?php endif; ?>
                </div>
                <div class="mb-0">
                    <label class="form-label"><?php echo e(admin_lang('Short description')); ?> : <span
                            class="red">*</span></label>
                    <textarea name="short_description" rows="6" class="form-control"
                        placeholder="<?php echo e(admin_lang('50 to 200 character at most')); ?>" required><?php echo e($script->short_description); ?></textarea>
                </div>
            </div>
        </div>

        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Instrument')); ?> : <span
                            class="red">*</span></label>
                    <input type="text" name="instrument" class="form-control"
                        value="<?php echo e($script->instrument); ?>" required placeholder="e.g. BTCUSDT" />
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Timeframe')); ?> : <span
                            class="red">*</span></label>
                    <input type="text" name="timeframe" class="form-control"
                        value="<?php echo e($script->timeframe); ?>" required placeholder="e.g. 1H, 4H, 1D" />
                </div>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Backtesting info')); ?> : <span class="red">*</span></label>
                    <textarea name="backtesting_info" id="backtestingInfoField" rows="6" class="form-control"
                        placeholder="<?php echo e(admin_lang('Additional notes about backtesting')); ?>" required><?php echo e(old('backtesting_info', $script->backtesting_info)); ?></textarea>
                </div>

                <div class="mb-3">
                  <label class="form-label"><?php echo e(admin_lang('TradingView Script URL')); ?> : <span class="red">*</span></label>

                  <input
                    type="url"
                    name="tradingview_script_url"
                    class="form-control"
                    value="<?php echo e(old('tradingview_script_url', $script->tradingview_script_url)); ?>"
                    placeholder="e.g. https://www.tradingview.com/script/2tWH01l-RAM-Trend/"
                    inputmode="url"
                    pattern="^https?:\/\/(www\.)?tradingview\.com\/script\/[A-Za-z0-9\-]+\/?$"
                    required
                  />

                  <div class="form-text">Required. Must be a valid TradingView script link.</div>
                </div>

                <div class="mb-0">
                  <label class="form-label"><?php echo e(admin_lang('Chart URL')); ?> (Optional) :</label>

                  <input
                    type="url"
                    name="chart_url"
                    class="form-control"
                    value="<?php echo e($script->chart_url); ?>"
                    placeholder="e.g. https://www.tradingview.com/chart/cd4deuy/"
                    inputmode="url"
                    pattern="^https?:\/\/(www\.)?tradingview\.com\/chart\/[A-Za-z0-9]+\/?$"
                  />

                  <div class="form-text">Optional. If filled, it must be a valid TradingView chart link.</div>
                </div>
            </div>
        </div>

        
        <div class="card p-2 mb-3">
            <div class="card-body">
                <h5 class="mb-3"><?php echo e(admin_lang('Strategy Analysis')); ?></h5>
                
                <div class="alert alert-info">
                    <i class="fa fa-info-circle me-2"></i>
                    
                    <strong><?php echo e(admin_lang('Automation Disabled (Temporary)')); ?></strong>
                    <p class="mb-0 mt-2">
                        <?php echo e(admin_lang('Automatic Pros, Cons, "Best for who", and "Not For" generation is temporarily disabled.')); ?>

                    </p>
                </div>

                
                <div class="mb-0">
                    <label class="form-label"><?php echo e(admin_lang('Important Note (Optional)')); ?> :</label>
                    <small class="text-muted d-block mb-2"><?php echo e(admin_lang('Add any important disclaimer or manual note about this strategy (optional override)')); ?></small>
                    <textarea name="important_note" rows="4" class="form-control" placeholder="e.g. Additional context or warnings..."><?php echo e(old('important_note', $script->important_note)); ?></textarea>
                </div>
            </div>
        </div>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Order Size (USDT)')); ?> : <span class="red">*</span></label>
                        <input type="number" name="order_size" class="form-control" 
                            value="<?php echo e(old('order_size', $script->order_size ?? 100)); ?>" 
                            step="0.01" min="0.01" required 
                            placeholder="e.g. 100" />
                        <small class="text-muted"><?php echo e(admin_lang('Default order size for performance calculations')); ?></small>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Leverage')); ?> : <span class="red">*</span></label>
                        <input type="number" name="leverage" class="form-control" 
                            value="<?php echo e(old('leverage', $script->leverage ?? 1)); ?>" 
                            step="0.1" min="1" max="125" required 
                            placeholder="e.g. 1" />
                        <small class="text-muted"><?php echo e(admin_lang('Default leverage for performance calculations')); ?></small>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Overall Profit (USDT)')); ?> :</label>
                        <input type="number" name="overall_profit" class="form-control" 
                            value="<?php echo e(old('overall_profit', $script->overall_profit)); ?>" 
                            step="0.01" 
                            placeholder="e.g. 1500.50" 
                            readonly />
                        <small class="text-muted"><?php echo e(admin_lang('Automatically calculated from trading data file')); ?></small>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Return on Initial Capital (%)')); ?> :</label>
                        <input type="number" name="return_on_initial_capital" class="form-control" 
                            value="<?php echo e(old('return_on_initial_capital', $script->return_on_initial_capital)); ?>" 
                            step="0.01" 
                            placeholder="e.g. 150.50" 
                            readonly />
                        <small class="text-muted"><?php echo e(admin_lang('Percentage return based on order size')); ?></small>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-0">
                        <label class="form-label"><?php echo e(admin_lang('Average Profit per Month (USDT)')); ?> :</label>
                        <input type="number" name="average_profit" class="form-control" 
                            value="<?php echo e(old('average_profit', $script->average_profit)); ?>" 
                            step="0.01" 
                            placeholder="e.g. 500.25" 
                            readonly />
                        <small class="text-muted"><?php echo e(admin_lang('Automatically calculated from trading data file')); ?></small>
                    </div>
                </div>
            </div>
        </div>
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label"><?php echo e(admin_lang('Trading Data File')); ?> (Excel only, Optional) : </label>
                    <?php if($script->upload_path): ?>
                        <div class="alert alert-info mb-2">
                            <i class="fa fa-file-excel me-1"></i>
                            <strong><?php echo e(admin_lang('Current file:')); ?></strong> 
                            <a href="<?php echo e(storageAsset($script->upload_path)); ?>" target="_blank" class="alert-link">
                                <?php echo e($script->original_filename ?? basename($script->upload_path)); ?>

                            </a>
                            <?php if($script->backtest_data_updated_at): ?>
                                <br>
                                <small class="text-muted">
                                    <i class="fas fa-clock me-1"></i>
                                    <?php echo e(admin_lang('Data updated:')); ?> <?php echo e($script->backtest_data_updated_at->format('M d, Y \a\t H:i')); ?>

                                </small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <input type="file" name="trading_file" id="tradingFile" class="form-control" accept=".xlsx,.xls" />
                    <small class="text-muted"><?php echo e(admin_lang('Upload new Excel file to replace existing data. Users can calculate performance with their own parameters.')); ?></small>
                </div>
                
                
                <div id="metricsLoading" class="alert alert-info d-none">
                    <i class="fas fa-spinner fa-spin me-2"></i><?php echo e(admin_lang('Calculating performance metrics...')); ?>

                </div>
                
                
                <?php if($script->total_trades): ?>
                <div class="alert alert-success mt-3" id="existingMetrics">
                    <h6 class="alert-heading mb-3">
                        <i class="fas fa-chart-line me-2"></i><?php echo e(admin_lang('Calculated Performance Metrics')); ?>

                    </h6>
                    <div class="row g-3">
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-primary ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Total Trades')); ?></small>
                                <strong class="fs-5"><?php echo e(number_format($script->total_trades)); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-success ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Wins')); ?></small>
                                <strong class="fs-5 text-success"><?php echo e(number_format($script->wins)); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-danger ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Losses')); ?></small>
                                <strong class="fs-5 text-danger"><?php echo e(number_format($script->losses)); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-info ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Win Rate')); ?></small>
                                <strong class="fs-5 text-info"><?php echo e(number_format($script->win_rate, 2)); ?>%</strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-warning ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Avg Trade Duration')); ?></small>
                                <strong class="fs-5"><?php echo e($script->average_trade_duration ? number_format($script->average_trade_duration, 2) . ' days' : 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-secondary ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Highest Holding Position')); ?></small>
                                <strong class="fs-5"><?php echo e($script->highest_holding_position ? number_format($script->highest_holding_position, 2) . ' days' : 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-primary ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Profit Factor')); ?></small>
                                <strong class="fs-5"><?php echo e($script->profit_factor ? number_format($script->profit_factor, 4) : 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-danger ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Longest No-Profit Streak')); ?></small>
                                <strong class="fs-5"><?php echo e($script->longest_no_profit_streak ? number_format($script->longest_no_profit_streak) . ' days' : 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-success ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Longest Profitable Streak')); ?></small>
                                <strong class="fs-5 text-success"><?php echo e($script->longest_profitable_streak ? number_format($script->longest_profitable_streak) . ' days' : 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <div class="border-start border-3 border-danger ps-3">
                                <small class="text-muted d-block"><?php echo e(admin_lang('Max Drawdown %')); ?></small>
                                <strong class="fs-5 text-danger"><?php echo e($script->max_drawdown_percent ? number_format($script->max_drawdown_percent, 2) . '%' : 'N/A'); ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            <?php echo e(admin_lang('These metrics are automatically calculated from the uploaded Excel file. Upload a new file to recalculate.')); ?>

                        </small>
                    </div>
                </div>
                <?php endif; ?>
                
                
                <?php echo $__env->make('admin.scripts.includes.calculated-metrics', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                
                <div id="analysisPreview" class="card border-success d-none mb-3">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0"><?php echo e(admin_lang('Performance Analysis Preview')); ?></h6>
                    </div>
                    <div class="card-body">
                        <!-- Comprehensive Metric Cards Grid -->
                        <div class="row g-2 mb-3">
                            <!-- Row 1 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Strategy')); ?></small>
                                        <strong id="previewStrategy" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Sheet')); ?></small>
                                        <strong id="previewSheet" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Rows processed')); ?></small>
                                        <strong id="previewRowsProcessed" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Order Size')); ?></small>
                                        <strong id="previewOrderSize" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Row 2 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Leverage')); ?></small>
                                        <strong id="previewLeverage" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Position Size')); ?></small>
                                        <strong id="previewPositionSize" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Using Net P&L %')); ?></small>
                                        <strong id="previewUsedNetPnl" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Raw Daily Total')); ?></small>
                                        <strong id="previewTotalProfit" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Row 3 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Profit at New Peak Total')); ?></small>
                                        <strong id="previewProfitAtNewPeakTotal" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Highest Profit at New Peak (day)')); ?></small>
                                        <strong id="previewHighestProfitAtNewPeak" class="d-block">-</strong>
                                        <small id="previewHighestProfitAtNewPeakDate" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Highest Cumulative Drawdown')); ?></small>
                                        <strong id="previewMaxDrawdown" class="d-block">-</strong>
                                        <small id="previewMaxDrawdownDate" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Capital Needed (Survival Buffer)')); ?></small>
                                        <strong id="previewCapitalNeeded" class="d-block">-</strong>
                                        <small id="previewCapitalDetails" class="text-muted d-block" style="font-size: 0.7rem;">-</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Row 4 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Longest No-Profit Streak (HWM)')); ?></small>
                                        <strong id="previewLongestNoProfitStreak" class="d-block">-</strong>
                                        <small id="previewLongestNoProfitStreakRange" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Longest Profitable Streak')); ?></small>
                                        <strong id="previewLongestProfitStreak" class="d-block">-</strong>
                                        <small id="previewLongestProfitStreakRange" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Avg Raw P&L / Day')); ?></small>
                                        <strong id="previewAvgRawPnlPerDay" class="d-block">-</strong>
                                        <small id="previewTotalDays" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Best Year (Raw P&L)')); ?></small>
                                        <strong id="previewBestYearTotal" class="d-block">-</strong>
                                        <small id="previewBestYear" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Row 5 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Worst Year (Raw P&L)')); ?></small>
                                        <strong id="previewWorstYearTotal" class="d-block">-</strong>
                                        <small id="previewWorstYear" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Total Trades')); ?></small>
                                        <strong id="previewTotalTrades" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Wins')); ?></small>
                                        <strong id="previewWins" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Losses')); ?></small>
                                        <strong id="previewLosses" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Row 6 -->
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Win Rate')); ?></small>
                                        <strong id="previewWinRate" class="d-block">-</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Highest Profit (1 trade, Raw P&L)')); ?></small>
                                        <strong id="previewBestTrade" class="d-block">-</strong>
                                        <small id="previewBestTradeDate" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <div class="card bg-light h-100">
                                    <div class="card-body p-2">
                                        <small class="text-muted d-block"><?php echo e(admin_lang('Highest Loss (1 trade)')); ?></small>
                                        <strong id="previewWorstTrade" class="d-block">-</strong>
                                        <small id="previewWorstTradeDate" class="text-muted">-</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Mini Chart -->
                        <div class="mb-0">
                            <h6 class="mb-2"><?php echo e(admin_lang('Cumulative P&L')); ?></h6>
                            <canvas id="previewChart" height="80"></canvas>
                        </div>

                        <!-- Tabbed Section for Detailed Analysis -->
                        <div class="mt-4">
                            <ul class="nav nav-tabs" id="analysisTabs" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="peak-tab" data-bs-toggle="tab" data-bs-target="#peak-drawdown" type="button" role="tab">
                                        <?php echo e(admin_lang('Peak & Drawdown')); ?>

                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="monthly-tab" data-bs-toggle="tab" data-bs-target="#monthly" type="button" role="tab">
                                        <?php echo e(admin_lang('Monthly')); ?>

                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="yearly-tab" data-bs-toggle="tab" data-bs-target="#yearly" type="button" role="tab">
                                        <?php echo e(admin_lang('Yearly')); ?>

                                    </button>
                                </li>
                            </ul>
                            <div class="tab-content border border-top-0 p-3" id="analysisTabContent">
                                <!-- Peak & Drawdown Tab -->
                                <div class="tab-pane fade show active" id="peak-drawdown" role="tabpanel">
                                    <h6><?php echo e(admin_lang('Peak & Drawdown')); ?></h6>
                                    
                                    <!-- Legend -->
                                    <div class="alert alert-light">
                                        <strong><?php echo e(admin_lang('Legend')); ?></strong>
                                        <ul class="mb-0 mt-2" style="font-size: 0.9rem;">
                                            <li><strong><?php echo e(admin_lang('Raw P&L (USDT)')); ?>:</strong> <?php echo e(admin_lang('your profit/loss for that period only (not cumulative).')); ?></li>
                                            <li><strong><?php echo e(admin_lang('Cumulative P&L')); ?>:</strong> <?php echo e(admin_lang('running total of Raw P&L over time.')); ?></li>
                                            <li><strong><?php echo e(admin_lang('Cumulative Drawdown')); ?>:</strong> <?php echo e(admin_lang('how far the cumulative P&L is below its previous best (peak). 0 means you are at a new peak; negative values mean you are in drawdown.')); ?></li>
                                            <li><strong><?php echo e(admin_lang('Profit at New Peak')); ?>:</strong> <?php echo e(admin_lang('counts profit only when your cumulative P&L reaches a new all-time high (new peak). During drawdown periods, this stays 0 until losses are recovered.')); ?></li>
                                            <li><strong class="text-success"><?php echo e(admin_lang('Green Profit at New Peak')); ?></strong>: <?php echo e(admin_lang('this period created a new peak (new highest cumulative P&L).')); ?></li>
                                        </ul>
                                    </div>

                                    <!-- Data Table -->
                                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                        <table class="table table-sm table-hover">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th><?php echo e(admin_lang('Date')); ?></th>
                                                    <th><?php echo e(admin_lang('Raw P&L (USDT)')); ?></th>
                                                    <th><?php echo e(admin_lang('Cumulative Drawdown')); ?></th>
                                                    <th><?php echo e(admin_lang('Profit at New Peak')); ?></th>
                                                    <th><?php echo e(admin_lang('Cumulative P&L')); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody id="peakDrawdownTableBody">
                                                <tr>
                                                    <td colspan="5" class="text-center text-muted"><?php echo e(admin_lang('No data available')); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <!-- Charts -->
                                    <div class="mt-4">
                                        <h6><?php echo e(admin_lang('Charts')); ?></h6>
                                        <ul class="nav nav-tabs mb-3" id="chartTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="raw-chart-tab" data-bs-toggle="tab" data-bs-target="#raw-chart" type="button" role="tab">
                                                    <?php echo e(admin_lang('Raw P&L')); ?>

                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="peak-chart-tab" data-bs-toggle="tab" data-bs-target="#peak-chart" type="button" role="tab">
                                                    <?php echo e(admin_lang('Profit at New Peak')); ?>

                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="cumulative-chart-tab" data-bs-toggle="tab" data-bs-target="#cumulative-chart" type="button" role="tab">
                                                    <?php echo e(admin_lang('Cumulative P&L')); ?>

                                                </button>
                                            </li>
                                        </ul>
                                        <div class="tab-content" id="chartTabContent">
                                            <div class="tab-pane fade show active" id="raw-chart" role="tabpanel">
                                                <canvas id="rawPnlChart" height="100"></canvas>
                                            </div>
                                            <div class="tab-pane fade" id="peak-chart" role="tabpanel">
                                                <canvas id="profitAtPeakChart" height="100"></canvas>
                                            </div>
                                            <div class="tab-pane fade" id="cumulative-chart" role="tabpanel">
                                                <canvas id="cumulativePnlChart" height="100"></canvas>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Monthly Tab -->
                                <div class="tab-pane fade" id="monthly" role="tabpanel">
                                    <h6><?php echo e(admin_lang('Monthly Summary')); ?></h6>
                                    <p class="text-muted"><?php echo e(admin_lang('Profit is the raw P&L summed per calendar month, starting from the first month with trades.')); ?></p>
                                    
                                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                        <table class="table table-sm table-hover">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th><?php echo e(admin_lang('Month')); ?></th>
                                                    <th><?php echo e(admin_lang('Profit')); ?></th>
                                                    <th><?php echo e(admin_lang('Cumulative Profit')); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody id="monthlyTableBody">
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted"><?php echo e(admin_lang('No data available')); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Yearly Tab -->
                                <div class="tab-pane fade" id="yearly" role="tabpanel">
                                    <h6><?php echo e(admin_lang('Yearly Summary')); ?></h6>
                                    <p class="text-muted"><?php echo e(admin_lang('Profit is the raw P&L summed per calendar year, starting from the first year with trades.')); ?></p>
                                    
                                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                        <table class="table table-sm table-hover">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th><?php echo e(admin_lang('Year')); ?></th>
                                                    <th><?php echo e(admin_lang('Profit')); ?></th>
                                                    <th><?php echo e(admin_lang('Cumulative Profit')); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody id="yearlyTableBody">
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted"><?php echo e(admin_lang('No data available')); ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-sm-between align-items-sm-center">
                    <h5 class="mb-0">Best for who <span class="red">*</span></h5>

                    <button type="button" id="addScriptBestForWho" class="btn btn-dark">
                        <i class="fa fa-plus me-2"></i>Add item
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div id="scriptBestForWhoError" class="alert alert-danger d-none mb-2"></div>

                <div id="scriptBestForWhoWrap"
                     class="d-grid gap-2"
                     data-old='<?php echo json_encode(old("who_its_for", $script->who_its_for ?? []), 512) ?>'></div>

                <template id="scriptBestForWhoRowTemplate">
                  <div class="best-for-who-row">
                    <div class="d-flex align-items-center gap-2">
                      <div class="flex-grow-1 position-relative">
                        <input type="text"
                               name="who_its_for[]"
                               class="form-control script-best-for-who-name"
                               placeholder="Who this script is best for"
                               autocomplete="off" />
                      </div>

                      <button type="button"
                              class="btn btn-danger btn-sm best-for-who-remove"
                              aria-label="Remove best for who"
                              title="Remove">
                        <i class="fa fa-trash"></i>
                      </button>
                    </div>
                  </div>
                </template>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-sm-between align-items-sm-center">
                    <h5 class="mb-0">Features <span
                            class="red">*</span></h5>

                    <button type="button" id="addScriptCustomFeature" class="btn btn-dark">
                        <i class="fa fa-plus me-2"></i>Add feature
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div id="scriptFeaturesError" class="alert alert-danger d-none mb-2"></div>

                <div id="scriptFeaturesWrap"
                     class="d-grid gap-2"
                     data-old='<?php echo json_encode(old("features", $script->features ?? []), 512) ?>'></div>

                <template id="scriptFeatureRowTemplate">
                  <div class="feature-row">
                    <div class="d-flex align-items-center gap-2">
                      <div class="flex-grow-1 position-relative">
                        <input type="text"
                               name="features[]"
                               class="form-control script-feature-name"
                               placeholder="Feature name"
                               autocomplete="off" />
                      </div>

                      <button type="button"
                              class="btn btn-danger btn-sm feature-remove"
                              aria-label="Remove feature"
                              title="Remove">
                        <i class="fa fa-trash"></i>
                      </button>
                    </div>
                  </div>
                </template>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-sm-between align-items-sm-center">
                    <h5 class="mb-0">Settings (Optional)</h5>

                    <button type="button" id="addScriptSetting" class="btn btn-dark">
                        <i class="fa fa-plus me-2"></i>Add setting
                    </button>
                </div>
            </div>

            <div class="card-body">
                <div id="scriptSettingError" class="alert alert-danger d-none mb-2"></div>

                <?php
                  $scriptSettingOld = [
                    'names'  => old('setting.name', $script->settings->name ?? []), 
                    'values' => old('setting.value', $script->settings->value ?? []),
                  ];
                ?>

                <div id="scriptSettingWrap"
                     class="d-grid gap-2"
                     data-old='<?php echo json_encode($scriptSettingOld, 15, 512) ?>'>
                </div>

                <template id="scriptSettingRowTemplate">
                    <div class="script-setting-row">
                        <div class="d-flex align-items-center gap-2">
                            <div class="flex-grow-1">
                                <input type="text"
                                       name="setting[name][]"
                                       class="form-control script-setting-name"
                                       placeholder="Name (e.g., Take profit %)">
                            </div>

                            <div style="width: 220px;">
                                <input type="text"
                                       name="setting[value][]"
                                       class="form-control script-setting-value"
                                       placeholder="Value (e.g., 3%)">
                            </div>

                            <button type="button" class="btn btn-danger btn-sm script-script-remove" aria-label="Remove setting">
                                <i class="fa fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>



    </form>
    <?php $__env->startPush('top_scripts'); ?>
        <script>
            "use strict";
            var customFeatureI = -1;
            let GET_SLUG_URL = "<?php echo e(route('admin.scripts.slug')); ?>";
        </script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            $(document).ready(function() {
                // Initialize select2 for script plans select with pre-selected values
                var $scriptPlansSelect = $('#scriptPlansSelect');
                if ($scriptPlansSelect.length) {
                    // Get pre-selected values from the HTML
                    var preSelectedValues = $scriptPlansSelect.find('option[selected]').map(function() {
                        return $(this).val();
                    }).get();
                    
                    console.log('Initializing Script Plans Select2');
                    console.log('Pre-selected values from HTML:', preSelectedValues);
                    
                    // Initialize select2
                    $scriptPlansSelect.select2({
                        theme: "bootstrap-5",
                        placeholder: "Choose plans",
                        width: '100%'
                    });
                    
                    // Set the values explicitly after initialization
                    if (preSelectedValues.length > 0) {
                        console.log('Setting values:', preSelectedValues);
                        $scriptPlansSelect.val(preSelectedValues).trigger('change.select2');
                    }
                }

                // Add Pros item
                $('.add-pros-item').on('click', function() {
                    const newItem = `
                        <div class="input-group mb-2 pros-item">
                            <input type="text" name="pros[]" class="form-control" placeholder="e.g. Strong profit factor">
                            <button type="button" class="btn btn-danger remove-item"><i class="fa fa-times"></i></button>
                        </div>
                    `;
                    $('#prosContainer').append(newItem);
                });

                // Add Cons item
                $('.add-cons-item').on('click', function() {
                    const newItem = `
                        <div class="input-group mb-2 cons-item">
                            <input type="text" name="cons[]" class="form-control" placeholder="e.g. Low win rate">
                            <button type="button" class="btn btn-danger remove-item"><i class="fa fa-times"></i></button>
                        </div>
                    `;
                    $('#consContainer').append(newItem);
                });

                // Add Best for who item
                $('.add-who-its-for-item').on('click', function() {
                    const newItem = `
                        <div class="input-group mb-2 who-its-for-item">
                            <input type="text" name="who_its_for[]" class="form-control" placeholder="e.g. Intraday traders">
                            <button type="button" class="btn btn-danger remove-item"><i class="fa fa-times"></i></button>
                        </div>
                    `;
                    $('#whoItsForContainer').append(newItem);
                });

                // Add Not For item
                $('.add-not-for-item').on('click', function() {
                    const newItem = `
                        <div class="input-group mb-2 not-for-item">
                            <input type="text" name="not_for[]" class="form-control" placeholder="e.g. Conservative traders">
                            <button type="button" class="btn btn-danger remove-item"><i class="fa fa-times"></i></button>
                        </div>
                    `;
                    $('#notForContainer').append(newItem);
                });

                // Remove item (delegated event)
                $(document).on('click', '.remove-item', function() {
                    const container = $(this).closest('.input-group');
                    const parentContainer = container.parent();
                    
                    // Only remove if there's more than one item
                    if (parentContainer.find('.input-group').length > 1) {
                        container.remove();
                    } else {
                        // Clear the input instead of removing the last item
                        container.find('input').val('');
                    }
                });
            });
        </script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/tags-input/bootstrap-tagsinput.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.priceformat.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/tags-input/bootstrap-tagsinput.min.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/admin/js/script.js')); ?>"></script>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/admin.js'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('admin.partials.ckeditor', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\scripts\edit.blade.php ENDPATH**/ ?>