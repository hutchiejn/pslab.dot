
<?php $__env->startSection('title', admin_lang('Scripts')); ?>
<?php $__env->startSection('link', route('admin.scripts.create')); ?>

<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/admin/css/scripts-table.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>

    <div class="card">
        <table class="datatable50 table w-100" id="scripts-table">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Type')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Status')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Paid')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Instrument')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Timeframe')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Category')); ?></th>
                    <th class="tb-w-4x"><?php echo e(admin_lang('Plans')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Views')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__empty_1 = true; $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="item">
                        <td><?php echo e($script->id); ?></td>
                        <td>
                            <strong><?php echo e($script->name); ?></strong>
                        </td>
                        <td>
                            <span class="badge <?php echo e($script->getTypeBadgeClass()); ?>"><?php echo e($script->getTypeLabel()); ?></span>
                        </td>
                        <td>
                            <?php if($script->isEnabled()): ?>
                                <i class="fas fa-check-circle text-success"></i>
                            <?php else: ?>
                                <i class="fas fa-times-circle text-danger"></i>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($script->isPaid()): ?>
                                <i class="fas fa-check-circle text-success"></i>
                            <?php else: ?>
                                <i class="fas fa-times-circle text-secondary"></i>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php 
                                $instruments = array_filter(array_map('trim', explode(',', $script->instrument)));
                            ?>
                            <?php if(count($instruments) > 1): ?>
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-data-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='data-popover'>
                                                <?php $__currentLoopData = $instruments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $instrument): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <div class='data-item'><?php echo e($instrument); ?></div>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </div>">
                                        <i class="fas fa-chart-line me-1"></i> View (<?php echo e(count($instruments)); ?>)
                                    </button>
                                </div>
                            <?php else: ?>
                                <span class="text-muted"><?php echo e($script->instrument); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php 
                                $timeframes = array_filter(array_map('trim', explode(',', $script->timeframe ?? '')));
                            ?>
                            <?php if(count($timeframes) > 1): ?>
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-data-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='data-popover'>
                                                <?php $__currentLoopData = $timeframes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $timeframe): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <div class='data-item'><?php echo e($timeframe); ?></div>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </div>">
                                        <i class="fas fa-clock me-1"></i> View (<?php echo e(count($timeframes)); ?>)
                                    </button>
                                </div>
                            <?php elseif($script->timeframe): ?>
                                <span class="text-muted"><?php echo e($script->timeframe); ?></span>
                            <?php else: ?>
                                <span class="text-muted">None</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e($script->category->name); ?></td>
                        <td>
                            <?php 
                                $plans = $script->getAllIncludedPlans();
                            ?>
                            <?php if($plans->count() > 0): ?>
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-plans-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='plans-popover'>
                                                <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <div class='plan-item'>
                                                        <span class='plan-name'><?php echo e($plan->name); ?></span>
                                                        <?php if($plan->price > 0): ?>
                                                            <span class='plan-price'>(<?php echo e(priceSymbol($plan->price)); ?>/<?php echo e(strtolower(formatInterval($plan->interval))); ?>)</span>
                                                        <?php else: ?>
                                                            <span class='plan-price'>(Free)</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </div>">
                                        <i class="fas fa-crown me-1"></i> View Plans (<?php echo e($plans->count()); ?>)
                                    </button>
                                </div>
                            <?php else: ?>
                                <span class="text-muted"><?php echo e(admin_lang('None')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge" style="background-color: #2563EB;" data-bs-toggle="tooltip" data-bs-placement="top" title="Unique views by IP per day">
                                <i class="fas fa-eye me-1"></i><?php echo e(number_format($script->views_count ?? 0)); ?>

                            </span>
                        </td>
                        <td><?php echo e(dateFormat($script->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <?php if($script->isEnabled()): ?>
                                        <li>
                                            <a class="dropdown-item"
                                                href="<?php echo e(route('scripts.show', $script->slug)); ?>" target="_blank"><i
                                                    class="fa fa-eye me-2"></i><?php echo e(admin_lang('View')); ?></a>
                                        </li>
                                        <li>
                                            <hr class="dropdown-divider" />
                                        </li>
                                    <?php endif; ?>
                                    <li>
                                        <a class="dropdown-item"
                                            href="<?php echo e(route('admin.scripts.edit', $script->id)); ?>"><i
                                                class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.scripts.toggle-status', $script->id)); ?>"
                                            method="POST">
                                            <?php echo csrf_field(); ?>
                                            <?php if($script->isEnabled()): ?>
                                                <button type="submit" class="dropdown-item text-warning">
                                                    <i class="fa fa-ban me-2"></i><?php echo e(admin_lang('Disable')); ?>

                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="dropdown-item text-success">
                                                    <i class="fa fa-check-circle me-2"></i><?php echo e(admin_lang('Enable')); ?>

                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.scripts.destroy', $script->id)); ?>"
                                            method="POST">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                            <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                    class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?></button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5">
                            <i class="fas fa-code fa-3x text-muted mb-3 d-block"></i>
                            <h5 class="text-muted"><?php echo e(admin_lang('No scripts available')); ?></h5>
                            <p class="text-muted"><?php echo e(admin_lang('Create your first script to get started.')); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
    $(document).ready(function() {
        // Initialize popovers
        var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
        var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
            return new bootstrap.Popover(popoverTriggerEl, {
                container: 'body',
                customClass: 'plans-popover-wrapper'
            });
        });
        
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\scripts\index.blade.php ENDPATH**/ ?>