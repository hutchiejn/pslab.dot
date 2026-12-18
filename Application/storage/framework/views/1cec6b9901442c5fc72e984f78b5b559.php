<?php $__env->startSection('title', admin_lang('Edit Public Bot')); ?>

<?php $__env->startSection('content'); ?>
    <div class="mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?php echo e(route('admin.dashboard')); ?>"><?php echo e(admin_lang('Dashboard')); ?></a></li>
                <li class="breadcrumb-item"><a href="<?php echo e(route('admin.trading-bots.public')); ?>"><?php echo e(admin_lang('Public Marketplace')); ?></a></li>
                <li class="breadcrumb-item active"><?php echo e($bot->name); ?></li>
            </ol>
        </nav>
    </div>

    <form action="<?php echo e(route('admin.trading-bots.public.update', $bot, false)); ?>" method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card custom-card">
                    <div class="card-header">
                        <h5 class="card-title mb-0"><?php echo e(admin_lang('Marketplace Details')); ?></h5>
                    </div>
                    <div class="card-body">
                        <?php if($errors->any()): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <li><?php echo e($error); ?></li>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="is_public" value="1" class="form-check-input" id="isPublic" <?php echo e(old('is_public', $bot->is_public) ? 'checked' : ''); ?>>
                            <label for="isPublic" class="form-check-label"><?php echo e(admin_lang('List this parent bot publicly')); ?></label>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Public Title')); ?></label>
                            <input type="text" name="public_title" class="form-control" value="<?php echo e(old('public_title', $bot->public_title ?: $bot->name)); ?>" maxlength="160">
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Public Slug')); ?></label>
                            <input type="text" name="public_slug" class="form-control" value="<?php echo e(old('public_slug', $bot->public_slug)); ?>" placeholder="<?php echo e(admin_lang('Auto-generated if blank')); ?>" maxlength="180">
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Public Short Description')); ?></label>
                            <textarea
                                name="public_short_description"
                                rows="3"
                                class="form-control"
                                maxlength="200"
                                placeholder="<?php echo e(admin_lang('Recommended: 50-160 characters for search and social previews')); ?>"><?php echo e(old('public_short_description', $bot->public_short_description)); ?></textarea>
                            <small class="text-muted">
                                <?php echo e(admin_lang('Used for Marketplace cards, meta description, Open Graph and Twitter previews. The full Public Description is used as a fallback.')); ?>

                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('SEO Keywords')); ?></label>
                            <input
                                type="text"
                                name="public_seo_keywords"
                                class="form-control"
                                value="<?php echo e(old('public_seo_keywords', $bot->public_seo_keywords)); ?>"
                                maxlength="500"
                                placeholder="<?php echo e(admin_lang('e.g. BTC trading bot, automated trading, copy trading')); ?>">
                            <small class="text-muted">
                                <?php echo e(admin_lang('Optional comma-separated phrases for the site keywords meta tag. Major search engines may ignore meta-keywords, so title, description and structured data remain the primary SEO signals.')); ?>

                            </small>
                        </div>

                        <div class="ckeditor-lg mb-4">
                            <label class="form-label"><?php echo e(admin_lang('Public Description')); ?></label>
                            <textarea name="public_description" rows="10" class="form-control ckeditor"><?php echo e(old('public_description', $bot->public_description ?: $bot->description)); ?></textarea>
                        </div>

                        <div class="card mb-4">
                            <div class="card-header">
                                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-sm-between align-items-sm-center">
                                    <h5 class="mb-0"><?php echo e(admin_lang('Features')); ?></h5>
                                    <button type="button" id="addScriptCustomFeature" class="btn btn-dark">
                                        <i class="fa fa-plus me-2"></i><?php echo e(admin_lang('Add feature')); ?>

                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div id="scriptFeaturesError" class="alert alert-danger d-none mb-2"></div>
                                <div id="scriptFeaturesWrap"
                                     class="d-grid gap-2"
                                     data-old='<?php echo json_encode(old("features", $bot->public_features ?? []), 512) ?>'></div>

                                <template id="scriptFeatureRowTemplate">
                                    <div class="feature-row">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="flex-grow-1 position-relative">
                                                <input type="text"
                                                       name="features[]"
                                                       class="form-control script-feature-name"
                                                       placeholder="<?php echo e(admin_lang('Feature name')); ?>"
                                                       autocomplete="off">
                                            </div>
                                            <button type="button"
                                                    class="btn btn-danger btn-sm feature-remove"
                                                    aria-label="<?php echo e(admin_lang('Remove feature')); ?>"
                                                    title="<?php echo e(admin_lang('Remove')); ?>">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        
                        <?php
                            $publicAccessPlanIds = collect(
                                old('public_access_plan_ids', $bot->getPublicAccessPlanIds())
                            )
                                ->map(fn ($id) => (int) $id)
                                ->values()
                                ->all();

                            $publicAccessScope = old(
                                'public_access_scope',
                                $bot->isPublicAccessAvailableToAllPlans() ? 'all' : 'selected'
                            );
                        ?>

                        <div class="mb-4 border rounded p-3">
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                                <div>
                                    <label class="form-label fw-semibold mb-1">
                                        <?php echo e(admin_lang('Plan Access')); ?>

                                    </label>
                                    <p class="text-muted small mb-0">
                                        <?php echo e(admin_lang('Selected-plan Marketplace bots are visible and copyable only to users with an active selected plan.')); ?>

                                    </p>
                                </div>
                            </div>

                            <div class="form-check mb-2">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="public_access_scope"
                                    id="publicAccessAllPlans"
                                    value="all"
                                    <?php if($publicAccessScope === 'all'): echo 'checked'; endif; ?>>
                                <label class="form-check-label" for="publicAccessAllPlans">
                                    <strong><?php echo e(admin_lang('All Plans')); ?></strong>
                                    <span class="text-muted small d-block">
                                        <?php echo e(admin_lang('Every active subscription plan can view and copy this bot.')); ?>

                                    </span>
                                </label>
                            </div>

                            <div class="form-check mb-3">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="public_access_scope"
                                    id="publicAccessSelectedPlans"
                                    value="selected"
                                    <?php if($publicAccessScope === 'selected'): echo 'checked'; endif; ?>>
                                <label class="form-check-label" for="publicAccessSelectedPlans">
                                    <strong><?php echo e(admin_lang('Selected Plans Only')); ?></strong>
                                    <span class="text-muted small d-block">
                                        <?php echo e(admin_lang('Only the checked active plans below can view and copy this bot.')); ?>

                                    </span>
                                </label>
                            </div>

                            <div class="row g-2">
                                <?php $__empty_1 = true; $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="col-md-6">
                                        <label class="border rounded p-2 d-flex align-items-start gap-2 w-100 h-100">
                                            <input
                                                type="checkbox"
                                                class="form-check-input mt-1"
                                                name="public_access_plan_ids[]"
                                                value="<?php echo e($plan->id); ?>"
                                                <?php if(in_array((int) $plan->id, $publicAccessPlanIds, true)): echo 'checked'; endif; ?>>

                                            <span>
                                                <strong class="d-block"><?php echo e($plan->name); ?></strong>
                                                <small class="text-muted">
                                                    <?php echo e($plan->interval_label); ?>

                                                    &middot;
                                                    <?php echo e($plan->isFree() ? admin_lang('Free') : number_format((float) $plan->price, 2)); ?>

                                                </small>
                                            </span>
                                        </label>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <div class="col-12">
                                        <div class="alert alert-warning mb-0">
                                            <?php echo e(admin_lang('No subscription plans are currently configured.')); ?>

                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php $__errorArgs = ['public_access_plan_ids'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                <div class="text-danger small mt-2"><?php echo e($message); ?></div>
                            <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div id="upload-files-box" class="mb-4">
                            <label class="form-label"><?php echo e(admin_lang('Files')); ?></label>
                            <div class="uploaded-files mb-3">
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
                                            <h6 class="uploaded-file-name"><span class="success-mark"><i class="far fa-check-circle"></i></span><?php echo e($uploadedFile->getShortName()); ?>

                                                <small class="ms-1">(<?php echo e($uploadedFile->getSize()); ?>)</small>
                                            </h6>
                                            <p class="uploaded-file-time"><?php echo e($uploadedFile->created_at->diffforhumans()); ?></p>
                                        </div>
                                        <button type="button" class="uploaded-file-remove" data-id="<?php echo e($uploadedFile->id); ?>"
                                            data-delete-link="<?php echo e(route('admin.scripts.files.delete', [$uploadedFile->category_id, $uploadedFile->id])); ?>">
                                            <i class="fa fa-trash-alt"></i>
                                        </button>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>

                            <?php if($categoryId): ?>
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
                                                                        <div class="dz-success-mark"><span><i class="far fa-check-circle"></i></span></div>
                                                                        <div class="dz-error-mark"><span><i class="far fa-times-circle"></i></span></div>
                                                                        <span data-dz-name></span>
                                                                        <div class="dz-size ms-1"></div>
                                                                    </div>
                                                                    <div class="dz-upload-percentage"></div>
                                                                </div>
                                                                <a class="dz-remove" data-dz-remove><i class="fas fa-times fa-lg"></i></a>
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
                                                <div class="dropzone-drag-icon"><i class="fas fa-plus fa-lg"></i></div>
                                                <div>
                                                    <h6 class="dropzone-drag-title"><?php echo e(admin_lang('Drop files here to upload')); ?></h6>
                                                    <p class="text-muted mb-0 small"><?php echo e(admin_lang('Drag and drop or click here to upload. JPG or PNG images use the same upload flow as scripts.')); ?></p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label class="form-label"><?php echo e(admin_lang('Preview Image')); ?></label>
                            <select name="preview_image" class="form-select item-files-select">
                                <option value=""><?php echo e(admin_lang('Choose')); ?></option>
                                <?php if($bot->preview_image): ?>
                                    <option value="current" selected><?php echo e(admin_lang('Current File')); ?> (<?php echo e(basename($bot->preview_image)); ?>)</option>
                                <?php endif; ?>
                                <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($uploadedFile->id); ?>" <?php if(old('preview_image') == $uploadedFile->id): echo 'selected'; endif; ?>>
                                        <?php echo e($uploadedFile->getShortName()); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <?php if($bot->getPreviewImageUrl()): ?>
                                <div class="mt-2">
                                    <img src="<?php echo e($bot->getPreviewImageUrl()); ?>" alt="<?php echo e($bot->public_title ?: $bot->name); ?>" class="img-thumbnail" style="max-height: 180px;">
                                    <div class="form-check mt-2">
                                        <input type="checkbox" name="remove_preview_image" value="1" class="form-check-input" id="removePreviewImage">
                                        <label for="removePreviewImage" class="form-check-label"><?php echo e(admin_lang('Remove preview image')); ?></label>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-0">
                            <label class="form-label"><?php echo e(admin_lang('Screenshots')); ?></label>
                            <select name="screenshots[]" class="form-select item-files-select" multiple>
                                <?php if($bot->hasScreenshots()): ?>
                                    <?php $__currentLoopData = $bot->screenshots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option value="current_<?php echo e($index); ?>" selected><?php echo e(admin_lang('Current Screenshot')); ?> <?php echo e($index + 1); ?> (<?php echo e(basename($screenshot)); ?>)</option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                <?php endif; ?>
                                <?php $__currentLoopData = $uploadedFiles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $uploadedFile): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($uploadedFile->id); ?>" <?php if(old('screenshots') ? in_array($uploadedFile->id, old('screenshots')) : false): echo 'selected'; endif; ?>>
                                        <?php echo e($uploadedFile->getShortName()); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <?php if($bot->hasScreenshots()): ?>
                                <div class="row g-2 mt-2">
                                    <?php $__currentLoopData = $bot->getScreenshotUrls(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $screenshot): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <div class="col-6 col-md-4">
                                            <img src="<?php echo e($screenshot); ?>" alt="<?php echo e(admin_lang('Bot screenshot')); ?>" class="img-thumbnail" style="height: 110px; width: 100%; object-fit: cover;">
                                        </div>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                                <div class="form-check mt-2">
                                    <input type="checkbox" name="remove_screenshots" value="1" class="form-check-input" id="removeScreenshots">
                                    <label for="removeScreenshots" class="form-check-label"><?php echo e(admin_lang('Remove existing screenshots')); ?></label>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card custom-card">
                    <div class="card-header">
                        <h5 class="card-title mb-0"><?php echo e(admin_lang('Source Bot')); ?></h5>
                    </div>
                    <div class="card-body">
                        <p class="mb-1"><strong><?php echo e($bot->name); ?></strong></p>
                        <p class="text-muted small mb-3"><?php echo e($bot->symbol); ?> &middot; <?php echo e(ucfirst($bot->bot_type)); ?></p>
                        <p class="mb-1"><?php echo e(admin_lang('Owner')); ?>: <?php echo e($bot->user?->email ?: '-'); ?></p>
                        <p class="mb-1"><?php echo e(admin_lang('Exchange')); ?>: <?php echo e($bot->exchangeApiKey?->exchange?->displayLabel() ?: '-'); ?></p>
                        <p class="mb-0"><?php echo e(admin_lang('Status')); ?>: <?php echo e($bot->status ? admin_lang('Enabled') : admin_lang('Disabled')); ?></p>
                    </div>
                </div>

                <div class="mt-3 d-flex gap-2">
                    <button class="btn btn-primary"><?php echo e(admin_lang('Save')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.public')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Cancel')); ?></a>
                </div>
            </div>
        </div>
    </form>

    <div class="row g-4 mt-1">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('TradingView Historical Performance')); ?></h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        <?php echo e(admin_lang('Upload the TradingView Strategy Tester workbook for this bot. The importer reads the "List of trades" sheet, pairs Entry/Exit rows by Trade #, and uses the data only as historical public performance. Uploading another workbook replaces the previous TradingView history.')); ?>

                    </p>

                    <?php $__errorArgs = ['tradingview_history'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                        <div class="alert alert-danger"><?php echo e($message); ?></div>
                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>

                    <form
                        action="<?php echo e(route('admin.trading-bots.public.tradingview-history.import', $bot)); ?>"
                        method="POST"
                        enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>

                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('TradingView workbook')); ?></label>
                            <input
                                type="file"
                                name="tradingview_history"
                                class="form-control"
                                accept=".xlsx,.xls,.csv"
                                required>
                            <div class="form-text">
                                <?php echo e(admin_lang('Accepted: XLSX, XLS, CSV. Maximum 15 MB. The workbook symbol must match the bot symbol. Trades at or after the first real Tradeless position are excluded automatically. Historical money values are recalculated using the parent bot original margin and leverage, not the workbook account size.')); ?>

                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-file-import me-1"></i>
                            <?php echo e(($tradingViewHistory['count'] ?? 0) > 0
                                ? admin_lang('Replace TradingView History')
                                : admin_lang('Import TradingView History')); ?>

                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Imported History')); ?></h5>
                </div>
                <div class="card-body">
                    <?php if(($tradingViewHistory['count'] ?? 0) > 0): ?>
                        <p class="mb-1">
                            <strong><?php echo e(admin_lang('Trades')); ?>:</strong>
                            <?php echo e($tradingViewHistory['count']); ?>

                        </p>
                        <p class="mb-1">
                            <strong><?php echo e(admin_lang('Range')); ?>:</strong><br>
                            <?php echo e($tradingViewHistory['first_exit_at']?->format('M d, Y H:i') ?: '-'); ?>

                            &rarr;
                            <?php echo e($tradingViewHistory['last_exit_at']?->format('M d, Y H:i') ?: '-'); ?>

                        </p>
                        <p class="mb-1">
                            <strong><?php echo e(admin_lang('Source symbol')); ?>:</strong>
                            <?php echo e($tradingViewHistory['source_symbol'] ?: '-'); ?>

                        </p>
                        <p class="mb-1 text-break">
                            <strong><?php echo e(admin_lang('File')); ?>:</strong>
                            <?php echo e($tradingViewHistory['source_file_name'] ?: '-'); ?>

                        </p>
                        <p class="text-muted small mb-3 text-break">
                            SHA-256:
                            <?php echo e($tradingViewHistory['source_file_hash']
                                ? substr($tradingViewHistory['source_file_hash'], 0, 16) . '...'
                                : '-'); ?>

                        </p>

                        <form
                            action="<?php echo e(route('admin.trading-bots.public.tradingview-history.clear', $bot)); ?>"
                            method="POST"
                            onsubmit="return confirm('<?php echo e(admin_lang('Clear imported TradingView history and its synthetic copiers? Real Tradeless positions will not be deleted.')); ?>');">
                            <?php echo csrf_field(); ?>
                            <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="fas fa-trash-alt me-1"></i>
                                <?php echo e(admin_lang('Clear Imported History')); ?>

                            </button>
                        </form>
                    <?php else: ?>
                        <p class="text-muted mb-0">
                            <?php echo e(admin_lang('No TradingView historical trades imported yet.')); ?>

                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mt-1">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="card-title mb-0"><?php echo e(admin_lang('Synthetic Marketplace Copiers')); ?></h5>
                    <button
                        type="button"
                        class="btn btn-outline-primary btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#randomSyntheticCopiersModal"
                        <?php if($syntheticCopierAvailableStartCount < 1 || $syntheticCopierExchanges->isEmpty()): echo 'disabled'; endif; ?>>
                        <i class="fas fa-users me-1"></i>
                        <?php echo e(admin_lang('Generate Random Copiers')); ?>

                    </button>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        <?php echo e(admin_lang('Add a Marketplace-only copier profile. It never creates a child bot or places orders. The copying date comes from the selected TradingView entry, and PNL is recalculated only from that trade onward using this margin and leverage.')); ?>

                    </p>

                    <?php if($syntheticCopierStartTrades->isEmpty()): ?>
                        <div class="alert alert-warning mb-0">
                            <?php echo e(admin_lang('Import TradingView history before adding synthetic copiers.')); ?>

                        </div>
                    <?php elseif($syntheticCopierExchanges->isEmpty()): ?>
                        <div class="alert alert-warning mb-0">
                            <?php echo e(admin_lang('No visible exchange is available for a synthetic copier.')); ?>

                        </div>
                    <?php else: ?>
                        <form
                            action="<?php echo e(route('admin.trading-bots.public.synthetic-copiers.store', $bot)); ?>"
                            method="POST">
                            <?php echo csrf_field(); ?>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="syntheticCopierFirstName" class="form-label"><?php echo e(admin_lang('First Name')); ?></label>
                                    <input
                                        id="syntheticCopierFirstName"
                                        type="text"
                                        name="first_name"
                                        class="form-control <?php $__errorArgs = ['first_name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                        value="<?php echo e(old('first_name')); ?>"
                                        maxlength="100"
                                        required>
                                    <?php $__errorArgs = ['first_name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                        <div class="invalid-feedback"><?php echo e($message); ?></div>
                                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                </div>

                                <div class="col-md-6">
                                    <label for="syntheticCopierEmail" class="form-label"><?php echo e(admin_lang('Email')); ?></label>
                                    <input
                                        id="syntheticCopierEmail"
                                        type="email"
                                        name="email"
                                        class="form-control <?php $__errorArgs = ['email'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                        value="<?php echo e(old('email')); ?>"
                                        placeholder="copier@example.com"
                                        maxlength="255"
                                        required>
                                    <?php $__errorArgs = ['email'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                        <div class="invalid-feedback"><?php echo e($message); ?></div>
                                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                </div>

                                <div class="col-md-6">
                                    <label for="syntheticCopierExchange" class="form-label"><?php echo e(admin_lang('Exchange')); ?></label>
                                    <select
                                        id="syntheticCopierExchange"
                                        name="exchange_id"
                                        class="form-select <?php $__errorArgs = ['exchange_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                        required>
                                        <?php $__currentLoopData = $syntheticCopierExchanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $exchange): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option
                                                value="<?php echo e($exchange->id); ?>"
                                                <?php if((int) old('exchange_id', $bot->exchangeApiKey?->exchange_id) === (int) $exchange->id): echo 'selected'; endif; ?>>
                                                <?php echo e($exchange->displayLabel()); ?>

                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                    <?php $__errorArgs = ['exchange_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                        <div class="invalid-feedback"><?php echo e($message); ?></div>
                                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                </div>

                                <div class="col-md-3">
                                    <label for="syntheticCopierMargin" class="form-label"><?php echo e(admin_lang('Initial Margin')); ?></label>
                                    <div class="input-group">
                                        <input
                                            id="syntheticCopierMargin"
                                            type="number"
                                            name="initial_margin"
                                            class="form-control <?php $__errorArgs = ['initial_margin'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                            value="<?php echo e(old('initial_margin', number_format((float) $bot->order_size / max(1, (int) $bot->leverage), 2, '.', ''))); ?>"
                                            min="0.01"
                                            step="0.01"
                                            required>
                                        <span class="input-group-text">USDT</span>
                                        <?php $__errorArgs = ['initial_margin'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                            <div class="invalid-feedback"><?php echo e($message); ?></div>
                                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label for="syntheticCopierLeverage" class="form-label"><?php echo e(admin_lang('Leverage')); ?></label>
                                    <div class="input-group">
                                        <input
                                            id="syntheticCopierLeverage"
                                            type="number"
                                            name="leverage"
                                            class="form-control <?php $__errorArgs = ['leverage'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                            value="<?php echo e(old('leverage', max(1, (int) $bot->leverage))); ?>"
                                            min="1"
                                            max="125"
                                            required>
                                        <span class="input-group-text">x</span>
                                        <?php $__errorArgs = ['leverage'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                            <div class="invalid-feedback"><?php echo e($message); ?></div>
                                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label for="syntheticCopierStartTrade" class="form-label"><?php echo e(admin_lang('Start Copying At TradingView Trade')); ?></label>
                                    <select
                                        id="syntheticCopierStartTrade"
                                        name="start_source_trade_number"
                                        class="form-select <?php $__errorArgs = ['start_source_trade_number'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                                        required>
                                        <option value=""><?php echo e(admin_lang('Select a distinct start trade')); ?></option>
                                        <?php $__currentLoopData = $syntheticCopierStartTrades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $trade): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option
                                                value="<?php echo e($trade['source_trade_number']); ?>"
                                                <?php if((string) old('start_source_trade_number') === (string) $trade['source_trade_number']): echo 'selected'; endif; ?>>
                                                <?php echo e(admin_lang('Trade')); ?> #<?php echo e($trade['source_trade_number']); ?>

                                                &mdash; <?php echo e($trade['entry_at']?->format('M d, Y H:i') ?: '-'); ?>

                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                    <div class="form-text">
                                        <?php echo e(admin_lang('A copied trade is included only when its entry is at or after this selected entry. Start dates cannot be shared by two synthetic copiers.')); ?>

                                    </div>
                                    <?php $__errorArgs = ['start_source_trade_number'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                                        <div class="invalid-feedback"><?php echo e($message); ?></div>
                                    <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary mt-3">
                                <i class="fas fa-user-plus me-1"></i>
                                <?php echo e(admin_lang('Add Synthetic Copier')); ?>

                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <?php echo e(admin_lang('Configured Copiers')); ?>

                        <span class="badge bg-primary ms-1"><?php echo e($syntheticCopiers->count()); ?></span>
                    </h5>
                </div>
                <div class="card-body">
                    <?php $__empty_1 = true; $__currentLoopData = $syntheticCopiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php ($copier = $row['model']); ?>
                        <div class="border rounded p-3 <?php echo e(!$loop->last ? 'mb-3' : ''); ?>">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <strong><?php echo e($copier->first_name); ?></strong>
                                    <small class="text-muted d-block"><?php echo e($copier->email); ?></small>
                                </div>
                                <form
                                    action="<?php echo e(route('admin.trading-bots.public.synthetic-copiers.destroy', [$bot, $copier])); ?>"
                                    method="POST"
                                    onsubmit="return confirm('<?php echo e(admin_lang('Remove this synthetic Marketplace copier?')); ?>');">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="<?php echo e(admin_lang('Remove synthetic copier')); ?>">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </div>
                            <div class="small mt-2">
                                <span class="d-block"><?php echo e($row['exchange_label']); ?></span>
                                <span class="d-block">
                                    <?php echo e(number_format((float) $copier->initial_margin, 2)); ?> USDT
                                    &middot; <?php echo e($copier->leverage); ?>x
                                </span>
                                <span class="d-block">
                                    <?php echo e(admin_lang('Since')); ?> <?php echo e($copier->started_at?->format('M d, Y H:i') ?: '-'); ?>

                                </span>
                                <strong class="d-block mt-1 <?php echo e($row['total_copied_pnl'] >= 0 ? 'text-success' : 'text-danger'); ?>">
                                    <?php echo e($row['total_copied_pnl'] > 0 ? '+' : ''); ?><?php echo e(number_format((float) $row['total_copied_pnl'], 2)); ?> USDT PNL
                                </strong>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <p class="text-muted mb-0"><?php echo e(admin_lang('No synthetic copiers configured.')); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="randomSyntheticCopiersModal"
        tabindex="-1"
        aria-labelledby="randomSyntheticCopiersModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form
                    action="<?php echo e(route('admin.trading-bots.public.synthetic-copiers.random', $bot)); ?>"
                    method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="randomSyntheticCopiersModalLabel">
                            <?php echo e(admin_lang('Generate Random Synthetic Copiers')); ?>

                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo e(admin_lang('Close')); ?>"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">
                            <?php echo e(admin_lang('Creates sample Marketplace-only copier profiles with random names, branded email providers, visible exchanges, margins, leverage, and unused TradingView start dates. It never creates child bots or places orders.')); ?>

                        </p>

                        <label for="randomSyntheticCopierCount" class="form-label">
                            <?php echo e(admin_lang('Number of Copiers')); ?>

                        </label>
                        <input
                            id="randomSyntheticCopierCount"
                            type="number"
                            name="copier_count"
                            class="form-control <?php $__errorArgs = ['copier_count'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>"
                            value="<?php echo e(old('copier_count', min(50, max(1, $syntheticCopierAvailableStartCount)))); ?>"
                            min="1"
                            max="<?php echo e(min(250, max(1, $syntheticCopierAvailableStartCount))); ?>"
                            required>
                        <?php $__errorArgs = ['copier_count'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                            <div class="invalid-feedback"><?php echo e($message); ?></div>
                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        <div class="form-text">
                            <?php echo e(admin_lang('Unused distinct TradingView start dates available:')); ?>

                            <strong><?php echo e($syntheticCopierAvailableStartCount); ?></strong>
                        </div>

                        <label for="randomSyntheticCopierStartYear" class="form-label mt-3">
                            <?php echo e(admin_lang('Start Year (Optional)')); ?>

                        </label>
                        <select
                            id="randomSyntheticCopierStartYear"
                            name="start_year"
                            class="form-select <?php $__errorArgs = ['start_year'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>">
                            <option value=""><?php echo e(admin_lang('Random across all available years')); ?></option>
                            <?php $__currentLoopData = $syntheticCopierAvailableStartYearCounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $year => $availableCount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($year); ?>" <?php if((string) old('start_year') === (string) $year): echo 'selected'; endif; ?>>
                                    <?php echo e($year); ?> (<?php echo e($availableCount); ?> <?php echo e(admin_lang('available')); ?>)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <?php $__errorArgs = ['start_year'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
                            <div class="invalid-feedback"><?php echo e($message); ?></div>
                        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        <div class="form-text">
                            <?php echo e(admin_lang('Choose a year to use only its imported TradingView start dates, or leave blank to randomize across all available years.')); ?>

                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <?php echo e(admin_lang('Cancel')); ?>

                        </button>
                        <button
                            type="submit"
                            class="btn btn-primary"
                            <?php if($syntheticCopierAvailableStartCount < 1 || $syntheticCopierExchanges->isEmpty()): echo 'disabled'; endif; ?>>
                            <i class="fas fa-users me-1"></i>
                            <?php echo e(admin_lang('Generate Copiers')); ?>

                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    
    <?php echo $__env->make('admin.bots.partials.tradingview-import-performance', [
        'tradingViewPerformance' => $tradingViewPerformance,
    ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php if($categoryId): ?>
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
            <script src="<?php echo e(asset('assets/vendor/admin/js/script.js')); ?>"></script>
        <?php $__env->stopPush(); ?>
    <?php endif; ?>
    <?php echo $__env->make('admin.partials.ckeditor', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php if($errors->has('copier_count')): ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modalElement = document.getElementById('randomSyntheticCopiersModal');

                if (modalElement && window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
                }
            });
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\public-edit.blade.php ENDPATH**/ ?>