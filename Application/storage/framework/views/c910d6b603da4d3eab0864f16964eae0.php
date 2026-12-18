<?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'tradingviewUsernameModal','title' => 'TradingView Username','bodyClass' => '']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'tradingviewUsernameModal','title' => 'TradingView Username','bodyClass' => '']); ?>
    <form id="tradingviewUsernameForm" action="<?php echo e(route('user.settings.set-tradingview-username')); ?>" method="post" data-ajax-submit>
        <?php echo csrf_field(); ?>
        <?php if(isset($canAddUsername) && !$canAddUsername): ?>
            <div class="alert alert-warning mb-3 text-center text-dark">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong><?php echo e(lang('You have reached the maximum number of usernames for this plan.', 'account')); ?></strong>
                <p class="mb-0 mt-2">
                    <a href="<?php echo e(route('pricing')); ?>" target="_blank" class="fw-bold text-decoration-underline" style="color: #0fe922 !important;">
                        <?php echo e(lang('Upgrade', 'account')); ?>

                    </a>
                    <?php echo e(lang('to add more usernames', 'account')); ?>.
                </p>
            </div>
        <?php endif; ?>

        <div class="mb-3">
            <label for="tradingviewUsername" class="form-label">Username</label>
            <input
              type="text"
              class="form-control"
              id="tradingviewUsername"
              name="tradingview_username"
              placeholder="e.g. ronardtrades"
              autocomplete="off"
              required
              minlength="3"
              maxlength="30"
              pattern="^[A-Za-z0-9_]{3,30}$"
              <?php if(isset($canAddUsername) && !$canAddUsername): ?> disabled <?php endif; ?>
            >
            <div class="form-text">Letters, numbers, and underscore only (3–30 chars).</div>
            <div class="invalid-feedback">Please enter a valid TradingView username.</div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary ldp-btn-gradient" data-processing-submit data-processing-text="Saving..." <?php if(isset($canAddUsername) && !$canAddUsername): ?> disabled <?php endif; ?>>Save</button>
        </div>
    </form>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\includes\modals\user-tradingview-username-modal.blade.php ENDPATH**/ ?>