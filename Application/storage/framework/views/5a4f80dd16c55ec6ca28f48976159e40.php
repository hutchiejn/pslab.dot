
<?php $__env->startSection('title', admin_lang('Contact Messages')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Name')); ?></th>
                    <th class="tb-w-4x"><?php echo e(admin_lang('Email')); ?></th>
                    <th class="tb-w-5x"><?php echo e(admin_lang('Subject')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Registered')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Subscribed')); ?></th>
                    <th class="tb-w-2x"><?php echo e(admin_lang('Status')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $contacts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $contact): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="<?php echo e(!$contact->is_read ? 'table-active' : ''); ?>">
                        <td><?php echo e($contact->id); ?></td>
                        <td>
                            <?php if(!$contact->is_read): ?>
                                <strong><?php echo e($contact->name); ?></strong>
                            <?php else: ?>
                                <?php echo e($contact->name); ?>

                            <?php endif; ?>
                        </td>
                        <td><?php echo e($contact->email); ?></td>
                        <td>
                            <?php if(!$contact->is_read): ?>
                                <strong><?php echo e($contact->subject); ?></strong>
                            <?php else: ?>
                                <?php echo e($contact->subject); ?>

                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($contact->is_registered_user): ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Yes')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?php echo e(admin_lang('No')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($contact->is_subscribed_user): ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Yes')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?php echo e(admin_lang('No')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($contact->is_replied): ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Replied')); ?></span>
                            <?php elseif($contact->is_read): ?>
                                <span class="badge bg-info"><?php echo e(admin_lang('Read')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-warning"><?php echo e(admin_lang('Unread')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e(dateFormat($contact->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item" href="<?php echo e(route('admin.contacts.show', $contact->id)); ?>">
                                            <i class="fa fa-eye me-2"></i><?php echo e(admin_lang('View')); ?>

                                        </a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('admin.contacts.destroy', $contact->id)); ?>" method="POST">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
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

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\contacts\index.blade.php ENDPATH**/ ?>