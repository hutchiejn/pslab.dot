
<?php $__env->startSection('title', 'Affiliate'); ?>
<?php $__env->startSection('container', 'dash-container-small'); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/affiliate-center.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/affiliate-center.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $selectedPayoutMethod = old('payout_method', optional($user->affiliatePayoutDetail)->payout_method);
        $savedPayoutDetails = (array) optional($user->affiliatePayoutDetail)->payout_details;
    ?>
    <div class="settings affiliate-ui">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <?php echo $__env->make('user.settings.partials.affiliate-tabs', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Affiliate Center</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="mb-3">
                                <label class="form-label" for="affiliateReferralUrl">Your Referral URL</label>
                                <div class="input-group">
                                    <input id="affiliateReferralUrl" type="text" class="form-control form-control-lg"
                                        value="<?php echo e($referralUrl); ?>" readonly>
                                    <button type="button" class="btn btn-primary btn-copy"
                                        data-clipboard-target="#affiliateReferralUrl" title="Copy referral URL"
                                        aria-label="Copy referral URL">Copy</button>
                                </div>
                                <small class="text-muted">Share this link to attribute new registrations to your affiliate account.</small>
                            </div>
                            <div class="affiliate-stats">
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Referred Users</small>
                                        <h4 class="mb-0"><?php echo e($stats['total_referred_users']); ?></h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Pending Commission</small>
                                        <h4 class="mb-0"><?php echo e(priceCode($stats['total_pending_commission'])); ?></h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Paid Commission</small>
                                        <h4 class="mb-0"><?php echo e(priceCode($stats['total_paid_commission'])); ?></h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Total Earned</small>
                                        <h4 class="mb-0"><?php echo e(priceCode($stats['total_commission_earned'])); ?></h4>
                                    </div>
                                </div>
                                <div>
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Available For Payout</small>
                                        <h4 class="mb-0"><?php echo e(priceCode($stats['available_for_payout'])); ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Recent Referrals</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <?php $__empty_1 = true; $__currentLoopData = $referrals; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $referral): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="d-flex justify-content-between gap-3 py-2"><span class="text-muted"><?php echo e(trim($referral->firstname . ' ' . $referral->lastname) ?: 'New referral'); ?></span><span class="text-muted small"><?php echo e($referral->referred_at ? dateFormat($referral->referred_at) : 'Date unavailable'); ?></span></div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <p class="text-muted mb-0">No referrals yet. Share your unique link to invite your first customer.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Requests</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="row g-3 align-items-start">
                                <div class="col-lg-8">
                                    <div class="subscription-box h-100">
                                        <small class="text-muted d-block mb-2">Eligible balance</small>
                                        <h4 class="mb-2"><?php echo e(priceCode($payoutState['available_balance'])); ?></h4>
                                        <div class="text-muted small">
                                            Minimum request amount:
                                            <strong><?php echo e(priceCode($payoutState['minimum_amount'])); ?></strong>
                                        </div>
                                        <?php if(!empty($payoutState['blocked_reason'])): ?>
                                            <div class="alert alert-warning mt-3 mb-0 py-2 px-3 small">
                                                <?php echo e($payoutState['blocked_reason']); ?>

                                            </div>
                                        <?php endif; ?>
                                        <?php if($payoutState['active_request']): ?>
                                            <div class="alert alert-info mt-3 mb-0 py-2 px-3 small">
                                                Current request #<?php echo e($payoutState['active_request']->id); ?> is <?php echo e($payoutState['active_request']->status); ?>.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <form action="<?php echo e(route('user.settings.affiliate.request-payout')); ?>" method="POST">
                                        <?php echo csrf_field(); ?>
                                        <button class="btn btn-primary ldp-btn-gradient w-100"
                                            <?php echo e($payoutState['can_request'] ? '' : 'disabled'); ?>>
                                            Request Payout
                                        </button>
                                    </form>
                                    <small class="text-muted d-block mt-2">
                                        We will use your currently saved payout method and details when you submit this request.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Method</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <form action="<?php echo e(route('user.settings.affiliate.payout')); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <div class="mb-3">
                                    <label class="form-label" for="affiliatePayoutMethod">Allowed Payout Methods</label>
                                    <select id="affiliatePayoutMethod" name="payout_method"
                                        class="form-select form-control-lg <?php $__errorArgs = ['payout_method'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" required>
                                        <option value="" disabled <?php echo e(empty($selectedPayoutMethod) ? 'selected' : ''); ?>>Choose a payout method</option>
                                        <?php $__currentLoopData = $allowedPayoutMethods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $method): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($method); ?>"
                                                <?php echo e($selectedPayoutMethod === $method ? 'selected' : ''); ?>>
                                                <?php echo e($payoutLabels[$method] ?? ucfirst(str_replace('_', ' ', $method))); ?>

                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                    <?php $__errorArgs = ['payout_method'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                        <div class="invalid-feedback d-block"><?php echo e($message); ?></div>
                                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label mb-2">Payout Details</label>
                                    <div class="affiliate-payout-methods">
                                        <?php $__currentLoopData = $allowedPayoutMethods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $method): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php
                                                $schema = $payoutMethodSchemas[$method] ?? null;
                                            ?>
                                            <?php if(empty($schema)) continue; ?>

                                            <div class="affiliate-payout-method-card border rounded-3 p-3 p-lg-4 <?php echo e($selectedPayoutMethod === $method ? '' : 'd-none'); ?>"
                                                data-payout-method-fields="<?php echo e($method); ?>">
                                                <div class="mb-3">
                                                    <div class="fw-semibold text-dark">
                                                        <?php echo e($payoutLabels[$method] ?? ucfirst(str_replace('_', ' ', $method))); ?> details
                                                    </div>
                                                    <div class="text-muted small mt-1"><?php echo e($schema['description']); ?></div>
                                                    <?php if(!empty($savedPayoutDetails['details']) && empty(collect($schema['fields'])->first(fn ($field) => !empty($savedPayoutDetails[$field['key']])))): ?>
                                                        <div class="alert alert-warning mt-3 mb-0 py-2 px-3 small">
                                                            You have older saved payout details for this method. Please review and re-save them using the new fields below.
                                                        </div>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="row g-3">
                                                    <?php $__currentLoopData = $schema['fields']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                        <?php
                                                            $fieldErrorKey = 'payout_details.' . $field['key'];
                                                            $fieldValue = old(
                                                                $fieldErrorKey,
                                                                data_get($savedPayoutDetails, $field['key'])
                                                            );
                                                        ?>
                                                        <div class="col-md-6">
                                                            <label class="form-label" for="payoutField<?php echo e(ucfirst($method)); ?><?php echo e(ucfirst($field['key'])); ?>">
                                                                <?php echo e($field['label']); ?>

                                                                <?php if(!empty($field['required'])): ?>
                                                                    <span class="text-danger">*</span>
                                                                <?php endif; ?>
                                                            </label>
                                                            <input
                                                                id="payoutField<?php echo e(ucfirst($method)); ?><?php echo e(ucfirst($field['key'])); ?>"
                                                                type="<?php echo e($field['type'] ?? 'text'); ?>"
                                                                name="payout_details[<?php echo e($field['key']); ?>]"
                                                                value="<?php echo e($fieldValue); ?>"
                                                                class="form-control form-control-lg <?php $__errorArgs = [$fieldErrorKey];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                                                placeholder="<?php echo e($field['placeholder'] ?? ''); ?>"
                                                                autocomplete="<?php echo e($field['autocomplete'] ?? 'off'); ?>"
                                                                <?php if(!empty($field['inputmode'])): ?> inputmode="<?php echo e($field['inputmode']); ?>" <?php endif; ?>
                                                                data-affiliate-required="<?php echo e(!empty($field['required']) ? '1' : '0'); ?>">
                                                            <?php $__errorArgs = [$fieldErrorKey];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                                                <div class="invalid-feedback"><?php echo e($message); ?></div>
                                                            <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                                            <?php if(!empty($field['help'])): ?>
                                                                <small class="text-muted d-block mt-1"><?php echo e($field['help']); ?></small>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>
                                    <small class="text-muted d-block mt-2">Only the methods allowed by admin can be selected and saved here.</small>
                                </div>
                                <button class="btn btn-primary ldp-btn-gradient">Save Payout Details</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0 mb-3">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Payout Request History</h6>
                        </div>
                        <div class="settings-box-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Amount</th>
                                            <th>Method</th>
                                            <th>Status</th>
                                            <th>Requested</th>
                                            <th>Paid</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $__empty_1 = true; $__currentLoopData = $payoutRequests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $payoutRequest): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <tr>
                                                <td>#<?php echo e($payoutRequest->id); ?></td>
                                                <td><?php echo e(priceCode($payoutRequest->total_amount)); ?></td>
                                                <td><?php echo e($payoutLabels[$payoutRequest->payout_method] ?? ucfirst(str_replace('_', ' ', $payoutRequest->payout_method))); ?></td>
                                                <td><span class="badge bg-secondary text-uppercase"><?php echo e($payoutRequest->status); ?></span></td>
                                                <td><?php echo e($payoutRequest->requested_at ? dateFormat($payoutRequest->requested_at) : dateFormat($payoutRequest->created_at)); ?></td>
                                                <td><?php echo e($payoutRequest->paid_at ? dateFormat($payoutRequest->paid_at) : '--'); ?></td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-4 text-muted">No payout requests yet.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="p-4">
                                <?php echo e($payoutRequests->links()); ?>

                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Recent Commissions</h6>
                        </div>
                        <div class="settings-box-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead>
                                        <tr>
                                            <th>Referred User</th>
                                            <th>Amount Paid</th>
                                            <th>Commission</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $__empty_1 = true; $__currentLoopData = $commissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $commission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <tr>
                                                <td><?php echo e($commission->referredUser->name ?? $commission->referredUser->email); ?></td>
                                                <td><?php echo e(priceCode($commission->amount_paid)); ?></td>
                                                <td><?php echo e(priceCode($commission->commission_amount)); ?></td>
                                                <td><span class="badge bg-secondary text-uppercase"><?php echo e($commission->status); ?></span></td>
                                                <td><?php echo e(dateFormat($commission->created_at)); ?></td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-muted">No affiliate commissions yet.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="p-4">
                                <?php echo e($commissions->links()); ?>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/clipboard/clipboard.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (function () {
            const methodSelect = document.getElementById('affiliatePayoutMethod');

            if (!methodSelect) {
                return;
            }

            const methodSections = document.querySelectorAll('[data-payout-method-fields]');

            function syncPayoutMethodFields() {
                const selectedMethod = methodSelect.value;

                methodSections.forEach(function (section) {
                    const isActive = section.getAttribute('data-payout-method-fields') === selectedMethod;

                    section.classList.toggle('d-none', !isActive);

                    section.querySelectorAll('input, textarea, select').forEach(function (field) {
                        const shouldRequire = isActive && field.getAttribute('data-affiliate-required') === '1';

                        field.disabled = !isActive;
                        field.required = shouldRequire;
                    });
                });
            }

            syncPayoutMethodFields();
            methodSelect.addEventListener('change', syncPayoutMethodFields);
        })();
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\affiliate.blade.php ENDPATH**/ ?>