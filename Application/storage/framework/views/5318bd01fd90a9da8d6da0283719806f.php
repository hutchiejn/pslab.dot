

<?php $__env->startSection('title', 'Exchange Accounts'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $isImpersonatingSession = app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
    ?>
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-shield-alt"></i> Exchange API Keys</span>
                <h5 class="mb-2">Connect the account your bots will trade from</h5>
                <p class="mb-0">Add API credentials once, verify the connection, then reuse the account across Tradeless bots.</p>
            </div>
            <div class="bot-card-actions">
                <a href="<?php echo e(route('user.bots.index')); ?>" class="btn btn-light btn-md">View Bots</a>
                <?php if(!$isImpersonatingSession): ?>
                    <a href="<?php echo e(route('user.exchange-accounts.create')); ?>" class="btn btn-primary btn-md">
                        <i class="fas fa-plus me-2"></i>Add Account
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if($isImpersonatingSession): ?>
            <div class="alert alert-warning d-flex gap-2 align-items-start">
                <i class="fas fa-user-secret mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Impersonation read-only mode</strong>
                    <span>Exchange account list is visible, but add/edit/test/delete actions are disabled while impersonating.</span>
                </div>
            </div>
        <?php endif; ?>

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Connected Exchanges</h6>
                    <p class="bot-panel-subtitle mb-0">Saved API keys can be linked to one or more bots.</p>
                </div>
                <span class="bot-badge bot-badge-neutral"><?php echo e($accounts->count()); ?> saved</span>
            </div>
            <div class="bot-panel-body">
                <?php $__empty_1 = true; $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php
                        $accountAllowedSymbolsCount = $account->allowedSymbolsCount();
                    ?>
                    <?php if($loop->first): ?>
                        <div class="table-responsive">
                            <table class="table bot-table bot-list-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Account</th>
                                        <th>Exchange</th>
                                        <th>API Key</th>
                                        <th>Used By Bots</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                    <?php endif; ?>
                    <tr>
                        <td data-label="Account">
                            <div class="bot-row-primary">
                                <strong class="bot-row-title"><?php echo e($account->name); ?></strong>
                                <div class="bot-row-meta"><?php echo e($account->description ?: 'No description added'); ?></div>
                                <div class="bot-row-meta mt-1">
                                    Symbols<?php echo e(!is_null($accountAllowedSymbolsCount) ? ' (' . $accountAllowedSymbolsCount . ')' : ''); ?>:
                                    <?php echo e($account->allowedSymbolsDisplayText()); ?>

                                </div>
                            </div>
                        </td>
                        <td data-label="Exchange">
                            <?php
                                $exchange = $account->exchange;
                                $exchangeName = $exchange->name ?? 'Binance';
                            ?>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if($exchange && $exchange->logo_url): ?>
                                        <img src="<?php echo e($exchange->logo_url); ?>" alt="<?php echo e($exchangeName); ?>" class="rounded-circle shadow-sm" width="28" height="28">
                                    <?php else: ?>
                                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 28px; height: 28px; font-size: 12px; font-weight: 700;">
                                            <?php echo e(substr($exchangeName, 0, 1)); ?>

                                        </div>
                                    <?php endif; ?>
                                    <span class="bot-badge bot-badge-neutral"><?php echo e($exchangeName); ?></span>
                                </div>
                                <span class="bot-badge bot-badge-draft"><?php echo e($account->is_live ? 'Live' : 'Testnet'); ?></span>
                            </div>
                        </td>
                        <td data-label="API Key">
                            <?php if($isImpersonatingSession): ?>
                                <span class="text-muted">Restricted during impersonation</span>
                            <?php else: ?>
                                <code><?php echo e($account->masked_api_key); ?></code>
                            <?php endif; ?>
                        </td>
                        <td data-label="Used By Bots">
                            <div class="bot-row-value"><?php echo e($account->bots_count); ?></div>
                        </td>
                        <td data-label="Actions" class="text-end">
                            <?php if($isImpersonatingSession): ?>
                                <span class="text-muted small">Disabled during impersonation</span>
                            <?php else: ?>
                                <div class="bot-row-actions">
                                    <a class="btn btn-sm btn-light" href="<?php echo e(route('user.exchange-accounts.edit', $account)); ?>">
                                        <i class="fas fa-pen me-1"></i>Edit
                                    </a>
                                    <form action="<?php echo e(route('user.exchange-accounts.test', $account->id)); ?>" method="POST" data-ajax-submit data-ajax-no-reload>
                                        <?php echo csrf_field(); ?>
                                        <button class="btn btn-sm btn-light" type="submit" data-processing-submit data-processing-text="Testing...">
                                            <i class="fas fa-plug me-1"></i>Test
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal"
                                        data-bs-target="#deleteAccountModal<?php echo e($account->id); ?>">
                                        <i class="fas fa-trash-alt me-1"></i>Delete
                                    </button>
                                    <form id="deleteExchangeAccountForm<?php echo e($account->id); ?>"
                                        action="<?php echo e(route('user.exchange-accounts.destroy', $account->id)); ?>" method="POST"
                                        class="d-none" data-ajax-submit data-exchange-account-delete-form="true">
                                        <?php echo csrf_field(); ?>
                                        <?php echo method_field('DELETE'); ?>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if($loop->last): ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <div class="bot-empty">
                        <span class="bot-empty-icon"><i class="fas fa-plug"></i></span>
                        <h6 class="bot-card-title mb-2">No exchange account connected</h6>
                        <p class="bot-muted mb-3">Add an exchange API key to unlock bot creation.</p>
                        <?php if(!$isImpersonatingSession): ?>
                            <a href="<?php echo e(route('user.exchange-accounts.create')); ?>" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i>Add Your First Account
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if(!$isImpersonatingSession): ?>
        <?php $__currentLoopData = $accounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'deleteAccountModal'.e($account->id).'','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => false]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'deleteAccountModal'.e($account->id).'','theme' => 'dark','footerAlign' => 'end','backdrop' => 'static','keyboard' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false)]); ?>
            <h5 class="text-white mb-0">Delete Exchange API Key</h5>
            <p class="bot-muted mb-0 mt-2">
                Delete <strong class="text-white"><?php echo e($account->name); ?></strong>? This removes the saved API key from your account.
            </p>

             <?php $__env->slot('footer', null, []); ?> 
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button
                    type="submit"
                    form="deleteExchangeAccountForm<?php echo e($account->id); ?>"
                    class="btn btn-primary btn-sm px-4"
                    data-exchange-account-delete-submit="true"
                    data-processing-submit
                    data-processing-text="Processing...">
                    Delete Account
                </button>
             <?php $__env->endSlot(); ?>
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
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\exchange-accounts\index.blade.php ENDPATH**/ ?>