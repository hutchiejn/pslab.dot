
<?php $__env->startSection('title', admin_lang('General Settings')); ?>
<?php $__env->startSection('section', admin_lang('Settings')); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $subscriptionSettings = (object) array_merge([
            'about_to_expire_reminder' => 3,
            'expired_reminder' => 3,
            'tradingview_expired_delay_days' => 0,
            'delete_expired' => 7,
            'stripe_grace_period' => 7,
            'billing_recovery_reminder_enabled' => 1,
            'billing_recovery_reminder_interval_days' => 7,
        ], (array) ($settings->subscription ?? []));
        $tradingviewTesterSettings = $settings->tradingview_tester ?? (object) [
            'enabled' => 0,
            'custom_url' => '',
            'tool_only_mode' => 0,
        ];
    ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.general.update')); ?>" method="POST"
        enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <?php
            $affiliateSettings = (object) array_merge([
                'default_commission_percentage' => 20,
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => 60,
                'minimum_payout_request_amount' => 50,
                'allowed_payout_methods' => ['paypal', 'gcash', 'bank_transfer', 'wise', 'crypto'],
            ], (array) ($settings->affiliate ?? []));
            $affiliateAllowedMethods = collect((array) ($affiliateSettings->allowed_payout_methods ?? []))
                ->map(fn ($method) => strtolower((string) $method))
                ->values()
                ->all();
            $affiliatePayoutLabels = [
                'paypal' => 'PayPal',
                'gcash' => 'GCash',
                'bank_transfer' => 'Bank Transfer',
                'wise' => 'Wise',
                'crypto' => 'Crypto',
            ];
        ?>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('General')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Site Name')); ?> : <span class="red">*</span></label>
                        <input type="text" name="general[site_name]" class="form-control"
                            value="<?php echo e($settings->general->site_name); ?>" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Site URL')); ?> : <span class="red">*</span></label>
                        <input type="text" name="general[site_url]" class="form-control"
                            value="<?php echo e($settings->general->site_url); ?>" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Contact email')); ?> : <span class="red">*</span></label>
                        <input type="text" name="general[contact_email]" class="form-control"
                            value="<?php echo e($settings->general->contact_email); ?>" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Terms of service')); ?> : <small
                                class="text-muted">(<?php echo e(admin_lang('Used on registration & cookies')); ?>)</small></label>
                        <input type="text" name="general[terms_of_service_link]" class="form-control"
                            value="<?php echo e($settings->general->terms_of_service_link); ?>">
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Date format')); ?> : <span class="red">*</span></label>
                        <select name="general[date_format]" class="form-select">
                            <?php $__currentLoopData = dateFormatsArray(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $formatKey => $formatValue): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($formatKey); ?>"
                                    <?php echo e($formatKey == $settings->general->date_format ? 'selected' : ''); ?>>
                                    <?php echo e(\Carbon\Carbon::now()->format($formatValue)); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Timezone')); ?> : <span class="red">*</span></label>
                        <select name="general[timezone]" class="form-select">
                            <?php $__currentLoopData = timezonesArray(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $timezoneKey => $timezoneValue): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($timezoneKey); ?>"
                                    <?php echo e($timezoneKey == $settings->general->timezone ? 'selected' : ''); ?>>
                                    <?php echo e($timezoneValue); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('2FA trusted device days')); ?> : <span class="red">*</span></label>
                        <input type="number" name="general[two_factor_trust_days]" class="form-control"
                            value="<?php echo e(old('general.two_factor_trust_days', $settings->general->two_factor_trust_days ?? 15)); ?>"
                            min="1" max="365" required>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Affiliate')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Default commission percentage')); ?> : <span class="red">*</span></label>
                        <input type="number" name="affiliate[default_commission_percentage]" class="form-control"
                            value="<?php echo e(old('affiliate.default_commission_percentage', $affiliateSettings->default_commission_percentage)); ?>"
                            min="0" max="100" step="0.01" required>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Commission duration model')); ?> : <span class="red">*</span></label>
                        <select name="affiliate[commission_duration_model]" class="form-select" required>
                            <option value="first_1_week" <?php echo e(old('affiliate.commission_duration_model', $affiliateSettings->commission_duration_model) === 'first_1_week' ? 'selected' : ''); ?>>First 1 week</option>
                            <option value="first_month_only" <?php echo e(old('affiliate.commission_duration_model', $affiliateSettings->commission_duration_model) === 'first_month_only' ? 'selected' : ''); ?>>First month only</option>
                            <option value="first_3_months" <?php echo e(old('affiliate.commission_duration_model', $affiliateSettings->commission_duration_model) === 'first_3_months' ? 'selected' : ''); ?>>First 3 months</option>
                            <option value="first_1_year" <?php echo e(old('affiliate.commission_duration_model', $affiliateSettings->commission_duration_model) === 'first_1_year' ? 'selected' : ''); ?>>First 1 year</option>
                            <option value="recurring_forever" <?php echo e(old('affiliate.commission_duration_model', $affiliateSettings->commission_duration_model) === 'recurring_forever' ? 'selected' : ''); ?>>Recurring forever</option>
                        </select>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Referral cookie duration (days)')); ?> : <span class="red">*</span></label>
                        <input type="number" name="affiliate[referral_cookie_duration_days]" class="form-control"
                            value="<?php echo e(old('affiliate.referral_cookie_duration_days', $affiliateSettings->referral_cookie_duration_days)); ?>"
                            min="1" max="365" required>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Minimum payout request amount')); ?> : <span class="red">*</span></label>
                        <input type="number" name="affiliate[minimum_payout_request_amount]" class="form-control"
                            value="<?php echo e(old('affiliate.minimum_payout_request_amount', $affiliateSettings->minimum_payout_request_amount)); ?>"
                            min="0" step="0.01" required>
                    </div>
                    <div class="col-lg-12">
                        <label class="form-label d-block"><?php echo e(admin_lang('Allowed payout methods')); ?> :</label>
                        <div class="row g-2">
                            <?php $__currentLoopData = $affiliatePayoutLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $methodValue => $methodLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="affiliate[allowed_payout_methods][]"
                                            value="<?php echo e($methodValue); ?>" id="affiliate-method-<?php echo e($methodValue); ?>"
                                            <?php echo e(in_array($methodValue, old('affiliate.allowed_payout_methods', $affiliateAllowedMethods), true) ? 'checked' : ''); ?>>
                                        <label class="form-check-label" for="affiliate-method-<?php echo e($methodValue); ?>"><?php echo e($methodLabel); ?></label>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('TradingView Strategy Tester Domain')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 mb-2">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Enable custom tester domain')); ?> :</label>
                        <input type="checkbox" name="tradingview_tester[enabled]" data-toggle="toggle"
                            <?php echo e(!empty($tradingviewTesterSettings->enabled) ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Tester only mode')); ?> :</label>
                        <input type="checkbox" name="tradingview_tester[tool_only_mode]" data-toggle="toggle"
                            <?php echo e(!empty($tradingviewTesterSettings->tool_only_mode) ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-lg-12">
                        <label class="form-label"><?php echo e(admin_lang('Custom domain URL')); ?> :</label>
                        <input type="url" name="tradingview_tester[custom_url]" class="form-control"
                            value="<?php echo e(old('tradingview_tester.custom_url', $tradingviewTesterSettings->custom_url ?? '')); ?>"
                            placeholder="https://tradingviewstrategytester.com/">
                        <small class="text-muted">
                            <?php echo e(admin_lang('Use a full URL. Sign in and sign up stay on the main domain, and analyzer requests continue hitting the main domain backend.')); ?>

                        </small>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Limits')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 mb-2">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Home Page Images')); ?> : <span
                                class="red">*</span></label>
                        <input type="number" name="limits[home_page_images]" class="form-control"
                            value="<?php echo e($settings->limits->home_page_images); ?>" min="1" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Explore Page Images')); ?> : <span
                                class="red">*</span></label>
                        <input type="number" name="limits[explore_page_images]" class="form-control"
                            value="<?php echo e($settings->limits->explore_page_images); ?>" min="1" required>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Theme mode')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Default Mode')); ?> : <span class="red">*</span></label>
                        <select name="theme[mode_default]" class="form-select">
                            <option value="auto" <?php echo e($settings->theme->mode_default == 'auto' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Auto')); ?></option>
                            <option value="light" <?php echo e($settings->theme->mode_default == 'light' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Light')); ?></option>
                            <option value="dark" <?php echo e($settings->theme->mode_default == 'dark' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Dark')); ?></option>
                        </select>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label"><?php echo e(admin_lang('Mode Switcher Button')); ?> : </label>
                        <input type="checkbox" name="theme[mode_switcher]" data-toggle="toggle"
                            <?php echo e($settings->theme->mode_switcher ? 'checked' : ''); ?>>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <?php echo e(admin_lang('Currency')); ?>

                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-2">
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Currency Code')); ?> : <span
                                        class="red">*</span></label>
                                <input type="text" name="currency[code]" class="form-control"
                                    value="<?php echo e($settings->currency->code); ?>" placeholder="<?php echo e(admin_lang('USD')); ?>"
                                    required>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Currency Symbol')); ?> : <span
                                        class="red">*</span></label>
                                <input type="text" name="currency[symbol]" class="form-control"
                                    value="<?php echo e($settings->currency->symbol); ?>" placeholder="<?php echo e(admin_lang('$')); ?>"
                                    required>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Currency position')); ?> : <span
                                        class="red">*</span></label>
                                <select name="currency[position]" class="form-select">
                                    <option value="1" <?php echo e($settings->currency->position == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before price')); ?></option>
                                    <option value="2" <?php echo e($settings->currency->position == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After price')); ?></option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><?php echo e(admin_lang('Subscription')); ?></span>
                        <a href="<?php echo e(route('admin.settings.mailtemplates.index')); ?>"
                            class="btn btn-secondary btn-sm"><?php echo e(admin_lang('Mail Templates')); ?></a>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-2">
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Subscription About to expire reminder')); ?> :
                                    <span class="red">*</span></label>
                                <select name="subscription[about_to_expire_reminder]" class="form-select">
                                    <option value="1"
                                        <?php echo e($subscriptionSettings->about_to_expire_reminder == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before One day')); ?></option>
                                    <option value="2"
                                        <?php echo e($subscriptionSettings->about_to_expire_reminder == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before 2 days')); ?></option>
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->about_to_expire_reminder == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before 3 days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->about_to_expire_reminder == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before 7 days')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->about_to_expire_reminder == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Before 14 days')); ?></option>
                                </select>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Subscription Expired reminder')); ?> : <span
                                        class="red">*</span></label>
                                <select name="subscription[expired_reminder]" class="form-select">
                                    <option value="1"
                                        <?php echo e($subscriptionSettings->expired_reminder == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After One day')); ?></option>
                                    <option value="2"
                                        <?php echo e($subscriptionSettings->expired_reminder == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 2 days')); ?></option>
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->expired_reminder == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 3 days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->expired_reminder == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 7 days')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->expired_reminder == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 14 days')); ?></option>
                                </select>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('TradingView expired list delay')); ?> :
                                    <span class="red">*</span></label>
                                <select name="subscription[tradingview_expired_delay_days]" class="form-select">
                                    <option value="0"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 0 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Immediately')); ?></option>
                                    <option value="1"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After One day')); ?></option>
                                    <option value="2"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 2 days')); ?></option>
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 3 days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 7 days')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 14 days')); ?></option>
                                    <option value="30"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 30 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 1 Month')); ?></option>
                                    <option value="60"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 60 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 3 Months')); ?></option>
                                    <option value="120"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 120 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 6 Months')); ?></option>
                                    <option value="365"
                                        <?php echo e($subscriptionSettings->tradingview_expired_delay_days == 365 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 1 Year')); ?></option>
                                </select>
                                <small class="text-muted">
                                    <?php echo e(admin_lang('Choose when expired subscriptions should move approved or partial TradingView usernames into the expired admin list.')); ?>

                                </small>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Delete Expired subscriptions')); ?> : <span
                                        class="red">*</span></label>
                                <select name="subscription[delete_expired]" class="form-select">
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->delete_expired == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 3 days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->delete_expired == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 7 days')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->delete_expired == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 14 days')); ?></option>
                                    <option value="30"
                                        <?php echo e($subscriptionSettings->delete_expired == 30 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 1 Month')); ?></option>
                                    <option value="60"
                                        <?php echo e($subscriptionSettings->delete_expired == 60 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 3 Months')); ?></option>
                                    <option value="120"
                                        <?php echo e($subscriptionSettings->delete_expired == 120 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 6 Months')); ?></option>
                                    <option value="365"
                                        <?php echo e($subscriptionSettings->delete_expired == 365 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('After 1 Year')); ?></option>
                                </select>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Stripe overdue grace period')); ?> : <span
                                        class="red">*</span></label>
                                <select name="subscription[stripe_grace_period]" class="form-select">
                                    <option value="1"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('1 Day')); ?></option>
                                    <option value="2"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('2 Days')); ?></option>
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('3 Days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('7 Days')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('14 Days')); ?></option>
                                    <option value="30"
                                        <?php echo e($subscriptionSettings->stripe_grace_period == 30 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('30 Days')); ?></option>
                                </select>
                                <small class="text-muted"><?php echo e(admin_lang('When a Stripe payment stays overdue beyond this period, Tradeless marks the subscription as expired locally and removes access.')); ?></small>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Stripe failed-payment recovery reminders')); ?> :
                                </label>
                                <input type="checkbox" name="subscription[billing_recovery_reminder_enabled]"
                                    data-toggle="toggle"
                                    <?php echo e(!empty($subscriptionSettings->billing_recovery_reminder_enabled) ? 'checked' : ''); ?>>
                                <small class="text-muted d-block">
                                    <?php echo e(admin_lang('Send the first email immediately after Stripe billing recovery is required, then keep sending reminders on the interval below until payment is fixed or the subscription is removed.')); ?>

                                </small>
                            </div>
                            <div class="col-lg-12">
                                <label class="form-label"><?php echo e(admin_lang('Billing recovery reminder repeat interval')); ?> :
                                    <span class="red">*</span></label>
                                <select name="subscription[billing_recovery_reminder_interval_days]"
                                    class="form-select">
                                    <option value="1"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 1 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every day')); ?></option>
                                    <option value="2"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 2 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every 2 days')); ?></option>
                                    <option value="3"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 3 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every 3 days')); ?></option>
                                    <option value="7"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 7 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every week')); ?></option>
                                    <option value="14"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 14 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every 2 weeks')); ?></option>
                                    <option value="30"
                                        <?php echo e($subscriptionSettings->billing_recovery_reminder_interval_days == 30 ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Every 30 days')); ?></option>
                                </select>
                                <small class="text-muted">
                                    <?php echo e(admin_lang('These reminders send users back to the Billing Center so they can update their payment method and let Stripe retry the renewal.')); ?>

                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Colors')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 mb-2">
                    <?php $__currentLoopData = $settings->colors; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="col-lg-3">
                            <label class="form-label capitalize"><?php echo e(str_replace('_', ' ', $key)); ?> : <span
                                    class="red">*</span></label>
                            <div class="vironeer-color-picker input-group">
                                <span class="input-group-text colorpicker-input-addon">
                                    <i></i>
                                </span>
                                <input type="text" name="colors[<?php echo e($key); ?>]" class="form-control"
                                    value="<?php echo e($value); ?>" required>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Actions')); ?>

            </div>
            <div class="card-body">
                <div class="row g-3 mb-2">
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Enable Marketplace')); ?> :</label>
                        <input type="checkbox" name="actions[marketplace_status]" data-toggle="toggle"
                            data-on="<?php echo e(admin_lang('Enable')); ?>" data-off="<?php echo e(admin_lang('Disable')); ?>"
                            <?php echo e(($settings->actions->marketplace_status ?? true) ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Email Verification')); ?> :</label>
                        <input type="checkbox" name="actions[email_verification_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->email_verification_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Website Registration')); ?> :</label>
                        <input type="checkbox" name="actions[registration_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->registration_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Force SSL')); ?> : </label>
                        <input type="checkbox" name="actions[force_ssl_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->force_ssl_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('GDPR Cookie')); ?> : </label>
                        <input type="checkbox" name="actions[gdpr_cookie_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->gdpr_cookie_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Website blog')); ?> :</label>
                        <input type="checkbox" name="actions[blog_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->blog_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-4">
                        <label class="form-label"><?php echo e(admin_lang('Contact Page')); ?> : </label>
                        <input type="checkbox" name="actions[contact_page]" data-toggle="toggle"
                            data-on="<?php echo e(admin_lang('Enable')); ?>" data-off="<?php echo e(admin_lang('Disable')); ?>"
                            <?php echo e($settings->actions->contact_page ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-3">
                        <label class="form-label"><?php echo e(admin_lang('Features Status')); ?> : </label>
                        <input type="checkbox" name="actions[features_page]" data-toggle="toggle"
                            data-on="<?php echo e(admin_lang('Enable')); ?>" data-off="<?php echo e(admin_lang('Disable')); ?>"
                            <?php echo e($settings->actions->features_page ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-3">
                        <label class="form-label"><?php echo e(admin_lang('FAQs Status')); ?> : </label>
                        <input type="checkbox" name="actions[faqs_status]" data-toggle="toggle"
                            <?php echo e($settings->actions->faqs_status ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-3">
                        <label class="form-label"><?php echo e(admin_lang('Include language code in URL')); ?> : </label>
                        <input type="checkbox" name="actions[language_type]" data-toggle="toggle"
                            data-on="<?php echo e(admin_lang('Yes')); ?>" data-off="<?php echo e(admin_lang('No')); ?>"
                            <?php echo e($settings->actions->language_type ? 'checked' : ''); ?>>
                    </div>
                    <div class="col-xl-3">
                        <label class="form-label"><?php echo e(admin_lang('Navbar Language Menu')); ?> : </label>
                        <input type="checkbox" name="actions[language_menu_status]" data-toggle="toggle"
                            data-on="<?php echo e(admin_lang('Show')); ?>" data-off="<?php echo e(admin_lang('Hide')); ?>"
                            <?php echo e($settings->actions->language_menu_status ? 'checked' : ''); ?>>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header">
                <?php echo e(admin_lang('Theme Logos & Favicon')); ?>

            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Light Theme Logo')); ?></label>
                        <div class="my-3">
                            <div class="vironeer-image-preview bg-light">
                                <img id="vironeer-preview-img-1" src="<?php echo e(asset($settings->media->dark_logo)); ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <input id="vironeer-image-targeted-input-1" type="file" name="media[dark_logo]"
                                accept=".jpg, .jpeg, .png, .svg" class="form-control" hidden>
                            <button data-id="1" type="button"
                                class="vironeer-select-image-button btn btn-secondary btn-lg w-100 mb-2"><?php echo e(admin_lang('Choose Light Theme Logo')); ?></button>
                            <small class="text-muted"><?php echo e(admin_lang('Shown automatically in light mode. Supported: PNG, JPG, JPEG, SVG.')); ?></small>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Dark Theme Logo')); ?></label>
                        <div class="my-3">
                            <div class="vironeer-image-preview bg-dark">
                                <img id="vironeer-preview-img-2" src="<?php echo e(asset($settings->media->light_logo)); ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <input id="vironeer-image-targeted-input-2" type="file" name="media[light_logo]"
                                accept=".jpg, .jpeg, .png, .svg" class="form-control" hidden>
                            <button data-id="2" type="button"
                                class="vironeer-select-image-button btn btn-secondary btn-lg w-100 mb-2"><?php echo e(admin_lang('Choose Dark Theme Logo')); ?></button>
                            <small class="text-muted"><?php echo e(admin_lang('Shown automatically in dark mode. Supported: PNG, JPG, JPEG, SVG.')); ?></small>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Favicon')); ?></label>
                        <div class="my-3">
                            <div class="vironeer-image-preview bg-light">
                                <img id="vironeer-preview-img-3" src="<?php echo e(asset($settings->media->favicon)); ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <input id="vironeer-image-targeted-input-3" type="file" name="media[favicon]"
                                accept=".jpg, .jpeg, .png, .ico" class="form-control" hidden>
                            <button data-id="3" type="button"
                                class="vironeer-select-image-button btn btn-secondary btn-lg w-100 mb-2"><?php echo e(admin_lang('Choose Favicon')); ?></button>
                            <small class="text-muted"><?php echo e(admin_lang('Supported (PNG, JPG, JPEG, ICO)')); ?></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <?php echo e(admin_lang('Social Image')); ?> <small
                            class="text-muted"><?php echo e(admin_lang('(og:image)')); ?></small>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <div class="vironeer-image-preview-box bg-light">
                                <img id="vironeer-preview-img-4" src="<?php echo e(asset($settings->media->social_image)); ?>"
                                    width="100%" height="315px">
                            </div>
                        </div>
                        <div class="mb-3">
                            <input id="vironeer-image-targeted-input-4" type="file" name="media[social_image]"
                                accept="image/jpg, image/jpeg" class="form-control" hidden>
                            <button data-id="4" type="button"
                                class="vironeer-select-image-button btn btn-secondary btn-lg w-100 mb-2"><?php echo e(admin_lang('Choose Social Image')); ?></button>
                            <small class="text-muted">
                                <?php echo e(admin_lang('Supported (JPEG, JPG) Size')); ?> <strong>600x315px.</strong>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <?php $__env->startPush('styles_libs'); ?>
        <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/bootstrap-colorpicker/bootstrap-colorpicker.min.css')); ?>">
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/bootstrap-colorpicker/bootstrap-colorpicker.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            $(function() {
                $('.vironeer-color-picker').colorpicker();
            });
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\settings\general.blade.php ENDPATH**/ ?>