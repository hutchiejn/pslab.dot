
<?php $__env->startSection('title', admin_lang('System Operations')); ?>
<?php $__env->startSection('container', 'container-max-xxl'); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $schedulerBadges = [
            'healthy' => 'bg-success',
            'running' => 'bg-info',
            'failed' => 'bg-danger',
            'missed' => 'bg-danger',
            'skipped' => 'bg-warning text-dark',
            'never' => 'bg-secondary',
            'invalid' => 'bg-danger',
        ];
        $queueBadges = [
            'idle' => 'bg-secondary',
            'processing' => 'bg-info',
            'waiting' => 'bg-warning text-dark',
            'delayed' => 'bg-danger',
        ];
        $runBadges = [
            'success' => 'bg-success',
            'running' => 'bg-info',
            'retrying' => 'bg-warning text-dark',
            'skipped' => 'bg-warning text-dark',
            'failed' => 'bg-danger',
        ];
        $schedulerLabels = [
            'healthy' => admin_lang('Healthy'),
            'running' => admin_lang('Running'),
            'failed' => admin_lang('Failed'),
            'missed' => admin_lang('Missed'),
            'skipped' => admin_lang('Skipped'),
            'never' => admin_lang('Not observed'),
            'invalid' => admin_lang('Invalid schedule'),
        ];
        // ponytail: presentation-only grouping; recovery eligibility remains service-owned.
        $rerunnableAttentionTasks = $attentionTasks->filter(fn ($task) => (bool) $task->can_rerun)->values();
        $reviewOnlyAttentionTasks = $attentionTasks->reject(fn ($task) => (bool) $task->can_rerun)->values();
    ?>

    <?php if (! ($monitorReady)): ?>
        <div class="alert alert-warning p-4 mb-4">
            <div class="d-flex align-items-start gap-3">
                <i class="fa-solid fa-triangle-exclamation fa-2x"></i>
                <div>
                    <h5 class="mb-1"><?php echo e(admin_lang('Operations monitoring is not initialized')); ?></h5>
                    <p class="mb-0">
                        <?php echo e(admin_lang('Run the pending database migrations, then allow the scheduler to complete one tick.')); ?>

                    </p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="row align-items-center g-3">
                <div class="col">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-primary"><?php echo e(admin_lang('System')); ?></span>
                        <span class="text-muted small">
                            <i class="fa-regular fa-clock me-1"></i><?php echo e(admin_lang('Updated')); ?> <?php echo e($refreshedAt->diffForHumans()); ?>

                        </span>
                    </div>
                    <h5 class="mb-1"><?php echo e(admin_lang('Scheduler and Queue Operations')); ?></h5>
                    <p class="text-muted mb-0">
                        <?php echo e(admin_lang('Monitor scheduled commands, queue health, recent execution history, and recover approved tasks.')); ?>

                    </p>
                </div>
                <div class="col-12 col-lg-auto">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?php echo e(route('admin.system.cronjob.index')); ?>" class="btn btn-outline-secondary">
                            <i class="fa-regular fa-clock me-2"></i><?php echo e(admin_lang('Cron Job')); ?>

                        </a>
                        <a href="<?php echo e(route('admin.system.operations.index')); ?>" class="btn btn-primary">
                            <i class="fa-solid fa-rotate me-2"></i><?php echo e(admin_lang('Refresh')); ?>

                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Monitored Tasks')); ?></p>
                            <strong class="fs-3"><?php echo e(number_format($summary['scheduled_total'])); ?></strong>
                        </div>
                        <span class="text-primary fs-4"><i class="fa-regular fa-calendar-check"></i></span>
                    </div>
                    <div class="small text-muted mt-2"><?php echo e(admin_lang('Configured scheduler entries')); ?></div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Needs Attention')); ?></p>
                            <strong class="fs-3"><?php echo e(number_format($summary['scheduled_attention'])); ?></strong>
                        </div>
                        <span class="<?php echo e($summary['scheduled_attention'] > 0 ? 'text-danger' : 'text-success'); ?> fs-4">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2">
                        <?php echo e(number_format($summary['scheduled_rerunnable'])); ?> <?php echo e(admin_lang('can run now')); ?> · <?php echo e(number_format(max(0, $summary['scheduled_attention'] - $summary['scheduled_rerunnable']))); ?> <?php echo e(admin_lang('review only')); ?>

                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Queue Activity')); ?></p>
                            <strong class="fs-3"><?php echo e(number_format($summary['queue_waiting'])); ?></strong>
                        </div>
                        <span class="<?php echo e($summary['queue_delayed'] > 0 ? 'text-danger' : 'text-info'); ?> fs-4">
                            <i class="fa-solid fa-layer-group"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2">
                        <?php echo e(number_format($summary['queue_processing'])); ?> <?php echo e(admin_lang('processing')); ?>

                        · <?php echo e(number_format($summary['queue_delayed'])); ?> <?php echo e(admin_lang('delayed')); ?>

                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1"><?php echo e(admin_lang('Recent Failures')); ?></p>
                            <strong class="fs-3"><?php echo e(number_format($summary['queue_failed_24h'])); ?></strong>
                        </div>
                        <span class="<?php echo e($summary['queue_failed_24h'] > 0 ? 'text-danger' : 'text-success'); ?> fs-4">
                            <i class="fa-solid fa-circle-exclamation"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2"><?php echo e(admin_lang('Failed queue records in the last 24 hours')); ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if($attentionTasks->isNotEmpty()): ?>
        <div class="card border-danger mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <i class="fa-solid fa-triangle-exclamation text-danger"></i>
                        <span class="fw-semibold"><?php echo e(admin_lang('Attention Required')); ?></span>
                        <span class="badge bg-danger"><?php echo e(number_format($attentionTasks->count())); ?></span>
                    </div>
                    <small class="text-muted">
                        <?php echo e(admin_lang('Recover browser-safe tasks first. Review-only items stay available in the Scheduler section below.')); ?>

                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge bg-primary">
                        <?php echo e(number_format($rerunnableAttentionTasks->count())); ?> <?php echo e(admin_lang('can run now')); ?>

                    </span>
                    <span class="badge bg-light text-dark border">
                        <?php echo e(number_format($reviewOnlyAttentionTasks->count())); ?> <?php echo e(admin_lang('review only')); ?>

                    </span>
                </div>
            </div>

            <?php if($rerunnableAttentionTasks->isNotEmpty()): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th><?php echo e(admin_lang('Task')); ?></th>
                                <th><?php echo e(admin_lang('Status')); ?></th>
                                <th><?php echo e(admin_lang('Last Observed')); ?></th>
                                <th><?php echo e(admin_lang('Issue')); ?></th>
                                <th class="text-end"><?php echo e(admin_lang('Safe Recovery')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $rerunnableAttentionTasks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $task): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo e($task->name); ?></div>
                                        <small class="text-muted"><code><?php echo e($task->expression); ?></code></small>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo e($schedulerBadges[$task->health] ?? 'bg-secondary'); ?>">
                                            <?php echo e($schedulerLabels[$task->health] ?? strtoupper($task->health)); ?>

                                        </span>
                                    </td>
                                    <td>
                                        <?php echo e($task->last_started_at ? \Carbon\Carbon::parse($task->last_started_at)->diffForHumans() : admin_lang('Never')); ?>

                                    </td>
                                    <td style="min-width: 240px;">
                                        <?php if($task->last_error_summary): ?>
                                            <span class="text-danger"><?php echo e($task->last_error_summary); ?></span>
                                        <?php elseif($task->health === 'missed'): ?>
                                            <span class="text-muted"><?php echo e(admin_lang('No monitored execution was observed after its expected run time.')); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted"><?php echo e(admin_lang('This approved task can be safely requested from the admin console.')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <form method="POST"
                                            action="<?php echo e(route('admin.system.operations.run', $task->task_key)); ?>"
                                            class="d-inline-block">
                                            <?php echo csrf_field(); ?>
                                            <button type="submit" class="btn btn-primary btn-sm action-confirm"
                                                title="<?php echo e(admin_lang('Run this approved recovery command now')); ?>">
                                                <i class="fa-solid fa-play me-1"></i><?php echo e(admin_lang('Run now')); ?>

                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body py-4 text-center">
                    <i class="fa-solid fa-shield-halved text-muted fs-3 d-block mb-2"></i>
                    <div class="fw-semibold mb-1"><?php echo e(admin_lang('No browser-safe recovery is available')); ?></div>
                    <div class="text-muted small">
                        <?php echo e(admin_lang('The remaining items require manual review rather than a one-click rerun.')); ?>

                    </div>
                </div>
            <?php endif; ?>

            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 text-muted small">
                <span>
                    <i class="fa-solid fa-shield-halved me-1"></i>
                    <?php echo e(admin_lang('Failed queue jobs and destructive or arbitrary commands remain review-only to prevent duplicate side effects.')); ?>

                </span>
                <?php if($reviewOnlyAttentionTasks->isNotEmpty()): ?>
                    <a href="#operations-scheduler" class="text-decoration-none">
                        <?php echo e(admin_lang('Review')); ?> <?php echo e(number_format($reviewOnlyAttentionTasks->count())); ?> <?php echo e(admin_lang('in Scheduler')); ?>

                        <i class="fa-solid fa-arrow-down ms-1"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-4" id="operations-scheduler">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-semibold"><i class="fa-regular fa-clock me-2"></i><?php echo e(admin_lang('Scheduler')); ?></div>
                <small class="text-muted"><?php echo e(admin_lang('All configured tasks, including review-only attention items.')); ?></small>
            </div>
            <small class="text-muted"><?php echo e(admin_lang('Missed means no monitored run was observed within 90 seconds after a due time.')); ?></small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th><?php echo e(admin_lang('Task')); ?></th>
                        <th><?php echo e(admin_lang('Schedule')); ?></th>
                        <th><?php echo e(admin_lang('Status')); ?></th>
                        <th><?php echo e(admin_lang('Last Started')); ?></th>
                        <th><?php echo e(admin_lang('Last Finished')); ?></th>
                        <th><?php echo e(admin_lang('Next Due')); ?></th>
                        <th><?php echo e(admin_lang('Duration')); ?></th>
                        <th class="text-end"><?php echo e(admin_lang('Action')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $scheduledTasks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $task): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td style="min-width: 220px;">
                                <div class="fw-semibold"><?php echo e($task->name); ?></div>
                                <?php if($task->last_error_summary): ?>
                                    <small class="text-danger d-block mt-1"><?php echo e($task->last_error_summary); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo e($task->expression); ?></code></td>
                            <td>
                                <span class="badge <?php echo e($schedulerBadges[$task->health] ?? 'bg-secondary'); ?>">
                                    <?php echo e($schedulerLabels[$task->health] ?? strtoupper($task->health)); ?>

                                </span>
                            </td>
                            <td><?php echo e($task->last_started_at ? \Carbon\Carbon::parse($task->last_started_at)->diffForHumans() : admin_lang('Never')); ?></td>
                            <td><?php echo e($task->last_finished_at ? \Carbon\Carbon::parse($task->last_finished_at)->diffForHumans() : '—'); ?></td>
                            <td><?php echo e($task->next_due_at ? $task->next_due_at->diffForHumans() : '—'); ?></td>
                            <td><?php echo e($task->last_duration_ms !== null ? number_format($task->last_duration_ms) . ' ms' : '—'); ?></td>
                            <td class="text-end">
                                <?php if($task->can_rerun): ?>
                                    <form method="POST"
                                        action="<?php echo e(route('admin.system.operations.run', $task->task_key)); ?>"
                                        class="d-inline-block">
                                        <?php echo csrf_field(); ?>
                                        <button type="submit" class="btn btn-outline-primary btn-sm action-confirm">
                                            <i class="fa-solid fa-play me-1"></i><?php echo e(admin_lang('Run now')); ?>

                                        </button>
                                    </form>
                                <?php elseif(in_array($task->health, ['failed', 'missed', 'invalid'], true)): ?>
                                    <span class="text-muted small"><?php echo e(admin_lang('Manual review')); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                <i class="fa-regular fa-clock d-block fs-3 mb-2"></i>
                                <?php echo e(admin_lang('No scheduler observations yet. The next scheduler tick will register configured tasks.')); ?>

                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><i class="fa-solid fa-layer-group me-2"></i><?php echo e(admin_lang('Queue Health')); ?></div>
            <small class="text-muted"><?php echo e(admin_lang('Delayed = a waiting job is older than two minutes.')); ?></small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th><?php echo e(admin_lang('Queue')); ?></th>
                        <th><?php echo e(admin_lang('Status')); ?></th>
                        <th><?php echo e(admin_lang('Waiting')); ?></th>
                        <th><?php echo e(admin_lang('Processing')); ?></th>
                        <th><?php echo e(admin_lang('Failed 24h')); ?></th>
                        <th><?php echo e(admin_lang('Oldest Waiting')); ?></th>
                        <th><?php echo e(admin_lang('Last Completed Signal')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__currentLoopData = $queues; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $queue): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><code><?php echo e($queue->queue); ?></code></td>
                            <td>
                                <span class="badge <?php echo e($queueBadges[$queue->health] ?? 'bg-secondary'); ?>">
                                    <?php echo e(strtoupper($queue->health)); ?>

                                </span>
                            </td>
                            <td><?php echo e(number_format($queue->waiting)); ?></td>
                            <td><?php echo e(number_format($queue->processing)); ?></td>
                            <td>
                                <span class="<?php echo e($queue->failed_24h > 0 ? 'text-danger fw-semibold' : ''); ?>">
                                    <?php echo e(number_format($queue->failed_24h)); ?>

                                </span>
                            </td>
                            <td><?php echo e($queue->oldest_waiting_at ? $queue->oldest_waiting_at->diffForHumans() : '—'); ?></td>
                            <td>
                                <?php if($queue->last_job_finished_at): ?>
                                    <span><?php echo e($queue->last_job_finished_at->diffForHumans()); ?></span>
                                    <?php if($queue->last_job_status): ?>
                                        <small class="text-muted">(<?php echo e($queue->last_job_status); ?>)</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer text-muted small">
            <?php echo e(admin_lang('An idle queue does not prove a worker is alive. If waiting work becomes delayed, check the managed worker process.')); ?>

        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-7">
            <div class="card h-100">
                <div class="card-header">
                    <i class="fa-solid fa-clock-rotate-left me-2"></i><?php echo e(admin_lang('Recent Scheduler Runs')); ?>

                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th><?php echo e(admin_lang('Task')); ?></th>
                                <th><?php echo e(admin_lang('Status')); ?></th>
                                <th><?php echo e(admin_lang('Finished')); ?></th>
                                <th><?php echo e(admin_lang('Duration')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__empty_1 = true; $__currentLoopData = $recentSchedulerRuns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo e($run->name); ?></div>
                                        <?php if($run->context_label): ?>
                                            <span class="badge bg-light text-dark border mt-1"><?php echo e($run->context_label); ?></span>
                                        <?php endif; ?>
                                        <?php if($run->error_summary): ?>
                                            <small class="text-danger d-block mt-1"><?php echo e($run->error_summary); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo e($runBadges[$run->status] ?? 'bg-secondary'); ?>">
                                            <?php echo e(strtoupper($run->status)); ?>

                                        </span>
                                    </td>
                                    <td><?php echo e($run->finished_at ? $run->finished_at->diffForHumans() : ($run->started_at ? $run->started_at->diffForHumans() : '—')); ?></td>
                                    <td><?php echo e($run->duration_ms !== null ? number_format($run->duration_ms) . ' ms' : '—'); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-5">
                                        <?php echo e(admin_lang('No scheduler execution history has been observed yet.')); ?>

                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card h-100">
                <div class="card-header">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e(admin_lang('Recent Failed Jobs')); ?>

                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th><?php echo e(admin_lang('Job')); ?></th>
                                <th><?php echo e(admin_lang('Queue')); ?></th>
                                <th><?php echo e(admin_lang('Failed')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__empty_1 = true; $__currentLoopData = $recentFailures; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $failure): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo e($failure->name); ?></div>
                                        <?php if($failure->error_summary): ?>
                                            <small class="text-danger d-block mt-1"><?php echo e($failure->error_summary); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo e($failure->queue); ?></code></td>
                                    <td><?php echo e($failure->failed_at ? $failure->failed_at->diffForHumans() : '—'); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-5">
                                        <i class="fa-regular fa-circle-check text-success d-block fs-3 mb-2"></i>
                                        <?php echo e(admin_lang('No failed jobs found.')); ?>

                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer text-muted small">
                    <i class="fa-solid fa-shield-halved me-1"></i>
                    <?php echo e(admin_lang('Failed queue jobs are review-only here because retrying an exchange mutation can duplicate side effects.')); ?>

                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><i class="fa-solid fa-list-check me-2"></i><?php echo e(admin_lang('Recent Queue Executions')); ?></div>
            <small class="text-muted"><?php echo e(admin_lang('Sanitized execution metadata only')); ?></small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th><?php echo e(admin_lang('Job')); ?></th>
                        <th><?php echo e(admin_lang('Queue')); ?></th>
                        <th><?php echo e(admin_lang('Status')); ?></th>
                        <th><?php echo e(admin_lang('Attempt')); ?></th>
                        <th><?php echo e(admin_lang('Finished')); ?></th>
                        <th><?php echo e(admin_lang('Duration')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $recentRuns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?php echo e($run->name); ?></div>
                                <?php if($run->context_label): ?>
                                    <small class="text-muted d-block"><?php echo e($run->context_label); ?></small>
                                <?php endif; ?>
                                <?php if($run->error_summary): ?>
                                    <small class="text-danger d-block mt-1"><?php echo e($run->error_summary); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo e($run->queue ?: 'default'); ?></code></td>
                            <td>
                                <span class="badge <?php echo e($runBadges[$run->status] ?? 'bg-secondary'); ?>">
                                    <?php echo e(strtoupper($run->status)); ?>

                                </span>
                            </td>
                            <td><?php echo e(number_format($run->attempt)); ?></td>
                            <td><?php echo e($run->finished_at ? $run->finished_at->diffForHumans() : ($run->started_at ? $run->started_at->diffForHumans() : '—')); ?></td>
                            <td><?php echo e($run->duration_ms !== null ? number_format($run->duration_ms) . ' ms' : '—'); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <?php echo e(admin_lang('No queue execution history has been observed yet.')); ?>

                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\system\operations.blade.php ENDPATH**/ ?>