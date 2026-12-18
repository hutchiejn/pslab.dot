
<?php $__env->startSection('title', admin_lang('Edit Plan') . ' | ' . $plan->name); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('back', route('admin.plans.index')); ?>
<?php $__env->startSection('content'); ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.plans.update', $plan->id)); ?>" method="POST">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PUT'); ?>
        <div class="card custom-card mb-4">
            <div class="card-header bg-primary text-white">
                <?php echo e(admin_lang('Plan details')); ?>

            </div>
            <ul id="customFeatures" class="custom-list-group list-group list-group-flush">
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Multi-Exchange Bots')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Allow one logical bot to execute on more than one exchange account.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="hidden" name="multi_exchange_enabled" value="0">
                            <input type="checkbox" name="multi_exchange_enabled" value="1" data-toggle="toggle"
                                data-on="<?php echo e(admin_lang('Enabled')); ?>" data-off="<?php echo e(admin_lang('Disabled')); ?>"
                                <?php echo e(old('multi_exchange_enabled', $plan->multi_exchange_enabled) ? 'checked' : ''); ?>>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Maximum Exchanges Per Bot')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Used only when Multi-Exchange Bots is enabled. Disabled plans always allow one.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_exchanges_per_bot" class="form-control"
                                value="<?php echo e(old('max_exchanges_per_bot', $plan->max_exchanges_per_bot ?: 1)); ?>" min="1" max="50">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label"><strong><?php echo e(admin_lang('Plan Name')); ?> : <span
                                        class="red">*</span></strong></label>
                        </div>
                        <div class="col-12 col-lg-2">
                            <input type="checkbox" name="is_featured" class="form-check-input"
                                <?php echo e($plan->isFeatured() ? 'checked' : ''); ?>>
                            <label><?php echo e(admin_lang('Featured plan')); ?></label>
                        </div>
                        <div class="col col-lg-4">
                            <input type="text" name="name" class="form-control" required value="<?php echo e($plan->name); ?>"
                                placeholder="<?php echo e(admin_lang('Enter plan name')); ?>" autofocus>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Short description')); ?> : <span
                                        class="red">*</span></strong></label>
                        </div>
                        <div class="col-12 col-lg-4">
                            <textarea name="short_description" class="form-control" required placeholder="<?php echo e(admin_lang('Max 150 character')); ?>"><?php echo e($plan->short_description); ?></textarea>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label"><strong><?php echo e(admin_lang('Plan Interval')); ?> :
                                </strong></strong></label>
                        </div>
                        <div class="col col-lg-4">
                            <select class="form-select" disabled required>
                                <option value="3" <?php echo e(old('interval', $plan->interval) == 3 ? 'selected' : ''); ?>>
                                    <?php echo e(admin_lang('Daily')); ?>

                                </option>
                                <option value="1" <?php echo e(old('interval', $plan->interval) == 1 ? 'selected' : ''); ?>>
                                    <?php echo e(admin_lang('Monthly')); ?>

                                </option>
                                <option value="2" <?php echo e(old('interval', $plan->interval) == 2 ? 'selected' : ''); ?>>
                                    <?php echo e(admin_lang('Yearly')); ?>

                                </option>
                            </select>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label"><strong><?php echo e(admin_lang('Plan Price')); ?> : <span
                                        class="red">*</span></strong></strong></label>
                        </div>
                        <div class="col-12 col-lg-2">
                            <input type="checkbox" name="is_free" class="free-plan-checkbox form-check-input"
                                <?php echo e($plan->isFree() ? 'checked' : ''); ?>>
                            <label><?php echo e(admin_lang('Free')); ?></label>
                        </div>
                        <div class="col col-lg-4">
                            <div class="custom-input-group input-group plan-price">
                                <input type="text" name="price" class="form-control input-price"
                                    value="<?php echo e(price($plan->price)); ?>" placeholder="0.00" required
                                    <?php echo e($plan->isFree() ? 'disabled' : ''); ?> />
                                <span
                                    class="input-group-text <?php echo e($plan->isFree() ? 'disabled' : ''); ?>"><strong><?php echo e($settings->currency->code); ?></strong></span>
                            </div>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Pinescripts')); ?>

                                    : <span class="red">*</span></strong></label>
                            <small><?php echo e(admin_lang('Enter the allowed pinescripts for this plan.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-6">
                            <select name="scripts[]" class="form-select select2" multiple="multiple">
                                <?php $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($script->id); ?>"
                                            <?php if(isset($plan->scripts) && is_array($plan->scripts) && in_array($script->id, $plan->scripts)): echo 'selected'; endif; ?>>
                                        <?php echo e($script->name); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Stripe Product ID')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Optional reference to the Stripe product for this plan.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="text" name="stripe_product_id" class="form-control"
                                value="<?php echo e(old('stripe_product_id', $plan->stripe_product_id)); ?>"
                                placeholder="<?php echo e(admin_lang('prod_...')); ?>">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Stripe Price ID')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Required for paid plans. Use the recurring Stripe price that matches this billing interval.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="text" name="stripe_price_id" class="form-control"
                                value="<?php echo e(old('stripe_price_id', $plan->stripe_price_id)); ?>"
                                placeholder="<?php echo e(admin_lang('price_...')); ?>">
                        </div>
                    </div>
                </li>
                <?php echo $__env->make('admin.plans.trial-days', ['trialDays' => $plan->trial_days], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php echo $__env->make('admin.plans.visibility', ['isVisible' => $plan->is_visible], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <li class="list-group-item">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Show advertisements')); ?> :
                                </strong></label>
                            <small><?php echo e(admin_lang('Show the advertisements (Yes/No)')); ?></small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="checkbox" name="advertisements" data-toggle="toggle"
                                data-on="<?php echo e(admin_lang('Yes')); ?>" data-off="<?php echo e(admin_lang('No')); ?>"
                                <?php echo e($plan->advertisements ? 'checked' : ''); ?>>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Max TradingView Usernames')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Maximum number of TradingView usernames users can add. Leave empty or set to 0 for unlimited.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_tradingview_usernames" class="form-control" 
                                value="<?php echo e($plan->max_tradingview_usernames); ?>" 
                                min="0" max="1000" 
                                placeholder="<?php echo e(admin_lang('Leave empty for unlimited')); ?>">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Max Active Bots')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Maximum running bots allowed for this plan. Leave empty or set to 0 for unlimited.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_active_bots" class="form-control"
                                value="<?php echo e(old('max_active_bots', $plan->max_active_bots)); ?>"
                                min="0" max="1000"
                                placeholder="<?php echo e(admin_lang('Leave empty for unlimited')); ?>">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Max Margin Per Bot (USDT)')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Maximum initial margin (investment amount) allowed per bot for this plan. Leave empty or set to 0 for unlimited.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_margin_per_bot" class="form-control"
                                value="<?php echo e(old('max_margin_per_bot', $plan->max_margin_per_bot)); ?>"
                                min="0" max="999999999" step="0.01"
                                placeholder="<?php echo e(admin_lang('Leave empty for unlimited')); ?>">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Allow Bot Sharing')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Allow users on this plan to create copy bot invite links and email invitations.')); ?></small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="hidden" name="allow_bot_sharing" value="0">
                            <input type="checkbox" name="allow_bot_sharing" value="1" data-toggle="toggle"
                                data-on="<?php echo e(admin_lang('Yes')); ?>" data-off="<?php echo e(admin_lang('No')); ?>"
                                <?php echo e(old('allow_bot_sharing', $plan->allow_bot_sharing) ? 'checked' : ''); ?>>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label d-block"><strong><?php echo e(admin_lang('Allowed Exchanges')); ?> :</strong></label>
                            <small><?php echo e(admin_lang('Limit this plan to selected exchanges. Leave empty to allow all exchanges.')); ?></small>
                        </div>
                        <div class="col-12 col-lg-6">
                            <?php
                                $selectedExchanges = old('allowed_exchange_ids', $plan->allowed_exchange_ids ?? []);
                            ?>
                            <select name="allowed_exchange_ids[]" class="form-select select2" multiple="multiple">
                                <?php $__currentLoopData = $exchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($exchange->id); ?>"
                                        <?php if(in_array((string) $exchange->id, array_map('strval', (array) $selectedExchanges), true)): echo 'selected'; endif; ?>>
                                        <?php echo e($exchange->displayLabel()); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>
                </li>
                <?php if($plan->custom_features): ?>
                    <?php $__currentLoopData = $plan->custom_features; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li id="customFeature<?php echo e($key); ?>" class="list-group-item">
                            <div class="row g-2 align-items-center">
                                <div class="col">
                                    <input type="text" name="custom_features[<?php echo e($key); ?>][name]"
                                        placeholder="<?php echo e(admin_lang('Enter name')); ?>" class="form-control"
                                        value="<?php echo e(is_object($value) ? $value->name : $value); ?>" required>
                                </div>
                                <div class="col-auto">
                                    <button type="button" data-id="<?php echo e($key); ?>"
                                        class="removeFeature btn btn-danger"><i class="fa fa-trash-alt"></i></button>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endif; ?>
            </ul>
        </div>
        <button type="button" id="addCustomFeature" class="btn btn-primary"><i
                class="fa fa-plus me-2"></i><?php echo e(admin_lang('Add custom feature')); ?></button>
    </form>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/jquery/jquery.priceformat.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('top_scripts'); ?>
        <script>
            "use strict";
            var customFeatureI = <?php echo e($plan->custom_features ? count($plan->custom_features) - 1 : -1); ?>;
        </script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\plans\edit.blade.php ENDPATH**/ ?>