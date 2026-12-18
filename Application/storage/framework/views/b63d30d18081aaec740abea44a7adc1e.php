<?php $__env->startSection('title', 'Operations'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $healthClass = function ($health) {
            return match ($health) {
                'healthy', 'idle' => 'bot-badge-active',
                'processing', 'running', 'waiting' => 'bot-badge-draft',
                'failed', 'missed', 'invalid', 'delayed', 'attention' => 'bot-badge-error',
                default => 'bot-badge-neutral',
            };
        };
        $healthLabel = function ($health) {
            return match ($health) {
                'healthy' => 'Healthy',
                'idle' => 'Available',
                'processing' => 'Processing',
                'running' => 'Running',
                'waiting' => 'Waiting',
                'failed' => 'Failed',
                'missed' => 'Missed',
                'invalid' => 'Needs attention',
                'delayed' => 'Delayed',
                'attention' => 'Needs attention',
                'never' => 'Not observed yet',
                default => ucfirst((string) $health),
            };
        };
        $overallHealthy = $summary['attention'] === 0 && $summary['system_attention'] === 0;
    ?>

    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-wave-square"></i> Bot Operations</span>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h5 class="mb-0">Operations status</h5>
                    <span class="bot-badge <?php echo e($overallHealthy ? 'bot-badge-active' : 'bot-badge-error'); ?>">
                        <i class="fas <?php echo e($overallHealthy ? 'fa-check-circle' : 'fa-exclamation-circle'); ?>"></i>
                        <?php echo e($overallHealthy ? 'All clear' : 'Attention needed'); ?>

                    </span>
                    <span class="bot-badge bot-badge-neutral">
                        <i class="far fa-clock"></i> Updated <?php echo e($refreshedAt->diffForHumans()); ?>

                    </span>
                </div>
                <p class="mb-0">
                    Track bot-related background activity and shared automation checks for your account.
                    This page is read-only and never exposes other users, API credentials, raw queue payloads, or stack traces.
                </p>
            </div>
            <div class="bot-card-actions">
                <a href="<?php echo e(route('user.operations.index', $selectedBot ? ['bot' => $selectedBot->hash] : [])); ?>" class="btn btn-light btn-md">
                    <i class="fas fa-sync-alt me-2"></i>Refresh
                </a>
                <a href="<?php echo e(route('user.bots.index')); ?>" class="btn btn-primary btn-md">
                    <i class="fas fa-robot me-2"></i>View Bots
                </a>
            </div>
        </div>

        <?php if(!$monitorReady): ?>
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Operations monitoring is not fully ready</strong>
                    <span>Some history may be unavailable until monitoring migrations are applied and workers process new jobs.</span>
                </div>
            </div>
        <?php elseif(!$overallHealthy): ?>
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-circle-info mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Some activity needs attention</strong>
                    <span>Review highlighted bot activity or shared automation health below. This does not automatically mean your bot failed.</span>
                </div>
            </div>
        <?php endif; ?>

        <div class="bot-panel bot-panel-with-filter mb-3">
            <div class="bot-panel-header align-items-center">
                <div class="d-flex align-items-start gap-3">
                    <span class="bot-tab-icon"><i class="fas fa-filter"></i></span>
                    <div>
                        <h6 class="bot-panel-title mb-1">View scope</h6>
                        <p class="bot-panel-subtitle mb-0">
                            <?php echo e($selectedBot ? 'Showing activity for the selected bot.' : 'Showing activity across all of your bots.'); ?>

                        </p>
                    </div>
                </div>
                <form method="GET" action="<?php echo e(route('user.operations.index')); ?>" class="bot-filter-bar align-items-end">
                    <div>
                        <label for="operationsBotFilter" class="form-label bot-label mb-2">Bot</label>
                        <select id="operationsBotFilter" name="bot" class="form-select">
                            <option value="">All my bots</option>
                            <?php $__currentLoopData = $bots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($bot->hash); ?>" <?php if($selectedBot && $selectedBot->id === $bot->id): echo 'selected'; endif; ?>>
                                    <?php echo e($bot->name); ?> · <?php echo e($bot->symbol); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-light">Apply</button>
                </form>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-robot me-1"></i>Bots in Scope</span>
                    <div class="bot-metric-value fs-4"><?php echo e($summary['bots']); ?></div>
                    <div class="bot-muted small mt-1"><?php echo e($selectedBot ? 'Selected bot' : 'Included in this view'); ?></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-spinner me-1"></i>In Progress</span>
                    <div class="bot-metric-value fs-4"><?php echo e($summary['processing']); ?></div>
                    <div class="bot-muted small mt-1">Bot actions currently running</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-triangle-exclamation me-1"></i>Needs Attention</span>
                    <div class="bot-metric-value fs-4"><?php echo e($summary['attention']); ?></div>
                    <div class="bot-muted small mt-1">Issues affecting your bots</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-server me-1"></i>System Checks</span>
                    <div class="bot-metric-value fs-4"><?php echo e($summary['system_attention']); ?></div>
                    <div class="bot-muted small mt-1">Shared automation checks needing review</div>
                </div>
            </div>
        </div>

        <div class="bot-panel mb-3">
            <div class="bot-panel-header">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h6 class="bot-panel-title mb-0">Your Bot Operations</h6>
                        <span class="bot-badge bot-badge-neutral"><?php echo e($operations->count()); ?> shown</span>
                    </div>
                    <p class="bot-panel-subtitle mb-0">
                        Scale-In, protection, scheduled action, webhook, and close synchronization activity for your bots.
                    </p>
                </div>
            </div>
            <div class="bot-panel-body">
                <?php $__empty_1 = true; $__currentLoopData = $operations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $operation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php if($loop->first): ?>
                        <div class="table-responsive">
                            <table class="table bot-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Bot</th>
                                        <th>Operation</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th>What this means</th>
                                    </tr>
                                </thead>
                                <tbody>
                    <?php endif; ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo e(route('user.bots.show', $operation->bot->hash)); ?>" class="text-decoration-none fw-semibold">
                                                <?php echo e($operation->bot->display_name); ?>

                                            </a>
                                            <div class="bot-muted small">
                                                <?php echo e($operation->bot->exchange_label); ?> · <?php echo e($operation->bot->symbol); ?>

                                            </div>
                                        </td>
                                        <td><?php echo e($operation->label); ?></td>
                                        <td>
                                            <span class="bot-badge <?php echo e($healthClass($operation->health)); ?>">
                                                <?php echo e($operation->status); ?>

                                            </span>
                                        </td>
                                        <td><?php echo e($operation->occurred_at?->diffForHumans() ?? 'Unknown'); ?></td>
                                        <td class="bot-muted">
                                            <?php echo e($operation->message ?: ($operation->health === 'processing' ? 'The system is working on this operation.' : 'No action required.')); ?>

                                        </td>
                                    </tr>
                    <?php if($loop->last): ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="text-center py-4">
                        <span class="bot-empty-icon"><i class="fas fa-check-circle"></i></span>
                        <h6 class="bot-card-title mb-2">No bot operations need attention</h6>
                        <p class="bot-muted mb-0">Pending, failed, or recently completed bot activity will appear here when relevant.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7">
                <div class="bot-panel h-100">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">System Checks</h6>
                            <p class="bot-panel-subtitle mb-0">
                                Shared scheduler checks that support bot automation. Technical command text and server details stay hidden.
                            </p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        <?php $__empty_1 = true; $__currentLoopData = $systemChecks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $check): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php if($loop->first): ?>
                                <div class="table-responsive">
                                    <table class="table bot-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Service</th>
                                                <th>Status</th>
                                                <th>Last completed</th>
                                                <th>Next expected</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                            <?php endif; ?>
                                            <tr>
                                                <td><strong><?php echo e($check->label); ?></strong></td>
                                                <td>
                                                    <span class="bot-badge <?php echo e($healthClass($check->health)); ?>">
                                                        <?php echo e($healthLabel($check->health)); ?>

                                                    </span>
                                                </td>
                                                <td><?php echo e($check->last_finished_at?->diffForHumans() ?? 'Not observed yet'); ?></td>
                                                <td><?php echo e($check->next_due_at?->diffForHumans() ?? 'Unknown'); ?></td>
                                            </tr>
                            <?php if($loop->last): ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <div class="text-center py-4">
                                <span class="bot-empty-icon"><i class="fas fa-clock"></i></span>
                                <h6 class="bot-card-title mb-2">No scheduler history yet</h6>
                                <p class="bot-muted mb-0">History appears after the scheduler runs with Operations monitoring enabled.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="bot-panel h-100">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">Background Services</h6>
                            <p class="bot-panel-subtitle mb-0">
                                Safe aggregate worker and queue status. Queue counts and other users' jobs stay private.
                            </p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        <div class="d-grid gap-3">
                            <?php $__empty_1 = true; $__currentLoopData = $queueServices; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $service): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="bot-list-card">
                                    <div class="d-flex align-items-center justify-content-between gap-3">
                                        <div>
                                            <strong><?php echo e($service->label); ?></strong>
                                            <div class="bot-muted small mt-1">
                                                Last observed <?php echo e($service->last_job_finished_at?->diffForHumans() ?? 'when a job is processed'); ?>

                                            </div>
                                        </div>
                                        <span class="bot-badge <?php echo e($healthClass($service->health)); ?>">
                                            <?php echo e($healthLabel($service->health)); ?>

                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="text-center py-4">
                                    <span class="bot-empty-icon"><i class="fas fa-layer-group"></i></span>
                                    <h6 class="bot-card-title mb-2">No background service history yet</h6>
                                    <p class="bot-muted mb-0">Service status appears after queue workers process monitored jobs.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Recent Activity</h6>
                    <p class="bot-panel-subtitle mb-0">
                        Recent bot-related background processing for your account. This remains diagnostic history, not a command console.
                    </p>
                </div>
            </div>
            <div class="bot-panel-body">
                <?php $__empty_1 = true; $__currentLoopData = $recentRuns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $run): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php if($loop->first): ?>
                        <div class="table-responsive">
                            <table class="table bot-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Bot</th>
                                        <th>Job</th>
                                        <th>Service</th>
                                        <th>Status</th>
                                        <th>Duration</th>
                                        <th>Finished</th>
                                    </tr>
                                </thead>
                                <tbody>
                    <?php endif; ?>
                                    <tr>
                                        <td>
                                            <?php if($run->bot): ?>
                                                <a href="<?php echo e(route('user.bots.show', $run->bot->hash)); ?>" class="text-decoration-none fw-semibold">
                                                    <?php echo e($run->bot->display_name); ?>

                                                </a>
                                            <?php else: ?>
                                                <span class="bot-muted">Account task</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo e($run->label); ?>

                                            <?php if($run->message): ?>
                                                <div class="bot-muted small mt-1"><?php echo e($run->message); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo e($run->queue_label); ?></td>
                                        <td>
                                            <span class="bot-badge <?php echo e($healthClass($run->health)); ?>"><?php echo e(ucfirst($run->status)); ?></span>
                                        </td>
                                        <td><?php echo e(!is_null($run->duration_ms) ? number_format($run->duration_ms) . ' ms' : '—'); ?></td>
                                        <td><?php echo e($run->finished_at?->diffForHumans() ?? $run->started_at?->diffForHumans() ?? 'Queued'); ?></td>
                                    </tr>
                    <?php if($loop->last): ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="text-center py-4">
                        <span class="bot-empty-icon"><i class="fas fa-stream"></i></span>
                        <h6 class="bot-card-title mb-2">No tagged queue history yet</h6>
                        <p class="bot-muted mb-0">New bot jobs appear here after workers process them with Operations monitoring enabled.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\operations\index.blade.php ENDPATH**/ ?>