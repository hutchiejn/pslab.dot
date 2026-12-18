<?php $__env->startSection('title', admin_lang('Application Logs')); ?>
<?php $__env->startSection('container', 'container-fluid'); ?>

<?php
    $selectedMetadata = collect($files)->firstWhere('name', $selectedFile);
    $formatBytes = static function (int $bytes): string {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    };
?>

<?php $__env->startSection('content'); ?>
    <div class="log-viewer">
        <section class="log-viewer__masthead" aria-labelledby="log-viewer-title">
            <div>
                <p class="log-viewer__kicker"><?php echo e(admin_lang('Production diagnostics')); ?></p>
                <h1 id="log-viewer-title"><?php echo e(admin_lang('Application Logs')); ?></h1>
                <p><?php echo e(admin_lang('Inspect Laravel and worker logs without enabling application debug mode.')); ?></p>
            </div>
            <?php if($selectedFile): ?>
                <div class="log-viewer__actions">
                    <a class="btn btn-outline-secondary"
                        href="<?php echo e(route('admin.system.logs.download', ['file' => $selectedFile])); ?>">
                        <i class="fas fa-download me-2" aria-hidden="true"></i><?php echo e(admin_lang('Download')); ?>

                    </a>
                    <form method="POST" action="<?php echo e(route('admin.system.logs.clear')); ?>" data-clear-log
                        data-confirm-message="<?php echo e(admin_lang('Clear this log file? This cannot be undone.')); ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="file" value="<?php echo e($selectedFile); ?>">
                        <button type="submit" class="btn btn-outline-danger">
                            <i class="fas fa-trash-alt me-2" aria-hidden="true"></i><?php echo e(admin_lang('Clear log')); ?>

                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <?php if($selectedMetadata): ?>
            <div class="log-file-strip" aria-label="<?php echo e(admin_lang('Selected log details')); ?>">
                <span><i class="far fa-file-alt" aria-hidden="true"></i><strong><?php echo e($selectedMetadata['name']); ?></strong></span>
                <span><?php echo e($formatBytes($selectedMetadata['size'])); ?></span>
                <span><?php echo e(admin_lang('Updated')); ?> <?php echo e(date('Y-m-d H:i:s', $selectedMetadata['modified_at'])); ?></span>
                <span><?php echo e(admin_lang('Newest entries first')); ?></span>
            </div>
        <?php endif; ?>

        <?php if($readError): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i><?php echo e($readError); ?>

            </div>
        <?php endif; ?>

        <form class="log-filters" method="GET" action="<?php echo e(route('admin.system.logs.index')); ?>"
            data-log-filter-form>
            <div class="log-filter log-filter--file">
                <label for="log-file"><?php echo e(admin_lang('Log file')); ?></label>
                <select id="log-file" name="file" class="form-select" data-auto-submit>
                    <?php $__empty_1 = true; $__currentLoopData = $files; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $file): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <option value="<?php echo e($file['name']); ?>" <?php if($selectedFile === $file['name']): echo 'selected'; endif; ?>>
                            <?php echo e($file['name']); ?> (<?php echo e($formatBytes($file['size'])); ?>)
                        </option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <option value=""><?php echo e(admin_lang('No log files found')); ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="log-filter log-filter--search">
                <label for="log-query"><?php echo e(admin_lang('Search message and context')); ?></label>
                <div class="log-search-control">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input id="log-query" name="q" type="search" class="form-control"
                        value="<?php echo e(request('q')); ?>" maxlength="200"
                        placeholder="<?php echo e(admin_lang('Exception, request ID, bot ID...')); ?>"
                        autocomplete="off" data-log-search>
                </div>
            </div>
            <div class="log-filter">
                <label for="log-level"><?php echo e(admin_lang('Level')); ?></label>
                <select id="log-level" name="level" class="form-select" data-auto-submit>
                    <option value=""><?php echo e(admin_lang('All levels')); ?></option>
                    <?php $__currentLoopData = $levels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $level): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($level); ?>" <?php if(request('level') === $level): echo 'selected'; endif; ?>><?php echo e($level); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div class="log-filter">
                <label for="log-environment"><?php echo e(admin_lang('Environment')); ?></label>
                <input id="log-environment" name="environment" class="form-control"
                    value="<?php echo e(request('environment')); ?>" maxlength="50" placeholder="production">
            </div>
            <div class="log-filter">
                <label for="log-from"><?php echo e(admin_lang('From')); ?></label>
                <input id="log-from" name="from" type="date" class="form-control" value="<?php echo e(request('from')); ?>">
            </div>
            <div class="log-filter">
                <label for="log-to"><?php echo e(admin_lang('To')); ?></label>
                <input id="log-to" name="to" type="date" class="form-control" value="<?php echo e(request('to')); ?>">
            </div>
            <div class="log-filter">
                <label for="log-per-page"><?php echo e(admin_lang('Results')); ?></label>
                <select id="log-per-page" name="per_page" class="form-select" data-auto-submit>
                    <?php $__currentLoopData = [25, 50, 100]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $amount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($amount); ?>" <?php if((int) request('per_page', 50) === $amount): echo 'selected'; endif; ?>><?php echo e($amount); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div class="log-filters__buttons">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter me-2" aria-hidden="true"></i><?php echo e(admin_lang('Apply')); ?>

                </button>
                <a href="<?php echo e(route('admin.system.logs.index', ['file' => $selectedFile])); ?>" class="btn btn-light">
                    <?php echo e(admin_lang('Reset')); ?>

                </a>
            </div>
        </form>

        <div class="log-results-bar">
            <div>
                <strong><?php echo e(count($entries)); ?></strong> <?php echo e(admin_lang('matching entries')); ?>

                <span><?php echo e(admin_lang('Scanned')); ?> <?php echo e($formatBytes($bytesScanned)); ?></span>
            </div>
            <?php if($scanLimitReached): ?>
                <p><i class="fas fa-info-circle" aria-hidden="true"></i>
                    <?php echo e(admin_lang('Search paused at the safe scan limit. Continue to older results to search deeper.')); ?>

                </p>
            <?php endif; ?>
        </div>

        <section class="log-stream" aria-live="polite">
            <?php $__empty_1 = true; $__currentLoopData = $entries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $messageParts = explode("\n", $entry['message'], 2);
                    $preview = $messageParts[0] !== '' ? $messageParts[0] : admin_lang('Empty log message');
                ?>
                <details class="log-entry log-entry--<?php echo e(strtolower($entry['level'])); ?>">
                    <summary>
                        <span class="log-level"><?php echo e($entry['level']); ?></span>
                        <time><?php echo e($entry['timestamp'] ?? admin_lang('No timestamp')); ?></time>
                        <span class="log-environment"><?php echo e($entry['environment']); ?></span>
                        <span class="log-preview"><?php echo e($preview); ?></span>
                        <i class="fas fa-chevron-down log-entry__chevron" aria-hidden="true"></i>
                    </summary>
                    <div class="log-entry__body">
                        <button type="button" class="log-copy" data-copy-log>
                            <i class="far fa-copy" aria-hidden="true"></i><span><?php echo e(admin_lang('Copy')); ?></span>
                        </button>
                        <pre><?php echo e($entry['message']); ?></pre>
                    </div>
                </details>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="log-empty">
                    <i class="far fa-folder-open" aria-hidden="true"></i>
                    <h2><?php echo e(admin_lang('No matching log entries')); ?></h2>
                    <p><?php echo e(admin_lang('Adjust the filters, choose another file, or continue into older results.')); ?></p>
                </div>
            <?php endif; ?>
        </section>

        <?php if($selectedFile): ?>
            <nav class="log-pagination" aria-label="<?php echo e(admin_lang('Log pagination')); ?>">
                <?php if(request()->filled('cursor')): ?>
                    <a class="btn btn-light" href="<?php echo e(route('admin.system.logs.index', array_merge(request()->except('cursor'), ['file' => $selectedFile]))); ?>">
                        <i class="fas fa-angle-double-up me-2" aria-hidden="true"></i><?php echo e(admin_lang('Back to newest')); ?>

                    </a>
                <?php endif; ?>
                <?php if($nextCursor): ?>
                    <a class="btn btn-dark" href="<?php echo e(route('admin.system.logs.index', array_merge(request()->except('cursor'), ['file' => $selectedFile, 'cursor' => $nextCursor]))); ?>">
                        <?php echo e(admin_lang('Older results')); ?><i class="fas fa-arrow-right ms-2" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        (() => {
            const form = document.querySelector('[data-log-filter-form]');
            if (!form) return;

            let searchTimer;
            const search = form.querySelector('[data-log-search]');
            search?.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(() => form.requestSubmit(), 450);
            });

            form.querySelectorAll('[data-auto-submit]').forEach((control) => {
                control.addEventListener('change', () => form.requestSubmit());
            });

            document.querySelectorAll('[data-clear-log]').forEach((clearForm) => {
                clearForm.addEventListener('submit', (event) => {
                    if (!window.confirm(clearForm.dataset.confirmMessage)) event.preventDefault();
                });
            });

            document.querySelectorAll('[data-copy-log]').forEach((button) => {
                button.addEventListener('click', async () => {
                    const text = button.closest('.log-entry__body')?.querySelector('pre')?.textContent || '';
                    if (!navigator.clipboard) return;

                    try {
                        await navigator.clipboard.writeText(text);
                    } catch (error) {
                        return;
                    }

                    const label = button.querySelector('span');
                    const original = label.textContent;
                    label.textContent = '<?php echo e(admin_lang('Copied')); ?>';
                    window.setTimeout(() => label.textContent = original, 1200);
                });
            });
        })();
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\system\logs.blade.php ENDPATH**/ ?>