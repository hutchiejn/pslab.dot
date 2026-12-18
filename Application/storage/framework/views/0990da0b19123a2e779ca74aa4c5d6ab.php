<li class="list-group-item">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-lg-8">
            <label for="trial_days" class="col-form-label d-block"><strong><?php echo e(admin_lang('Free trial days')); ?></strong></label>
            <small><?php echo e(admin_lang('Enter 0 to disable. New paid subscribers add a card in Stripe and are billed after the trial.')); ?></small>
        </div>
        <div class="col-12 col-lg-4">
            <input type="number" id="trial_days" name="trial_days" class="form-control"
                min="0" max="<?php echo e(\App\Models\Plan::MAX_TRIAL_DAYS); ?>" step="1" value="<?php echo e(old('trial_days', $trialDays)); ?>">
        </div>
    </div>
</li>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\plans\trial-days.blade.php ENDPATH**/ ?>