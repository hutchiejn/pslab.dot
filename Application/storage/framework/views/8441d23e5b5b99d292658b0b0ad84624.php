
<?php $__env->startSection('title', lang('Registration successful', 'auth')); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $metaPixelEventKey = data_get($metaPixelCompleteRegistration ?? [], 'event_key', 'registration_' . now()->timestamp);
        $metaPixelPayload  = data_get($metaPixelCompleteRegistration ?? [], 'payload', []);
    ?>

    <div class="sign-box text-center">
        <div class="success-icon mb-4" aria-hidden="true">
            <svg class="success-check" viewBox="0 0 24 24">
                <path d="M5 13l4 4L19 7"/>
            </svg>
        </div>

        <h4><?php echo e(lang('Registration successful', 'auth')); ?></h4>
        <p class="text-muted fw-light mb-4">
            <?php echo e(lang('Your account is ready. Head to your dashboard to get started.', 'auth')); ?>

        </p>

        <a href="<?php echo e(route('user.dashboard.index')); ?>" class="btn btn-primary ldp-btn-gradient btn-md w-100">
            <?php echo e(lang('Go to Dashboard', 'dashboard')); ?>

        </a>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <?php if(!empty($metaPixelCompleteRegistration)): ?>
        <script>
            (function () {
                if (typeof window.trackMetaPixelEvent !== 'function') return;

                const eventKey = <?php echo json_encode($metaPixelEventKey, 15, 512) ?>;
                const payload  = <?php echo json_encode($metaPixelPayload, 15, 512) ?>;

                try {
                    if (sessionStorage.getItem(eventKey)) return;
                    window.trackMetaPixelEvent('CompleteRegistration', payload || {});
                    sessionStorage.setItem(eventKey, 'true');
                } catch {
                    window.trackMetaPixelEvent('CompleteRegistration', payload || {});
                }
            })();
        </script>
    <?php endif; ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\register-success.blade.php ENDPATH**/ ?>