
<?php $__env->startSection('title', installer_trans('Import')); ?>
<?php $__env->startSection('content'); ?>
    <div class="vironeer-steps-body">
        <p class="vironeer-form-info-text">
            <?php echo e(installer_trans('Import your database, some servers may not support this feature or have problems, so we recommend using manual Import if you encounter a problem with automatic Import.')); ?>

        </p>
        <ul class="nav nav-tabs" id="myTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active text-success" id="auto-tab" data-bs-toggle="tab" data-bs-target="#auto"
                    type="button" role="tab" aria-controls="auto" aria-selected="true"><i
                        class="fas fa-file-import me-2"></i><?php echo e(installer_trans('Auto Import')); ?></button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link text-secondary" id="manual-tab" data-bs-toggle="tab" data-bs-target="#manual"
                    type="button" role="tab" aria-controls="manual" aria-selected="false"><i
                        class="fas fa-file-download me-2"></i><?php echo e(installer_trans('Manual Import')); ?></button>
            </li>
        </ul>
        <div class="tab-content" id="myTabContent">
            <div class="tab-pane fade show active" id="auto" role="tabpanel" aria-labelledby="auto-tab">
                <div class="card-body border-top-0 py-4">
                    <h3 class="text-muted mb-3">
                        <?php echo e(installer_trans('Importing your database automatically, click import now')); ?>

                    </h3>
                    <div class="mb-4">
                        <form action="<?php echo e(route('install.database.import')); ?>" method="POST">
                            <?php echo csrf_field(); ?>
                            <button class="btn btn-success btn-md"><i
                                    class="fas fa-upload me-2"></i><?php echo e(installer_trans('Import Now')); ?></button>
                        </form>
                    </div>
                    <div class="alert alert-danger mb-0">
                        <div class="row g-3">
                            <div class="col-lg-4">
                                <img src="<?php echo e(asset('assets/vendor/install/img/import-error.png')); ?>" width="100%">
                            </div>
                            <div class="col-lg-8">
                                <strong><?php echo e(installer_trans('Important Notice !')); ?> :</strong>
                                <hr>
                                <p><?php echo e(installer_trans('Auto import is not supported on some servers, if you click import and you get 500 Error that means your server does not support it, please use the manual import.')); ?>

                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="manual" role="tabpanel" aria-labelledby="manual-tab">
                <div class="card-body border-top-0 p-4">
                    <h3 class="text-muted mb-3">
                        <?php echo e(installer_trans('Importing your database Manually, follow the steps')); ?>

                    </h3>
                    <hr>
                    <div class="mb-0">
                        <div class="step-1">
                            <h5 class="text-muted mb-3"><?php echo e(installer_trans('1 - Download the SQL file')); ?></h5>
                            <form action="<?php echo e(route('install.database.import.download')); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <button class="btn btn-warning btn-md"><i
                                        class="fas fa-download me-2"></i><?php echo e(installer_trans('Download SQL file')); ?></button>
                            </form>
                        </div>
                        <hr>
                        <div class="step-2">
                            <h5 class="text-muted mb-3"><?php echo e(installer_trans('2 - Follow this steps')); ?></h5>
                            <img src="<?php echo e(asset('assets/vendor/install/img/database-steps.png')); ?>" width="500">
                            <div class="alert alert-warning mb-0 mt-3">
                                <p class="mb-0">
                                    <i class="fab fa-youtube me-2"></i>
                                    <span><?php echo e(installer_trans('Check this video to know how you can import the database')); ?>

                                        :
                                    </span>
                                    <br>
                                    <a href="https://www.youtube.com/watch?v=jW5lrS6EUPM&ab_channel=HostGator"
                                        target="_blank">https://www.youtube.com/watch?v=jW5lrS6EUPM&ab_channel=HostGator</a>
                                </p>
                            </div>
                        </div>
                        <hr>
                        <div class="step-3">
                            <h5 class="text-muted mb-3">
                                <?php echo e(installer_trans('3 - After importing the database, click Skip to the next step')); ?></h5>
                            <form action="<?php echo e(route('install.database.import.skip')); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <button class="btn btn-primary btn-md"><?php echo e(installer_trans('Skip to next step')); ?><i
                                        class="fas fa-arrow-right ms-2"></i></button>
                            </form>
                            <div class="alert alert-primary mt-3 mb-0">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo e(installer_trans('Make sure you import the database before clicking skip to next step')); ?>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('vironeer::layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\vironeer\Installer\resources\views\database\import.blade.php ENDPATH**/ ?>