<div id="upload-files-box" class="card mb-4">
    <div class="card-header py-3 px-4">
        <h5 class="mb-0"><?php echo e(admin_lang('Files')); ?></h5>
    </div>
    <div class="card-body p-4">
        <div class="uploaded-files">
            <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="uploaded-file uploaded-file-<?php echo e($uploadedFile->id); ?>">
                    <div class="uploaded-file-icon">
                        <?php if($uploadedFile->isImage()): ?>
                            <img src="<?php echo e($uploadedFile->getFileLink()); ?>" alt="<?php echo e($uploadedFile->name); ?>" />
                        <?php else: ?>
                            <span class="vi vi-file" data-type="<?php echo e($uploadedFile->extension); ?>"></span>
                        <?php endif; ?>
                    </div>
                    <div class="uploaded-file-info">
                        <h6 class="uploaded-file-name"><span class="success-mark"><i
                                    class="far fa-check-circle"></i></span><?php echo e($uploadedFile->getShortName()); ?>

                            <small class="ms-1">(<?php echo e($uploadedFile->getSize()); ?>)</small>
                        </h6>
                        <p class="uploaded-file-time"><?php echo e($uploadedFile->created_at->diffforhumans()); ?></p>
                    </div>
                    <button class="uploaded-file-remove" data-id="<?php echo e($uploadedFile->id); ?>"
                        data-delete-link="<?php echo e(route('admin.scripts.files.delete', [$uploadedFile->category->id, $uploadedFile->id])); ?>">
                        <i class="fa fa-trash-alt"></i>
                    </button>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
        <div id="dropzone-wrapper" class="dropzone-container">
            <div class="dropzone-box">
                <div class="dropzone-box-cont">
                    <div class="dropzone-files">
                        <div class="dropzone-files-container">
                            <div id="dropzone" class="dropzone"></div>
                        </div>
                        <div id="upload-previews">
                            <div class="dz-preview dz-file-preview">
                                <div class="dz-fileicon">
                                    <img data-dz-thumbnail />
                                    <span class="vi vi-file" data-dz-extension></span>
                                </div>
                                <div class="dz-preview-content">
                                    <div class="dz-details">
                                        <div class="dz-details-info">
                                            <div class="dz-filename">
                                                <div class="dz-success-mark">
                                                    <span><i class="far fa-check-circle"></i></span>
                                                </div>
                                                <div class="dz-error-mark">
                                                    <span><i class="far fa-times-circle"></i></span>
                                                </div>
                                                <span data-dz-name></span>
                                                <div class="dz-size ms-1"></div>
                                            </div>
                                            <div class="dz-upload-percentage"></div>
                                        </div>
                                        <a class="dz-remove" data-dz-remove>
                                            <i class="fas fa-times fa-lg"></i>
                                        </a>
                                    </div>
                                    <div class="dz-progress">
                                        <span class="dz-upload" data-dz-uploadprogress></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="dropzone-wrapper">
                <div class="dropzone-drag" data-dz-click>
                    <div class="dropzone-drag-inner">
                        <div class="dropzone-drag-icon">
                            <i class="fas fa-plus fa-lg"></i>
                        </div>
                        <div>
                            <h6 class="dropzone-drag-title">
                                <?php echo e(admin_lang('Drop files here to upload')); ?></h6>
                            <p class="text-muted mb-0 small">
                                <?php echo e(admin_lang('Drag and drop or click here to upload. All file types are allowed, with no maximum size.')); ?>

                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-3 mb-2">
            <div class="col-12">
                <label class="form-label"><?php echo e(admin_lang('Thumbnail')); ?> <span
                            class="red">*</span></label>
                <select name="thumbnail" class="form-select item-files-select">
                    <option value="" disabled <?php if(!isset($script) || !$script->thumbnail): ?> selected <?php endif; ?>>Choose</option>
                    <?php if(isset($script) && $script->thumbnail): ?>
                        <option value="current" selected><?php echo e(admin_lang('Current File')); ?> (<?php echo e(basename($script->thumbnail)); ?>)</option>
                    <?php endif; ?>
                    <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($uploadedFile->id); ?>" <?php if(old('thumbnail') == $uploadedFile->id): echo 'selected'; endif; ?>>
                            <?php echo e($uploadedFile->getShortName()); ?>

                        </option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
                <div class="form-text">
                    <?php echo e(admin_lang('Thumbnail (.JPG or .PNG)')); ?>

                    <?php if(isset($script) && $script->thumbnail): ?>
                        <br><small class="text-muted"><?php echo e(admin_lang('Leave as "Current File" to keep existing thumbnail, or select a new file to replace it')); ?></small>
                    <?php endif; ?>
                </div>
            </div>


                <div class="col-12">
                    <label class="form-label"><?php echo e(admin_lang('Preview Image')); ?> <span
                            class="red">*</span></label>
                    <select name="preview_image" class="form-select item-files-select">
                        <option value="" disabled <?php if(!isset($script) || !$script->preview_image): ?> selected <?php endif; ?>>Choose</option>
                        <?php if(isset($script) && $script->preview_image): ?>
                            <option value="current" selected><?php echo e(admin_lang('Current File')); ?> (<?php echo e(basename($script->preview_image)); ?>)</option>
                        <?php endif; ?>
                        <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($uploadedFile->id); ?>" <?php if(old('preview_image') == $uploadedFile->id): echo 'selected'; endif; ?>>
                                <?php echo e($uploadedFile->getShortName()); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div class="form-text">
                        <?php echo e(admin_lang('Preview image (.JPG or .PNG)')); ?>

                        <?php if(isset($script) && $script->preview_image): ?>
                            <br><small class="text-muted"><?php echo e(admin_lang('Leave as "Current File" to keep existing preview image, or select a new file to replace it')); ?></small>
                        <?php endif; ?>
                    </div>
                </div>



                <div class="col-12">
                    <label class="form-label"><?php echo e(admin_lang('Screenshots (Optional)')); ?></label>
                    <select name="screenshots[]" class="form-select item-files-select" multiple>
                        <?php if(isset($script) && $script->screenshots): ?>
                            <?php $__currentLoopData = $script->screenshots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="current_<?php echo e($index); ?>" selected><?php echo e(admin_lang('Current Screenshot')); ?> <?php echo e($index + 1); ?> (<?php echo e(basename($screenshot)); ?>)</option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php endif; ?>
                        <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($uploadedFile->id); ?>" <?php if(old('screenshots') ? in_array($uploadedFile->id, old('screenshots')) : false): echo 'selected'; endif; ?>>
                                <?php echo e($uploadedFile->getShortName()); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div class="form-text">
                        <?php echo e(admin_lang('Item screenshots images (.JPG or .PNG)')); ?>

                        <?php if(isset($script) && $script->screenshots): ?>
                            <br><small class="text-muted"><?php echo e(admin_lang('Current screenshots are pre-selected. You can keep them, remove them, or add new ones')); ?></small>
                        <?php endif; ?>
                    </div>
                </div>


        </div>
    </div>
</div>
<?php $__env->startPush('top_scripts'); ?>
    <?php echo $__env->make('admin.partials.dropzone-options', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <script>
        "use strict";
        const uploadConfig = <?php echo json_encode([
            'upload_url' => route('admin.scripts.upload', $categoryId),
            'load_files_route' => route('admin.scripts.files.load', $categoryId),
            'translates' => [
                'format_bytes' => [admin_lang('B'), admin_lang('KB'), admin_lang('MB'), admin_lang('GB'), admin_lang('TB')],
                'errors' => [
                    'file_duplicate' => admin_lang('You cannot attach the same file twice'),
                    'file_empty' => admin_lang('Empty files cannot be uploaded'),
                ],
            ],
        ]); ?>;
    </script>
<?php $__env->stopPush(); ?>
<?php $__env->startPush('styles_libs'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/vironeer/vironeer-icons.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('assets/vendor/libs/dropzone/dropzone.min.css')); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/dropzone/dropzone.min.js')); ?>"></script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\scripts\includes\files-box.blade.php ENDPATH**/ ?>