

<?php $__env->startSection('title', admin_lang('Public Bot Marketplace')); ?>

<?php $__env->startSection('content'); ?>
    <div class="mb-4 d-flex justify-content-between align-items-center">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="<?php echo e(route('admin.dashboard')); ?>"><?php echo e(admin_lang('Dashboard')); ?></a></li>
                    <li class="breadcrumb-item"><a href="<?php echo e(route('admin.trading-bots.overview')); ?>"><?php echo e(admin_lang('Trading Bots')); ?></a></li>
                    <li class="breadcrumb-item active"><?php echo e(admin_lang('Public Marketplace')); ?></li>
                </ol>
            </nav>
        </div>
        <a href="<?php echo e(route('public-bots.index')); ?>" target="_blank" class="btn btn-outline-primary">
            <?php echo e(admin_lang('View Public Page')); ?>

        </a>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="<?php echo e(route('admin.trading-bots.public')); ?>" class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label"><?php echo e(admin_lang('Search')); ?></label>
                    <input type="text" name="search" class="form-control" value="<?php echo e(request('search')); ?>" placeholder="<?php echo e(admin_lang('Bot, owner, or symbol')); ?>">
                </div>
                <div class="col-md-6">
                    <button class="btn btn-primary"><?php echo e(admin_lang('Filter')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.public')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Reset')); ?></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?php echo e(admin_lang('Bot')); ?></th>
                            <th><?php echo e(admin_lang('Owner')); ?></th>
                            <th><?php echo e(admin_lang('Exchange')); ?></th>
                            <th><?php echo e(admin_lang('Performance')); ?></th>
                            <th><?php echo e(admin_lang('Metrics Access')); ?></th>
                            <th><?php echo e(admin_lang('Copiers')); ?></th>
                            <th><?php echo e(admin_lang('Status')); ?></th>
                            <th class="text-end"><?php echo e(admin_lang('Action')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $bots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php
                                $pnl = (float) ($bot->cumulative_pnl ?? 0);
                                $pnlClass = $pnl > 0 ? 'text-success' : ($pnl < 0 ? 'text-danger' : 'text-muted');
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo e($bot->public_title ?: $bot->name); ?></div>
                                    <div class="text-muted small"><?php echo e($bot->symbol); ?> &middot; <?php echo e(ucfirst($bot->bot_type)); ?></div>
                                    <?php if($bot->public_slug): ?>
                                        <a href="<?php echo e(route('public-bots.show', $bot->public_slug)); ?>" target="_blank" class="small"><?php echo e($bot->public_slug); ?></a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo e($bot->user?->name ?: '-'); ?></div>
                                    <div class="text-muted small"><?php echo e($bot->user?->email ?: '-'); ?></div>
                                </td>
                                <td>
                                    <div><?php echo e($bot->exchangeApiKey?->exchange?->displayLabel() ?: '-'); ?></div>
                                    <div class="text-muted small"><?php echo e($bot->is_live ? 'Live' : 'Testnet'); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold <?php echo e($pnlClass); ?>"><?php echo e($pnl > 0 ? '+' : ''); ?><?php echo e(number_format($pnl, 2)); ?> USDT</div>
                                    <div class="small text-muted"><?php echo e((int) $bot->total_trades); ?> trades</div>
                                </td>
                                <td>
                                    <form
                                        action="<?php echo e(route('admin.trading-bots.public.metrics-visibility', $bot)); ?>"
                                        method="POST"
                                        class="d-flex align-items-center gap-2">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="public_metrics_require_auth" value="0">
                                        <div class="form-check form-switch mb-0">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                role="switch"
                                                name="public_metrics_require_auth"
                                                value="1"
                                                id="publicMetricsRequireAuth<?php echo e($bot->id); ?>"
                                                onchange="this.form.submit()"
                                                <?php if($bot->public_metrics_require_auth): echo 'checked'; endif; ?>>
                                            <label
                                                class="form-check-label small text-nowrap"
                                                for="publicMetricsRequireAuth<?php echo e($bot->id); ?>">
                                                <?php echo e($bot->public_metrics_require_auth ? admin_lang('Sign-in required') : admin_lang('Public')); ?>

                                            </label>
                                        </div>
                                    </form>
                                </td>
                                <td><?php echo e((int) $bot->active_copiers_count); ?></td>
                                <td>
                                    <span class="badge <?php echo e($bot->is_public ? 'bg-success' : 'bg-secondary'); ?>">
                                        <?php echo e($bot->is_public ? admin_lang('Public') : admin_lang('Private')); ?>

                                    </span>
                                    <?php if($bot->is_public): ?>
                                        <div class="small text-muted mt-1">
                                            <?php echo e($bot->isActive() ? admin_lang('Running') : admin_lang('Not running — copy unavailable')); ?>

                                        </div>
                                        <div class="small text-muted">
                                            <?php echo e($bot->isPublicAccessAvailableToAllPlans() ? admin_lang('All-plan listing') : admin_lang('Selected plans only — hidden from guests')); ?>

                                        </div>
                                        <?php if(trim((string) $bot->public_slug) === ''): ?>
                                            <div class="small text-danger"><?php echo e(admin_lang('Missing public slug')); ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo e(route('admin.trading-bots.public.edit', $bot)); ?>" class="btn btn-sm btn-primary"><?php echo e(admin_lang('Edit')); ?></a>
                                    <?php if($bot->is_public): ?>
                                        <form action="<?php echo e(route('admin.trading-bots.public.unlist', $bot)); ?>" method="POST" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <button class="btn btn-sm btn-warning"><?php echo e(admin_lang('Unlist')); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4"><?php echo e(admin_lang('No parent bots found.')); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3">
        <?php echo e($bots->links()); ?>

    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\public.blade.php ENDPATH**/ ?>