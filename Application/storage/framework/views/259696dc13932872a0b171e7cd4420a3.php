
<?php $__env->startSection('title', admin_lang('Contact Message')); ?>
<?php $__env->startSection('back', route('admin.contacts.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <div class="card mb-3 custom-card">
        <div class="card-header">
            <h5 class="mb-0"><?php echo e(admin_lang('Message Details')); ?></h5>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <label class="form-label"><strong><?php echo e(admin_lang('Name')); ?>:</strong></label>
                    <p class="mb-0"><?php echo e($contact->name); ?></p>
                </div>
                <div class="col-lg-6">
                    <label class="form-label"><strong><?php echo e(admin_lang('Email')); ?>:</strong></label>
                    <p class="mb-0">
                        <a href="mailto:<?php echo e($contact->email); ?>"><?php echo e($contact->email); ?></a>
                    </p>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong><?php echo e(admin_lang('Subject')); ?>:</strong></label>
                <p class="mb-0"><?php echo e($contact->subject); ?></p>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong><?php echo e(admin_lang('Date')); ?>:</strong></label>
                <p class="mb-0"><?php echo e(dateFormat($contact->created_at)); ?></p>
            </div>
            <div class="mb-3">
                <label class="form-label"><strong><?php echo e(admin_lang('Status')); ?>:</strong></label>
                <p class="mb-0">
                    <?php if($contact->is_replied): ?>
                        <span class="badge bg-success"><?php echo e(admin_lang('Replied')); ?></span>
                    <?php elseif($contact->is_read): ?>
                        <span class="badge bg-info"><?php echo e(admin_lang('Read')); ?></span>
                    <?php else: ?>
                        <span class="badge bg-warning"><?php echo e(admin_lang('Unread')); ?></span>
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <label class="form-label"><strong><?php echo e(admin_lang('Message')); ?>:</strong></label>
                <div class="p-3 bg-light rounded">
                    <?php echo nl2br(e($contact->message)); ?>

                </div>
            </div>
        </div>
    </div>

    <?php if(!empty($contact->reply_message)): ?>
        <div class="card mb-3 custom-card">
            <div class="card-header">
                <h5 class="mb-0"><?php echo e(admin_lang('Saved Reply')); ?></h5>
            </div>
            <div class="card-body">
                <div class="p-3 bg-light rounded border">
                    <?php echo nl2br(e($contact->reply_message)); ?>

                </div>
            </div>
        </div>
    <?php endif; ?>


    <div class="card custom-card">
        <div class="card-header">
            <h5 class="mb-0"><?php echo e(admin_lang('Send Reply')); ?></h5>
        </div>
        <div class="card-body">
            <?php if(!settings('smtp')->status): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo e(admin_lang('SMTP is not configured. Please configure SMTP settings to send replies.')); ?>

                </div>
            <?php else: ?>
                <form action="<?php echo e(route('admin.contacts.reply', $contact->id)); ?>" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label"><?php echo e(admin_lang('Reply Message')); ?> : <span class="red">*</span></label>
                        <textarea name="reply_message" class="form-control" rows="8" placeholder="<?php echo e(admin_lang('Enter your reply message...')); ?>" required><?php echo e(old('reply_message', $contact->reply_message)); ?></textarea>
                        <small class="form-text text-muted">
                            <?php echo e(admin_lang('This will be sent to')); ?>: <?php echo e($contact->email); ?>

                        </small>
                        <small class="form-text text-muted d-block mt-1">
                            <i class="fas fa-info-circle me-1"></i><?php echo e(admin_lang('Line breaks will be preserved in the email')); ?>

                        </small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="far fa-paper-plane me-2"></i><?php echo e(admin_lang('Send Reply')); ?>

                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\contacts\show.blade.php ENDPATH**/ ?>