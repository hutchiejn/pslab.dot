<div data-blog-editor>
    <label class="form-label" for="blog-article-source"><?php echo e(admin_lang('Article content')); ?></label>
    <div class="mb-2" data-blog-editor-controls hidden>
        <div class="blog-editor-toolbar">
            <div class="btn-group btn-group-sm blog-editor-modes" role="group" aria-label="Editor mode">
                <button type="button" class="btn btn-light" data-blog-mode="visual" aria-pressed="false"
                    title="Edit visually"><i class="fas fa-eye" aria-hidden="true"></i> Visual</button>
                <button type="button" class="btn btn-light active" data-blog-mode="source" aria-pressed="true"
                    title="Edit article HTML"><i class="fas fa-code" aria-hidden="true"></i> Source</button>
            </div>
            <div class="blog-editor-actions" role="group" aria-label="Article actions">
                <button type="button" class="btn btn-light btn-sm" data-blog-insert-table
                    title="Insert a table in the HTML source"><i class="fas fa-table" aria-hidden="true"></i> Insert table</button>
                <button type="button" class="btn btn-light btn-sm" data-blog-select-elements aria-pressed="false" hidden
                    title="Toggle multiple element selection"><i class="fas fa-mouse-pointer" aria-hidden="true"></i> Select elements</button>
                <button type="button" class="btn btn-outline-danger btn-sm" data-blog-remove-element hidden disabled
                    title="Remove the selected elements from the article"><i class="fas fa-trash-alt" aria-hidden="true"></i> <span data-blog-remove-label>Remove element</span></button>
            </div>
        </div>
        <div class="blog-editor-selection" data-blog-selection-help hidden>
            <div>
                <strong data-blog-selection-count role="status">0 elements selected</strong>
                <p class="form-text mb-0">Click elements to select or deselect them. With a keyboard, move to an element and press Space.</p>
            </div>
            <button type="button" class="btn btn-light btn-sm" data-blog-clear-selection disabled>Clear selection</button>
        </div>
    </div>
    <div class="ckeditor-lg" data-blog-visual hidden><div></div></div>
    <textarea id="blog-article-source" name="content" rows="16" class="form-control font-monospace" aria-describedby="blog-source-help"><?php echo e($content); ?></textarea>
    <p class="form-text mb-0" id="blog-source-help">Paste article HTML in Source to keep tables, code blocks, and other supported formatting.</p>
    <p class="form-text mb-0" data-blog-editor-status role="status" hidden></p>
</div>

<?php $__env->startPush('styles'); ?>
    <style>
        [data-blog-editor] .blog-editor-toolbar,
        [data-blog-editor] .blog-editor-actions,
        [data-blog-editor] .blog-editor-selection {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: .5rem;
        }
        [data-blog-editor] .blog-editor-toolbar {
            padding: .5rem;
            border: 1px solid var(--bs-border-color, rgba(127, 127, 127, .35));
            border-radius: .5rem;
        }
        [data-blog-editor] .blog-editor-actions {
            flex: 1 1 auto;
        }
        [data-blog-editor] .blog-editor-toolbar .btn,
        [data-blog-editor] .blog-editor-selection .btn {
            min-height: 34px;
            padding: .35rem .65rem;
            font-size: .8125rem;
            white-space: nowrap;
        }
        [data-blog-editor] .blog-editor-toolbar .btn i {
            margin-inline-end: .2rem;
        }
        [data-blog-editor] .blog-editor-toolbar .btn.active {
            background: var(--primaryColor, var(--bs-primary, #6f42c1));
            border-color: var(--primaryColor, var(--bs-primary, #6f42c1));
            color: #fff;
        }
        [data-blog-editor] .blog-editor-selection {
            justify-content: space-between;
            margin-top: .5rem;
            padding: .65rem .75rem;
            border: 1px solid var(--bs-border-color, rgba(127, 127, 127, .35));
            border-radius: .5rem;
            font-size: .8125rem;
        }
        [data-blog-editor] .blog-editor-selection[hidden] {
            display: none;
        }
        [data-blog-visual] .blog-element-selected {
            outline: 2px solid var(--bs-primary, #6f42c1);
            outline-offset: 2px;
        }
    </style>
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts_libs'); ?>
    <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
    <script src="<?php echo e(assetWithVersion('assets/vendor/admin/js/blog-article-editor.js')); ?>&amp;revision=6" defer></script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\partials\content-editor.blade.php ENDPATH**/ ?>