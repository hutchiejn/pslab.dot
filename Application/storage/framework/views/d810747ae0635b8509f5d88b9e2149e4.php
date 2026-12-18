
<?php $__env->startSection('title', lang('Settings', 'account')); ?>
<?php $__env->startSection('container', 'dash-container-small'); ?>
<?php $__env->startSection('content'); ?>
    <div class="settings">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="mb-0"><?php echo e(lang('My Access', 'account')); ?></h6>

                                <?php if($canAddUsername): ?>
                                    <a href="javascript:void(0)" class="btn btn-primary ldp-btn-gradient" data-bs-toggle="modal" data-bs-target="#tradingviewUsernameModal">
                                        <i class="fas fa-user-pen me-1"></i>
                                        <span><?php echo e(lang('Add TradingView Username', 'account')); ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php if(!$canAddUsername): ?>
                                <div class="alert alert-info mb-3 py-3 px-3">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <?php echo e(lang('You have reached the maximum number of usernames for this plan.', 'account')); ?>

                                    <a href="<?php echo e(route('pricing')); ?>" target="_blank" class="fw-bold text-decoration-underline" style="color: #0fe922 !important;">
                                        <?php echo e(lang('Upgrade', 'account')); ?>

                                    </a>
                                    <?php echo e(lang('to add more usernames', 'account')); ?>.
                                </div>
                            <?php endif; ?>

                            <?php if(!is_null($usernameLimit)): ?>
                                <div class="d-flex align-items-center">
                                    <span class="badge bg-secondary px-3 py-2">
                                        <i class="fas fa-users me-2"></i>
                                        <?php echo e(lang('Active Usernames', 'account')); ?>: 
                                        <strong><?php echo e($activeCount); ?> / <?php echo e($usernameLimit); ?></strong>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <h6 class="mt-4 mb-4 ms-3"><?php echo e(lang('TradingView Usernames', 'account')); ?></h6>

                        <div class="dash-table">
                            <?php if($tradingviewUsernames->count() > 0): ?>
                                <table class="table table-striped table-light mb-0">
                                    <thead>
                                        <tr>
                                            <th><?php echo e(lang('Username', 'account')); ?></th>
                                            <th><?php echo e(lang('Status', 'account')); ?></th>
                                            <th><?php echo e(lang('Date Requested', 'account')); ?></th>
                                            <th class="text-center"><?php echo e(lang('Actions', 'account')); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $__currentLoopData = $tradingviewUsernames; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tradingviewUsername): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <tr>
                                                <td>
                                                    <?php echo e($tradingviewUsername->username); ?>

                                                </td>
                                                <td>
                                                    <?php if($tradingviewUsername->isApproved()): ?>
                                                        <span class="badge bg-success"><?php echo e(lang('Approved', 'account')); ?></span>
                                                    <?php endif; ?>

                                                    <?php if($tradingviewUsername->isPending()): ?>
                                                        <span class="badge bg-warning"><?php echo e(lang('Pending', 'account')); ?></span>
                                                    <?php endif; ?>

                                                    <?php if($tradingviewUsername->isDeclined()): ?>
                                                        <span class="badge bg-danger"><?php echo e(lang('Declined', 'account')); ?></span>
                                                    <?php endif; ?>

                                                    <?php if($tradingviewUsername->isRemoved()): ?>
                                                        <span class="badge bg-danger"><?php echo e(lang('Removed', 'account')); ?></span>
                                                    <?php endif; ?>

                                                    <?php if($tradingviewUsername->isPartial()): ?>
                                                        <span class="badge bg-warning"><?php echo e(lang('Partial', 'account')); ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo e(dateFormat($tradingviewUsername->created_at)); ?></td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-sm btn-primary ldp-btn-gradient view-access-btn" 
                                                            data-username-id="<?php echo e($tradingviewUsername->id); ?>"
                                                            data-username="<?php echo e($tradingviewUsername->username); ?>"
                                                            data-route-url="<?php echo e(route('user.settings.access.scripts')); ?>"
                                                            data-lang-granted="<?php echo e(lang('Granted', 'account')); ?>"
                                                            data-lang-pending="<?php echo e(lang('Pending', 'account')); ?>"
                                                            data-lang-declined="<?php echo e(lang('Declined', 'account')); ?>"
                                                            data-lang-removed="<?php echo e(lang('Removed', 'account')); ?>"
                                                            data-lang-view-details="<?php echo e(lang('View Details', 'account')); ?>"
                                                            data-lang-error="<?php echo e(lang('Failed to load script access data', 'account')); ?>">
                                                        <i class="fas fa-eye me-1"></i><?php echo e(lang('View Access', 'account')); ?>

                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="py-5 text-center">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="mb-3" width="150" height="150"
                                        viewBox="0 0 647.63626 632.17383" xmlns:xlink="http://www.w3.org/1999/xlink">
                                        <path
                                            d="M687.3279,276.08691H512.81813a15.01828,15.01828,0,0,0-15,15v387.85l-2,.61005-42.81006,13.11a8.00676,8.00676,0,0,1-9.98974-5.31L315.678,271.39691a8.00313,8.00313,0,0,1,5.31006-9.99l65.97022-20.2,191.25-58.54,65.96972-20.2a7.98927,7.98927,0,0,1,9.99024,5.3l32.5498,106.32Z"
                                            transform="translate(-276.18187 -133.91309)" fill="#f2f2f2" />
                                        <path
                                            d="M725.408,274.08691l-39.23-128.14a16.99368,16.99368,0,0,0-21.23-11.28l-92.75,28.39L380.95827,221.60693l-92.75,28.4a17.0152,17.0152,0,0,0-11.28028,21.23l134.08008,437.93a17.02661,17.02661,0,0,0,16.26026,12.03,16.78926,16.78926,0,0,0,4.96972-.75l63.58008-19.46,2-.62v-2.09l-2,.61-64.16992,19.65a15.01489,15.01489,0,0,1-18.73-9.95l-134.06983-437.94a14.97935,14.97935,0,0,1,9.94971-18.73l92.75-28.4,191.24024-58.54,92.75-28.4a15.15551,15.15551,0,0,1,4.40966-.66,15.01461,15.01461,0,0,1,14.32032,10.61l39.0498,127.56.62012,2h2.08008Z"
                                            transform="translate(-276.18187 -133.91309)" fill="#3f3d56" />
                                        <path
                                            d="M398.86279,261.73389a9.0157,9.0157,0,0,1-8.61133-6.3667l-12.88037-42.07178a8.99884,8.99884,0,0,1,5.9712-11.24023l175.939-53.86377a9.00867,9.00867,0,0,1,11.24072,5.9707l12.88037,42.07227a9.01029,9.01029,0,0,1-5.9707,11.24072L401.49219,261.33887A8.976,8.976,0,0,1,398.86279,261.73389Z"
                                            transform="translate(-276.18187 -133.91309)"
                                            fill="<?php echo e($settings->colors->primary_color); ?>" />
                                        <circle cx="190.15351" cy="24.95465" r="20"
                                            fill="<?php echo e($settings->colors->primary_color); ?>" />
                                        <circle cx="190.15351" cy="24.95465" r="12.66462" fill="#fff" />
                                        <path
                                            d="M878.81836,716.08691h-338a8.50981,8.50981,0,0,1-8.5-8.5v-405a8.50951,8.50951,0,0,1,8.5-8.5h338a8.50982,8.50982,0,0,1,8.5,8.5v405A8.51013,8.51013,0,0,1,878.81836,716.08691Z"
                                            transform="translate(-276.18187 -133.91309)" fill="#e6e6e6" />
                                        <path
                                            d="M723.31813,274.08691h-210.5a17.02411,17.02411,0,0,0-17,17v407.8l2-.61v-407.19a15.01828,15.01828,0,0,1,15-15H723.93825Zm183.5,0h-394a17.02411,17.02411,0,0,0-17,17v458a17.0241,17.0241,0,0,0,17,17h394a17.0241,17.0241,0,0,0,17-17v-458A17.02411,17.02411,0,0,0,906.81813,274.08691Zm15,475a15.01828,15.01828,0,0,1-15,15h-394a15.01828,15.01828,0,0,1-15-15v-458a15.01828,15.01828,0,0,1,15-15h394a15.01828,15.01828,0,0,1,15,15Z"
                                            transform="translate(-276.18187 -133.91309)" fill="#3f3d56" />
                                        <path
                                            d="M801.81836,318.08691h-184a9.01015,9.01015,0,0,1-9-9v-44a9.01016,9.01016,0,0,1,9-9h184a9.01016,9.01016,0,0,1,9,9v44A9.01015,9.01015,0,0,1,801.81836,318.08691Z"
                                            transform="translate(-276.18187 -133.91309)"
                                            fill="<?php echo e($settings->colors->primary_color); ?>" />
                                        <circle cx="433.63626" cy="105.17383" r="20"
                                            fill="<?php echo e($settings->colors->primary_color); ?>" />
                                        <circle cx="433.63626" cy="105.17383" r="12.18187" fill="#fff" />
                                    </svg>
                                    <h4><?php echo e(lang('Empty Section', 'account')); ?></h4>
                                    <p class="mb-3 text-muted">
                                        <?php echo e(lang('This section is currently empty and has no content, please check it later.', 'account')); ?>

                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div id="script-access-section" class="mt-4" style="display: none;">
                        <hr class="mb-4" />
                        
                        <div class="d-flex justify-content-between align-items-center mb-4 ms-3 me-3">
                            <h6 class="mb-0">
                                <?php echo e(lang('Script Access for', 'account')); ?>: <span id="selected-username" class="text-primary ms-1"></span>
                            </h6>
                            <button type="button" class="btn btn-sm btn-secondary ldp-btn-gradient" id="close-script-access">
                                <i class="fas fa-times me-1"></i><?php echo e(lang('Close', 'account')); ?>

                            </button>
                        </div>

                        <div class="dash-table">
                            <div id="script-access-loading" class="py-5 text-center">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden"><?php echo e(lang('Loading...', 'account')); ?></span>
                                </div>
                            </div>

                            <div id="script-access-content" style="display: none;">
                                <table class="table table-striped table-light mb-0">
                                    <thead>
                                        <tr>
                                            <th><?php echo e(lang('Script Name', 'account')); ?></th>
                                            <th><?php echo e(lang('Type', 'account')); ?></th>
                                            <th><?php echo e(lang('Status', 'account')); ?></th>
                                            <th class="text-center"><?php echo e(lang('Actions', 'account')); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="script-access-tbody">
                                    </tbody>
                                </table>
                            </div>

                            <div id="script-access-empty" class="py-5 text-center" style="display: none;">
                                <svg xmlns="http://www.w3.org/2000/svg" class="mb-3" width="150" height="150"
                                    viewBox="0 0 647.63626 632.17383" xmlns:xlink="http://www.w3.org/1999/xlink">
                                    <path
                                        d="M687.3279,276.08691H512.81813a15.01828,15.01828,0,0,0-15,15v387.85l-2,.61005-42.81006,13.11a8.00676,8.00676,0,0,1-9.98974-5.31L315.678,271.39691a8.00313,8.00313,0,0,1,5.31006-9.99l65.97022-20.2,191.25-58.54,65.96972-20.2a7.98927,7.98927,0,0,1,9.99024,5.3l32.5498,106.32Z"
                                        transform="translate(-276.18187 -133.91309)" fill="#f2f2f2" />
                                    <path
                                        d="M725.408,274.08691l-39.23-128.14a16.99368,16.99368,0,0,0-21.23-11.28l-92.75,28.39L380.95827,221.60693l-92.75,28.4a17.0152,17.0152,0,0,0-11.28028,21.23l134.08008,437.93a17.02661,17.02661,0,0,0,16.26026,12.03,16.78926,16.78926,0,0,0,4.96972-.75l63.58008-19.46,2-.62v-2.09l-2,.61-64.16992,19.65a15.01489,15.01489,0,0,1-18.73-9.95l-134.06983-437.94a14.97935,14.97935,0,0,1,9.94971-18.73l92.75-28.4,191.24024-58.54,92.75-28.4a15.15551,15.15551,0,0,1,4.40966-.66,15.01461,15.01461,0,0,1,14.32032,10.61l39.0498,127.56.62012,2h2.08008Z"
                                        transform="translate(-276.18187 -133.91309)" fill="#3f3d56" />
                                    <path
                                        d="M398.86279,261.73389a9.0157,9.0157,0,0,1-8.61133-6.3667l-12.88037-42.07178a8.99884,8.99884,0,0,1,5.9712-11.24023l175.939-53.86377a9.00867,9.00867,0,0,1,11.24072,5.9707l12.88037,42.07227a9.01029,9.01029,0,0,1-5.9707,11.24072L401.49219,261.33887A8.976,8.976,0,0,1,398.86279,261.73389Z"
                                        transform="translate(-276.18187 -133.91309)"
                                        fill="<?php echo e($settings->colors->primary_color); ?>" />
                                    <circle cx="190.15351" cy="24.95465" r="20"
                                        fill="<?php echo e($settings->colors->primary_color); ?>" />
                                    <circle cx="190.15351" cy="24.95465" r="12.66462" fill="#fff" />
                                    <path
                                        d="M878.81836,716.08691h-338a8.50981,8.50981,0,0,1-8.5-8.5v-405a8.50951,8.50951,0,0,1,8.5-8.5h338a8.50982,8.50982,0,0,1,8.5,8.5v405A8.51013,8.51013,0,0,1,878.81836,716.08691Z"
                                        transform="translate(-276.18187 -133.91309)" fill="#e6e6e6" />
                                    <path
                                        d="M723.31813,274.08691h-210.5a17.02411,17.02411,0,0,0-17,17v407.8l2-.61v-407.19a15.01828,15.01828,0,0,1,15-15H723.93825Zm183.5,0h-394a17.02411,17.02411,0,0,0-17,17v458a17.0241,17.0241,0,0,0,17,17h394a17.0241,17.0241,0,0,0,17-17v-458A17.02411,17.02411,0,0,0,906.81813,274.08691Zm15,475a15.01828,15.01828,0,0,1-15,15h-394a15.01828,15.01828,0,0,1-15-15v-458a15.01828,15.01828,0,0,1,15-15h394a15.01828,15.01828,0,0,1,15,15Z"
                                        transform="translate(-276.18187 -133.91309)" fill="#3f3d56" />
                                    <path
                                        d="M801.81836,318.08691h-184a9.01015,9.01015,0,0,1-9-9v-44a9.01016,9.01016,0,0,1,9-9h184a9.01016,9.01016,0,0,1,9,9v44A9.01015,9.01015,0,0,1,801.81836,318.08691Z"
                                        transform="translate(-276.18187 -133.91309)"
                                        fill="<?php echo e($settings->colors->primary_color); ?>" />
                                    <circle cx="433.63626" cy="105.17383" r="20"
                                        fill="<?php echo e($settings->colors->primary_color); ?>" />
                                    <circle cx="433.63626" cy="105.17383" r="12.18187" fill="#fff" />
                                </svg>
                                <h4><?php echo e(lang('No Script Access', 'account')); ?></h4>
                                <p class="mb-3 text-muted">
                                    <?php echo e(lang('This username does not have access to any scripts yet.', 'account')); ?>

                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('styles'); ?>
    <style>
      .modal-backdrop.show { opacity: .75; }
    </style>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts_libs'); ?>
    
    <?php echo app('Illuminate\Foundation\Vite')('resources/js/user.js'); ?>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('modals'); ?>
    <?php echo $__env->make('user.includes.modals.user-tradingview-username-modal', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\request-access.blade.php ENDPATH**/ ?>