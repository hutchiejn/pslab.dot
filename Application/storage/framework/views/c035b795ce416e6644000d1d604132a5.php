
<?php $__env->startSection('title', admin_lang('Pricing plans')); ?>
<?php $__env->startSection('link', route('admin.plans.create')); ?>

<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/admin/css/scripts-table.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card custom-tabs mb-3">
        <div class="card-body">
            <ul class="nav nav-pills" role="tablist">
                <?php if(count($dailyPlans) > 0): ?>
                    <li role="presentation">
                        <button class="nav-link active me-2" id="daily-tab" data-bs-toggle="tab" data-bs-target="#daily"
                            type="button" role="tab" aria-controls="daily"
                            aria-selected="true"><?php echo e(admin_lang('Daily plans')); ?>

                            (<?php echo e(count($dailyPlans)); ?>)</button>
                    </li>
                <?php endif; ?>
                <li role="presentation">
                    <button class="nav-link <?php echo e(count($dailyPlans) > 0 ? '' : 'active'); ?> me-2" id="monthly-tab" data-bs-toggle="tab" data-bs-target="#monthly"
                        type="button" role="tab" aria-controls="monthly"
                        aria-selected="<?php echo e(count($dailyPlans) > 0 ? 'false' : 'true'); ?>"><?php echo e(admin_lang('Monthly plans')); ?>

                        (<?php echo e(count($monthlyPlans)); ?>)</button>
                </li>
                <li role="presentation">
                    <button class="nav-link me-2" id="yearly-tab" data-bs-toggle="tab" data-bs-target="#yearly"
                        type="button" role="tab" aria-controls="yearly"
                        aria-selected="false"><?php echo e(admin_lang('Yearly plans')); ?>

                        (<?php echo e(count($yearlyPlans)); ?>)</button>
                </li>
            </ul>
        </div>
    </div>
    <div class="card custom-card">
        <div class="tab-content">
            <?php if(count($dailyPlans) > 0): ?>
                <div class="tab-pane fade show active" id="daily" role="tabpanel" aria-labelledby="daily-tab">
                    <table class="datatable50 table w-100">
                        <thead>
                            <tr>
                                <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                                <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                                <th class="tb-w-3x"><?php echo e(admin_lang('Price')); ?></th>
                                <th class="tb-w-3x"><?php echo e(admin_lang('Interval')); ?></th>
                                <th class="tb-w-4x"><?php echo e(admin_lang('Scripts')); ?></th>
                                <th class="tb-w-3x"><?php echo e(admin_lang('Created date')); ?></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $dailyPlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr class="item">
                                    <td><?php echo e($plan->id); ?></td>
                                    <td>
                                        <a href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>" class="text-dark">
                                            <?php echo e($plan->name); ?>

                                            <?php echo e($plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : ''); ?>

                                            <span class="badge <?php echo e($plan->is_visible ? 'bg-success' : 'bg-secondary'); ?>"><?php echo e($plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden')); ?></span>
                                        </a>
                                    </td>
                                    <td>
                                        <strong>
                                            <?php if($plan->isFree()): ?>
                                                <span class="text-success"><?php echo e(admin_lang('Free')); ?></span>
                                            <?php else: ?>
                                                <span class="text-dark"><?php echo e(priceSymbolCode($plan->price)); ?></span>
                                            <?php endif; ?>
                                        </strong>
                                    </td>
                                    <td><?php echo e(admin_lang('Daily')); ?></td>
                                    <td>
                                        <?php 
                                            $scripts = $plan->getScripts();
                                        ?>
                                        <?php if($scripts && $scripts->count() > 0): ?>
                                            <div class="position-relative d-inline-block">
                                                <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                        data-bs-toggle="popover" 
                                                        data-bs-trigger="hover focus"
                                                        data-bs-placement="top"
                                                        data-bs-html="true"
                                                        data-bs-content="<div class='plans-popover'>
                                                            <?php $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                                <div class='plan-item'>
                                                                    <span class='plan-name'><?php echo e($script->name); ?></span>
                                                                    <span class='plan-price'><?php echo e($script->getTypeLabel()); ?></span>
                                                                </div>
                                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                        </div>">
                                                    <i class="fas fa-code me-1"></i> View Scripts (<?php echo e($scripts->count()); ?>)
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted"><?php echo e(admin_lang('None')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo e(dateFormat($plan->created_at)); ?></td>
                                    <td>
                                        <div class="text-end">
                                            <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                                aria-expanded="true">
                                                <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                                <li>
                                                    <a class="dropdown-item"
                                                        href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>"><i
                                                            class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                                </li>
                                                <li>
                                                    <hr class="dropdown-divider" />
                                                </li>
                                                <li>
                                                    <form action="<?php echo e(route('admin.plans.destroy', $plan->id)); ?>"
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
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="tab-pane fade <?php echo e(count($dailyPlans) > 0 ? '' : 'show active'); ?>" id="monthly" role="tabpanel" aria-labelledby="monthly-tab">
                <table class="datatable50 table w-100">
                    <thead>
                        <tr>
                            <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Price')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Interval')); ?></th>
                            <th class="tb-w-4x"><?php echo e(admin_lang('Scripts')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Created date')); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $monthlyPlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr class="item">
                                <td><?php echo e($plan->id); ?></td>
                                <td>
                                    <a href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>" class="text-dark">
                                        <?php echo e($plan->name); ?>

                                        <?php echo e($plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : ''); ?>

                                        <span class="badge <?php echo e($plan->is_visible ? 'bg-success' : 'bg-secondary'); ?>"><?php echo e($plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden')); ?></span>
                                    </a>
                                </td>
                                <td>
                                    <strong>
                                        <?php if($plan->isFree()): ?>
                                            <span class="text-success"><?php echo e(admin_lang('Free')); ?></span>
                                        <?php else: ?>
                                            <span class="text-dark"><?php echo e(priceSymbolCode($plan->price)); ?></span>
                                        <?php endif; ?>
                                    </strong>
                                </td>
                                <td><?php echo e(admin_lang('Monthly')); ?></td>
                                <td>
                                    <?php 
                                        $scripts = $plan->getScripts();
                                    ?>
                                    <?php if($scripts && $scripts->count() > 0): ?>
                                        <div class="position-relative d-inline-block">
                                            <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                    data-bs-toggle="popover" 
                                                    data-bs-trigger="hover focus"
                                                    data-bs-placement="top"
                                                    data-bs-html="true"
                                                    data-bs-content="<div class='plans-popover'>
                                                        <?php $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                            <div class='plan-item'>
                                                                <span class='plan-name'><?php echo e($script->name); ?></span>
                                                                <span class='plan-price'><?php echo e($script->getTypeLabel()); ?></span>
                                                            </div>
                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                    </div>">
                                                <i class="fas fa-code me-1"></i> View Scripts (<?php echo e($scripts->count()); ?>)
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted"><?php echo e(admin_lang('None')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e(dateFormat($plan->created_at)); ?></td>
                                <td>
                                    <div class="text-end">
                                        <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                            aria-expanded="true">
                                            <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                            <li>
                                                <a class="dropdown-item"
                                                    href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>"><i
                                                        class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                            </li>
                                            <li>
                                                <hr class="dropdown-divider" />
                                            </li>
                                            <li>
                                                <form action="<?php echo e(route('admin.plans.destroy', $plan->id)); ?>"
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
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane fade" id="yearly" role="tabpanel" aria-labelledby="yearly-tab">
                <table class="datatable50 table w-100">
                    <thead>
                        <tr>
                            <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Price')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Interval')); ?></th>
                            <th class="tb-w-4x"><?php echo e(admin_lang('Scripts')); ?></th>
                            <th class="tb-w-3x"><?php echo e(admin_lang('Created date')); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $yearlyPlans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr class="item">
                                <td><?php echo e($plan->id); ?></td>
                                <td>
                                    <a href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>" class="text-dark">
                                        <?php echo e($plan->name); ?>

                                        <?php echo e($plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : ''); ?>

                                        <span class="badge <?php echo e($plan->is_visible ? 'bg-success' : 'bg-secondary'); ?>"><?php echo e($plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden')); ?></span>
                                    </a>
                                </td>
                                <td>
                                    <strong>
                                        <?php if($plan->isFree()): ?>
                                            <span class="text-success"><?php echo e(admin_lang('Free')); ?></span>
                                        <?php else: ?>
                                            <span class="text-dark"><?php echo e(priceSymbolCode($plan->price)); ?></span>
                                        <?php endif; ?>
                                    </strong>
                                </td>
                                <td><?php echo e(admin_lang('Yearly')); ?></td>
                                <td>
                                    <?php 
                                        $scripts = $plan->getScripts();
                                    ?>
                                    <?php if($scripts && $scripts->count() > 0): ?>
                                        <div class="position-relative d-inline-block">
                                            <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                    data-bs-toggle="popover" 
                                                    data-bs-trigger="hover focus"
                                                    data-bs-placement="top"
                                                    data-bs-html="true"
                                                    data-bs-content="<div class='plans-popover'>
                                                        <?php $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                            <div class='plan-item'>
                                                                <span class='plan-name'><?php echo e($script->name); ?></span>
                                                                <span class='plan-price'><?php echo e($script->getTypeLabel()); ?></span>
                                                            </div>
                                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                    </div>">
                                                <i class="fas fa-code me-1"></i> View Scripts (<?php echo e($scripts->count()); ?>)
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted"><?php echo e(admin_lang('None')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e(dateFormat($plan->created_at)); ?></td>
                                <td>
                                    <div class="text-end">
                                        <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                            aria-expanded="true">
                                            <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                            <li>
                                                <a class="dropdown-item"
                                                    href="<?php echo e(route('admin.plans.edit', $plan->id)); ?>"><i
                                                        class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                            </li>
                                            <li>
                                                <hr class="dropdown-divider" />
                                            </li>
                                            <li>
                                                <form action="<?php echo e(route('admin.plans.destroy', $plan->id)); ?>"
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
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        </div>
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
    });
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\plans\index.blade.php ENDPATH**/ ?>