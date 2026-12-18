

<?php
    $botTimezoneService = app(\App\Services\UserTimezoneService::class);
    $formatBotDate = function ($date) use ($botTimezoneService) {
        return $botTimezoneService->formatDateForUser($date, authUser()) ?? '--';
    };

    if ($bot->status) {
        $statusClass = 'bot-badge-active';
        $statusLabel = 'Active';
    } else {
        $statusClass = 'bot-badge-paused';
        $statusLabel = 'Paused';
    }
?>

<?php $__env->startSection('title', $bot->name . ' Logs'); ?>
<?php $__env->startSection('back', route('user.bots.show', $bot)); ?>

<?php $__env->startSection('content'); ?>
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-stream"></i> <?php echo e($bot->symbol); ?> <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i> Bot Activity</span>
                <h5 class="mb-2"><?php echo e($bot->name); ?> Logs</h5>
                <p class="mb-0">Review every trade and alert log with filtering and pagination.</p>
            </div>
            <div class="bot-card-actions">
                <span class="bot-badge <?php echo e($statusClass); ?>"><?php echo e($statusLabel); ?></span>
                <a href="<?php echo e(route('user.bots.show', $bot)); ?>" class="btn btn-light btn-sm">Back To Bot Detail</a>
            </div>
        </div>

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Activity Logs</h6>
                    <p class="bot-panel-subtitle mb-0">Consolidated trade, alert, and bot status timeline.</p>
                </div>
                <form method="GET" class="bot-log-filter-form">
                    <label for="logFilterSelect" class="bot-row-meta bot-log-filter-label mb-0">Filter</label>
                    <select id="logFilterSelect" name="log_filter" class="form-select form-select-sm bot-log-filter-select" onchange="this.form.submit()">
                        <option value="all" <?php echo e(($logFilter ?? 'all') === 'all' ? 'selected' : ''); ?>>All</option>
                        <option value="trade" <?php echo e(($logFilter ?? 'all') === 'trade' ? 'selected' : ''); ?>>Trade</option>
                        <option value="alert" <?php echo e(($logFilter ?? 'all') === 'alert' ? 'selected' : ''); ?>>Alert</option>
                        <option value="status" <?php echo e(($logFilter ?? 'all') === 'status' ? 'selected' : ''); ?>>Bot</option>
                    </select>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table bot-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Category</th>
                            <th>Event</th>
                            <th>Result</th>
                            <th>Description</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $activityLogs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $activity): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php
                                 $detailContext = $activity->detail_context ?? [];
                                 $isAlertActivity = $activity->type === 'alert';
                                 $isStatusActivity = $activity->type === 'status';
                                 $categoryLabel = $isAlertActivity ? 'Alert' : ($isStatusActivity ? 'Bot' : 'Trade');
                                 $categoryBadgeClass = $isAlertActivity
                                     ? 'bot-badge-category-alert'
                                     : ($isStatusActivity ? 'bot-badge-category-bot' : 'bot-badge-category-trade');
                                 $resultContext = $activity->result_context ?? [];
                                 $resultLabel = $resultContext['label'] ?? '--';
                                 $resultTone = $resultContext['tone'] ?? 'bot-muted';
                                 $eventTone = $resultContext['event_tone'] ?? 'bot-row-value';
                            ?>
                            <tr>
                                <td><?php echo e($formatBotDate($activity->created_at)); ?></td>
                                <td>
                                    <span class="bot-badge <?php echo e($categoryBadgeClass); ?>">
                                        <?php echo e($categoryLabel); ?>

                                    </span>
                                </td>
                                <td><strong class="<?php echo e($eventTone); ?>"><?php echo e($isStatusActivity ? str_replace('_', ' ', ucwords($activity->name, '_')) : str_replace('_', ' ', ucfirst($activity->name))); ?></strong>
                                    <?php if($activity->executionTarget?->exchangeApiKey): ?>
                                        <div class="bot-row-meta"><?php echo e($activity->executionTarget->exchangeApiKey->exchange?->displayLabel() ?? 'Exchange'); ?> — <?php echo e($activity->executionTarget->exchangeApiKey->name); ?></div>
                                    <?php endif; ?>
                                    <?php if(($detailContext['close_reason'] ?? null) === 'take_profit'): ?>
                                        <span class="bot-badge bot-badge-active ms-2" style="font-size: 10px;">TP</span>
                                    <?php elseif(($detailContext['close_reason'] ?? null) === 'stop_loss'): ?>
                                        <span class="bot-badge bot-badge-error ms-2" style="font-size: 10px;">SL</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="<?php echo e($resultTone); ?>"><?php echo e($resultLabel); ?></span>
                                    <?php $__currentLoopData = $resultContext['amounts'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $label => $amount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <small class="d-block bot-muted"><?php echo e($label); ?> · <?php echo e($amount); ?></small>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </td>
                                <td class="bot-table-message bot-muted"><?php echo e($activity->description ?: '--'); ?></td>
                                <td>
                                    <?php if($detailContext['has_details'] ?? false): ?>
                                        <button class="btn btn-bot-details btn-xs btn-details"
                                                data-title="<?php echo e($detailContext['title'] ?? 'Details'); ?>"
                                                data-json="<?php echo e(!is_null($detailContext['technical_data'] ?? null) ? json_encode($detailContext['technical_data']) : ''); ?>"
                                                data-message="<?php echo e($detailContext['message'] ?? ''); ?>"
                                                <?php if(!empty($detailContext['resolved_data'])): ?> data-resolved="<?php echo e(json_encode($detailContext['resolved_data'])); ?>" <?php endif; ?>>
                                            Details
                                        </button>
                                    <?php else: ?>
                                        <span class="bot-muted">--</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="6">
                                    <div class="bot-empty">
                                        <span class="bot-empty-icon"><i class="fas fa-receipt"></i></span>
                                        <h6 class="bot-card-title mb-2">No activity logs yet</h6>
                                        <p class="bot-muted mb-0">Logs appear here after webhook attempts or trade execution.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if($activityLogs->hasPages()): ?>
                <div class="p-3 border-top border-secondary">
                    <?php echo e($activityLogs->links()); ?>

                </div>
            <?php endif; ?>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('modals'); ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'detailsModal','theme' => 'dark','size' => 'lg','bodyClass' => 'p-0','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'detailsModal','theme' => 'dark','size' => 'lg','bodyClass' => 'p-0','footerAlign' => 'end']); ?>
         <?php $__env->slot('header', null, []); ?> 
            <h5 id="detailsModalTitle" class="modal-title text-white">Details</h5>
         <?php $__env->endSlot(); ?>

        <div id="resolvedSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="bot-panel-title mb-0" style="font-size: 0.9rem; font-weight: 600;">Interpretation</h6>
                <span class="badge bot-log-system-badge px-2" style="font-size: 10px;">SYSTEM RESOLVED</span>
            </div>
            <div id="resolvedGrid" class="row g-3"></div>
        </div>
        <div id="messageSection" class="bot-log-modal-section p-4 border-bottom d-none">
            <h6 class="bot-panel-title mb-2" style="font-size: 0.9rem; font-weight: 600;">Reason</h6>
            <p id="detailsMessage" class="bot-muted mb-0"></p>
        </div>
        <div id="payloadSection" class="p-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h6 id="payloadLabel" class="bot-panel-title mb-0" style="font-size: 0.9rem; font-weight: 600;">Technical Data</h6>
                <button class="btn btn-link btn-xs text-muted p-0 text-decoration-none" id="copyDetails">
                    <i class="far fa-copy me-1"></i> Copy JSON
                </button>
            </div>
            <div class="bot-code-container mt-2">
                <pre id="detailsJson" class="bot-code-box mb-0" style="max-height: 400px; overflow-y: auto; font-size: 0.82rem; border: none; background: #0c0d10; color: #a5acb9; padding: 16px; border-radius: 8px;"></pre>
            </div>
        </div>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/bot-show.js'); ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('user.bots.partials.copy-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\logs.blade.php ENDPATH**/ ?>