<div class="border rounded p-3 mb-3" data-editorial-settings>
    <h6 class="mb-3">Editorial settings</h6>
    <div class="mb-3">
        <label for="editorial-difficulty" class="form-label">Difficulty</label>
        <select id="editorial-difficulty" name="difficulty" class="form-select">
            <option value="">Not classified</option>
            <?php $__currentLoopData = \App\Models\BlogArticle::DIFFICULTIES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $level): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($level); ?>" <?php if(old('difficulty', $article?->difficulty) === $level): echo 'selected'; endif; ?>><?php echo e(ucfirst($level)); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>
    <div class="mb-3">
        <label for="editorial-tags" class="form-label">Tags</label>
        <input id="editorial-tags" name="tags_input" class="form-control" maxlength="500" value="<?php echo e(old('tags_input', implode(', ', $article?->tags ?? []))); ?>" placeholder="bitcoin, risk management, automation" aria-describedby="editorial-tags-help">
        <small id="editorial-tags-help" class="text-muted">Separate up to 10 tags with commas (40 characters each).</small>
    </div>
    <input type="hidden" name="is_featured" value="0">
    <div class="form-check">
        <input id="editorial-featured" type="checkbox" name="is_featured" value="1" class="form-check-input" <?php if(old('is_featured', $article?->is_featured ?? false)): echo 'checked'; endif; ?>>
        <label for="editorial-featured" class="form-check-label">Feature this guide</label>
    </div>
    <small class="text-muted">Only published core SILO guides can be featured. Drafts and supporting guides are not eligible.</small>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\partials\editorial.blade.php ENDPATH**/ ?>