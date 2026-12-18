
<?php $__env->startSection('title', admin_lang('Customer Management')); ?>
<?php $__env->startSection('link', route('admin.settings.sales-notifications.create')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card ratings custom-card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('First name')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Last name')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Country')); ?></th>
                    <th class="tb-w-5x"><?php echo e(admin_lang('Subscribed pricing')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Subscribed price')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Updated')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $customers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $customer): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $countryCode = strtoupper((string) $customer->country_code);
                    ?>
                    <tr>
                        <td><?php echo e($customer->id); ?></td>
                        <td><?php echo e($customer->first_name); ?></td>
                        <td><?php echo e($customer->last_name); ?></td>
                        <td><?php echo e($countryNames->get($countryCode, $countryCode)); ?></td>
                        <td><?php echo e($customer->plan?->name ?: $customer->subscribed_plan); ?></td>
                        <td>$<?php echo e(number_format((float) ($customer->plan?->price ?? $customer->subscribed_price), 2)); ?></td>
                        <td><?php echo e(dateFormat($customer->updated_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item"
                                            href="<?php echo e(route('admin.settings.sales-notifications.edit', $customer->id)); ?>">
                                            <i class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?>

                                        </a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.settings.sales-notifications.destroy', $customer->id)); ?>"
                                            method="POST">
                                            <?php echo csrf_field(); ?>
                                            <?php echo method_field('DELETE'); ?>
                                            <button class="vironeer-able-to-delete dropdown-item text-danger">
                                                <i class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?>

                                            </button>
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
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\extra\sales-notifications\index.blade.php ENDPATH**/ ?>