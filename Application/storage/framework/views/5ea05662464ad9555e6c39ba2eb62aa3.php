<?php
    $selectedCountryCode = strtoupper((string) old('country_code', $customer->country_code ?: 'US'));
    $selectedRating = max(1, min(5, (int) old('rating', $customer->rating ?: \App\Models\SalesNotificationCustomer::DEFAULT_RATING)));
    $matchedPlan = $plans->first(function ($plan) use ($customer) {
        if (!empty($customer->plan_id)) {
            return (int) $plan->id === (int) $customer->plan_id;
        }

        return trim((string) $plan->name) === trim((string) $customer->subscribed_plan);
    });
    $selectedPlanId = (int) old('plan_id', $matchedPlan?->id ?? 0);
    $selectedPlan = $plans->first(function ($plan) use ($selectedPlanId) {
        return (int) $plan->id === (int) $selectedPlanId;
    });
    $selectedSubscribedPrice = old('subscribed_price', $selectedPlan?->price ?? $customer->subscribed_price);
?>

<?php $__env->startPush('styles_libs'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap/select/bootstrap-select.min.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/bootstrap/select/bootstrap-select.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('styles'); ?>
    <style>
        .sales-notification-country-select + .bootstrap-select,
        .sales-notification-country-select + .bootstrap-select > .dropdown-toggle {
            width: 100% !important;
        }

        .sales-notification-country-select + .bootstrap-select > .dropdown-toggle {
            height: calc(2.875rem + 2px);
            min-height: calc(2.875rem + 2px);
            padding: 0.5rem 2.5rem 0.5rem 0.875rem;
            border-radius: 0.375rem;
            background-color: #fff;
            border-color: #ced4da;
            font-size: 1rem;
            font-weight: 400;
            line-height: 1.5;
            box-shadow: none;
        }

        .sales-notification-country-select + .bootstrap-select > .dropdown-toggle::after {
            position: absolute;
            right: 1rem;
            top: 50%;
            margin-top: 0;
            transform: translateY(-50%);
        }

        .sales-notification-country-select + .bootstrap-select .filter-option {
            display: flex;
            align-items: center;
        }

        .sales-notification-country-select + .bootstrap-select .filter-option-inner-inner,
        .sales-notification-country-select + .bootstrap-select .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        .sales-notification-country-select + .bootstrap-select .filter-option-inner-inner {
            line-height: 1.4;
        }

        .sales-notification-country-select + .bootstrap-select .dropdown-menu {
            width: 100%;
        }

        .sales-notification-country-select + .bootstrap-select .bs-searchbox {
            padding: 0.75rem 0.75rem 0.5rem;
        }

        .sales-notification-country-select + .bootstrap-select .bs-searchbox .form-control {
            min-height: 42px;
            border-radius: 0.375rem;
        }

        .sales-notification-country-select + .bootstrap-select .dropdown-menu .inner li a {
            white-space: normal;
            padding: 0.55rem 0.85rem;
        }

        .sales-notification-country-flag {
            width: 20px;
            height: 15px;
            object-fit: cover;
            border-radius: 0.2rem;
            flex-shrink: 0;
            box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.08);
        }
    </style>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (function ($) {
            "use strict";

            $(function () {
                const countrySelect = $('.sales-notification-country-select');
                const planSelect = $('.sales-notification-plan-select');
                const priceInput = $('.sales-notification-price-input');

                if (countrySelect.length && typeof countrySelect.selectpicker === 'function') {
                    countrySelect.selectpicker();
                }

                if (!planSelect.length || !priceInput.length) {
                    return;
                }

                const syncPlanPrice = function () {
                    const selectedOption = planSelect.find('option:selected');
                    const selectedPrice = Number(selectedOption.data('price'));
                    const fallbackPrice = priceInput.data('fallbackPrice');

                    if (!planSelect.val() || Number.isNaN(selectedPrice)) {
                        priceInput.val(fallbackPrice || '');
                        return;
                    }

                    priceInput.val(selectedPrice.toFixed(2));
                };

                planSelect.on('change', syncPlanPrice);
                syncPlanPrice();
            });
        })(jQuery);
    </script>
<?php $__env->stopPush(); ?>

<div class="card mb-3 custom-card">
    <div class="card-body">
        <h5 class="card-title"><?php echo e(admin_lang('Customer details')); ?></h5>
        <p class="text-secondary">
            <?php echo e(admin_lang('These records are used as fake customer entries for the sales-notification popup on the public site.')); ?>

        </p>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label"><?php echo e(admin_lang('First name')); ?> : <span class="red">*</span></label>
                <input type="text" name="first_name" class="form-control form-control-lg"
                    value="<?php echo e(old('first_name', $customer->first_name)); ?>" maxlength="255" required>
            </div>
            <div class="col-lg-6">
                <label class="form-label"><?php echo e(admin_lang('Last name')); ?> : <span class="red">*</span></label>
                <input type="text" name="last_name" class="form-control form-control-lg"
                    value="<?php echo e(old('last_name', $customer->last_name)); ?>" maxlength="255" required>
            </div>
            <div class="col-lg-12">
                <label class="form-label"><?php echo e(admin_lang('Country')); ?> : <span class="red">*</span></label>
                <select name="country_code" class="sales-notification-country-select" data-live-search="true" data-size="10"
                    data-width="100%" data-style="form-control form-control-lg"
                    data-live-search-placeholder="<?php echo e(admin_lang('Search country')); ?>"
                    title="<?php echo e(admin_lang('Select country code')); ?>" required>
                    <?php $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $country): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $countryCode = strtoupper((string) $country->code);
                            $countryFlagUrl = $country->flagImageUrl();
                            $countryLabel = $countryCode . ' - ' . $country->name;
                            $countryContent = $countryFlagUrl
                                ? "<span class='d-inline-flex align-items-center gap-2'>"
                                    . "<img src='" . e($countryFlagUrl) . "' alt='" . e($country->name) . "' class='sales-notification-country-flag'>"
                                    . "<span>" . e($countryLabel) . "</span>"
                                    . "</span>"
                                : e($countryLabel);
                        ?>
                        <option value="<?php echo e($countryCode); ?>" data-tokens="<?php echo e($countryCode); ?> <?php echo e($country->name); ?>"
                            data-content="<?php echo $countryContent; ?>" <?php echo e($selectedCountryCode === $countryCode ? 'selected' : ''); ?>>
                            <?php echo e($countryLabel); ?>

                        </option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
        </div>
    </div>
</div>

<div class="card custom-card">
    <div class="card-body">
        <h5 class="card-title"><?php echo e(admin_lang('Subscription details')); ?></h5>
        <p class="text-secondary">
            <?php echo e(admin_lang('Choose the current pricing plan from the database so the popup always reflects the latest plan name and price.')); ?>

        </p>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label"><?php echo e(admin_lang('Subscribed pricing')); ?> : <span class="red">*</span></label>
                <select name="plan_id" class="form-select form-select-lg sales-notification-plan-select" required>
                    <option value=""><?php echo e(admin_lang('Select current pricing plan')); ?></option>
                    <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($plan->id); ?>" data-price="<?php echo e(number_format((float) $plan->price, 2, '.', '')); ?>"
                            <?php echo e($selectedPlanId === (int) $plan->id ? 'selected' : ''); ?>>
                            <?php echo e($plan->name); ?> - $<?php echo e(number_format((float) $plan->price, 2)); ?>/<?php echo e($plan->interval_label); ?>

                        </option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
                <div class="form-text">
                    <?php echo e(admin_lang('This list is pulled from your current pricing plans in the database, and the subscribed price field syncs automatically from the selected plan.')); ?>

                </div>
                <?php if(!$selectedPlan && !empty($customer->subscribed_plan)): ?>
                    <div class="form-text text-warning mt-2">
                        <?php echo e(admin_lang('This record is still using a legacy pricing label. Choose a current pricing plan before saving to link it to the live plan table.')); ?>

                    </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-3">
                <label class="form-label"><?php echo e(admin_lang('Subscribed price')); ?> : <span class="red">*</span></label>
                <input type="number" name="subscribed_price" class="form-control form-control-lg sales-notification-price-input"
                    min="0" step="0.01" value="<?php echo e($selectedSubscribedPrice); ?>" placeholder="0.00"
                    data-fallback-price="<?php echo e($selectedSubscribedPrice); ?>" readonly required>
            </div>
            <div class="col-lg-3">
                <label class="form-label"><?php echo e(admin_lang('Rating value')); ?> : <span class="red">*</span></label>
                <select name="rating" class="form-select form-select-lg" required>
                    <?php for($ratingValue = 5; $ratingValue >= 1; $ratingValue--): ?>
                        <option value="<?php echo e($ratingValue); ?>" <?php echo e($selectedRating === $ratingValue ? 'selected' : ''); ?>>
                            <?php echo e($ratingValue); ?> <?php echo e(admin_lang('star')); ?><?php echo e($ratingValue > 1 ? 's' : ''); ?>

                        </option>
                    <?php endfor; ?>
                </select>
                <div class="form-text">
                    <?php echo e(admin_lang('Choose how many stars the popup should show for this fake customer subscription.')); ?>

                </div>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\extra\sales-notifications\partials\form.blade.php ENDPATH**/ ?>