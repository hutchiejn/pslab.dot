<?php
    $dashboardBots = $workspace['bots'] ?? collect();
    $dashboardActivity = $workspace['activity'] ?? collect();
    $dashboardCanControl = !app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
?>
<section class="acx-trading-workspace">
    <article id="dashboardBotController" class="card-v border p-3 card-no-hover acx-surface acx-workspace-card">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h4 class="acx-dashboard-chart-title mb-0">Bot Controller</h4><a href="<?php echo e(route('user.bots.index')); ?>" class="acx-workspace-link">View All Bots <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></a></div>
        <p class="acx-dashboard-chart-copy">Your most recent bots, with active bots first. Pause closes any open position after confirmation.</p>
        <div class="acx-controller-list">
            <?php $__empty_1 = true; $__currentLoopData = $dashboardBots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="acx-controller-row">
                    <span class="acx-controller-icon" aria-hidden="true"><i class="fas <?php echo e($bot->status ? 'fa-robot' : 'fa-pause'); ?>"></i></span>
                    <div class="acx-controller-info"><a href="<?php echo e(route('user.bots.show', $bot)); ?>"><?php echo e($bot->name); ?></a><small><?php echo e($bot->symbol); ?> · <?php echo e($bot->executionTargets->count() > 1 ? $bot->executionTargets->count() . ' execution targets' : ($bot->exchangeApiKey?->exchange?->displayLabel() ?? 'Exchange unavailable')); ?></small></div>
                    <span class="badge-soft <?php echo e($bot->status ? 'badge-ok' : 'badge-warn'); ?>"><?php echo e($bot->status ? 'Active' : 'Paused'); ?></span>
                    <?php if($dashboardCanControl): ?>
                        <form id="dashboardBotStatus-<?php echo e($bot->id); ?>" action="<?php echo e($bot->status ? route('user.bots.pause', $bot) : route('user.bots.resume', $bot)); ?>" method="POST" class="m-0" data-ajax-submit>
                            <?php echo csrf_field(); ?>
                            <?php if($bot->status): ?><input type="hidden" name="pause_request_id" value="<?php echo e($workspace['pause_ids'][$bot->id]); ?>"><?php endif; ?>
                            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#dashboardBotStatusModal" data-dashboard-bot-status
                                data-form-id="dashboardBotStatus-<?php echo e($bot->id); ?>" data-bot-name="<?php echo e($bot->name); ?>" data-bot-action="<?php echo e($bot->status ? 'pause' : 'resume'); ?>"><?php echo e($bot->status ? 'Pause' : 'Resume'); ?></button>
                        </form>
                    <?php endif; ?>
                    <a href="<?php echo e(route('user.bots.show', $bot)); ?>#webhook-setup" class="acx-workspace-link" aria-label="Setup guide for <?php echo e($bot->name); ?>"><i class="fas fa-link" aria-hidden="true"></i></a>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="acx-stat-copy mb-0">No bots yet. Create your first bot to start tracking recorded performance and activity here.</p>
            <?php endif; ?>
        </div>
    </article>
    <article class="card-v border p-3 card-no-hover acx-surface acx-workspace-card">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h4 class="acx-dashboard-chart-title mb-0">Execution Stream</h4><a href="<?php echo e(route('user.operations.index')); ?>" class="acx-workspace-link">Operations <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></a></div>
        <div class="acx-activity-filters mb-3" role="group" aria-label="Filter execution activity">
            <?php $__currentLoopData = ['all' => 'All Logs', 'tradingview' => 'TradingView', 'manual' => 'Manual']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $source => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><button type="button" class="acx-activity-filter<?php echo e($source === 'all' ? ' is-active' : ''); ?>" data-dashboard-activity-filter="<?php echo e($source); ?>" aria-pressed="<?php echo e($source === 'all' ? 'true' : 'false'); ?>"><?php echo e($label); ?></button><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
        <div class="acx-activity-list">
            <?php $__currentLoopData = $dashboardActivity; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $activity): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="acx-activity-row" data-dashboard-activity-source="<?php echo e($activity['source']); ?>">
                    <span class="acx-activity-icon" aria-hidden="true"><i class="fas <?php echo e($activity['source'] === 'tradingview' ? 'fa-bolt' : 'fa-exchange-alt'); ?>"></i></span>
                    <div><a href="<?php echo e($activity['bot_url']); ?>"><?php echo e($activity['name']); ?></a><small><?php echo e($activity['bot_name']); ?> <?php if($activity['pnl'] !== null): ?> · <span class="<?php echo e($activity['pnl'] > 0 ? 'text-success' : ($activity['pnl'] < 0 ? 'text-danger' : '')); ?>"><?php echo e(number_format($activity['pnl'], 2)); ?> USDT</span><?php endif; ?></small></div>
                    <time datetime="<?php echo e($activity['at']?->toIso8601String()); ?>" title="<?php echo e(app(\App\Services\UserTimezoneService::class)->formatDateForUser($activity['at'], authUser())); ?>"><?php echo e($activity['at']?->diffForHumans()); ?></time>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            <p class="acx-stat-copy mb-0" data-dashboard-activity-empty <?php if($dashboardActivity->isNotEmpty()): ?> hidden <?php endif; ?>>No recorded activity for this view yet.</p>
        </div>
        <small class="acx-activity-note">Recent recorded events. Refresh the page for new activity.</small>
    </article>
</section>
<?php $__env->startPush('modals'); ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'dashboardBotStatusModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'dashboardBotStatusModal','theme' => 'dark','footerAlign' => 'end']); ?>
         <?php $__env->slot('header', null, []); ?> <h5 class="modal-title" data-dashboard-status-title>Update Bot Status?</h5> <?php $__env->endSlot(); ?>
        <p class="bot-muted mb-0" data-dashboard-status-copy></p>
         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="" class="btn btn-primary btn-sm" data-dashboard-status-confirm data-processing-submit data-processing-text="Processing...">Confirm</button>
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
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\gallery\partials\trading-workspace.blade.php ENDPATH**/ ?>