
<?php $__env->startSection('section', admin_lang('Blog')); ?>
<?php $__env->startSection('title', admin_lang('Blog Comments')); ?>
<?php $__env->startSection('content'); ?>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Posted by')); ?></th>
                    <th class="tb-w-20x"><?php echo e(admin_lang('Article')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Status')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Posted date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $comments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $comment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($comment->id); ?></td>
                        <td>
                            <?php if($comment->user): ?>
                                <a
                                    href="<?php echo e(route('admin.users.edit', $comment->user->id)); ?>"><?php echo e($comment->user->firstname . ' ' . $comment->user->lastname); ?></a>
                            <?php else: ?>
                                <span class="text-muted"><?php echo e(admin_lang('Anonymous')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><a href="<?php echo e(route('articles.edit', $comment->blogArticle->id)); ?>"
                                class="text-dark"><?php echo e(shortertext($comment->blogArticle->title, 30)); ?></a>
                        </td>
                        <td>
                            <?php if($comment->status == 0): ?>
                                <span class="badge bg-warning"><?php echo e(admin_lang('Pending')); ?></span>
                            <?php else: ?>
                                <span class="badge bg-success"><?php echo e(admin_lang('Published')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e(dateFormat($comment->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="vironeer-view-comment dropdown-item" data-id="<?php echo e($comment->id); ?>"
                                            href="#"><i class="fa fa-eye me-2"></i><?php echo e(admin_lang('View')); ?></a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('comments.destroy', $comment->id)); ?>" method="POST">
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
    <div class="modal fade" id="viewComment" tabindex="-1" aria-labelledby="viewCommentLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewCommentLabel"><?php echo e(admin_lang('View Comment')); ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <textarea id="comment" class="form-control" rows="10" readonly></textarea>
                </div>
                <div class="modal-footer">
                    <form id="deleteCommentForm" class="d-inline" action="#" method="POST">
                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                        <button class="vironeer-form-confirm btn btn-danger"><i
                                class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?></button>
                    </form>
                    <form id="publishCommentForm" class="d-inline" action="#" method="POST">
                        <?php echo csrf_field(); ?>
                        <button class="vironeer-form-confirm publish-comment-btn btn btn-success"><i
                                class="far fa-check-circle me-2"></i><?php echo e(admin_lang('Publish')); ?></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\comments\index.blade.php ENDPATH**/ ?>