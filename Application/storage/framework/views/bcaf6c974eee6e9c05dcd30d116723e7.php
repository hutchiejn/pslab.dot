<div class="mb-3">
    <label for="article-status" class="form-label">Publication status</label>
    <select id="article-status" name="is_published" class="form-select">
        <option value="0" <?php if((int) old('is_published', $article?->is_published ?? false) === 0): echo 'selected'; endif; ?>>Draft</option>
        <option value="1" <?php if((int) old('is_published', $article?->is_published ?? false) === 1): echo 'selected'; endif; ?>>Published</option>
    </select>
    <p class="form-text mb-0">Draft topics can start with a title, slug, language, and category. Add the article content and short description before publishing.</p>
</div>

<?php ($clusters = config('guide-clusters')); ?>
<?php if(!$article?->silo_path): ?>
    <div class="mb-3">
        <label for="article-cluster" class="form-label">SEO cluster</label>
        <select id="article-cluster" name="silo_cluster" class="form-select" aria-describedby="article-cluster-help">
            <option value="">None</option>
            <?php $__currentLoopData = $clusters; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $cluster): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($key); ?>" <?php if(old('silo_cluster') === $key): echo 'selected'; endif; ?>><?php echo e($cluster['heading']); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <p id="article-cluster-help" class="form-text mb-0" aria-live="polite">Choose a cluster for a pillar article. Supporting articles inherit their parent’s cluster.</p>
        <?php $__errorArgs = ['silo_cluster'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?>
            <p class="text-danger mb-0"><?php echo e($message); ?></p>
        <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
    </div>
    <?php $__env->startPush('scripts'); ?>
        <script>
            (() => {
                const cluster = document.getElementById('article-cluster');
                const parent = document.getElementById('article-pillar');
                const help = document.getElementById('article-cluster-help');
                const defaultHelp = help.textContent;
                let pillarCluster = cluster.value;

                function syncCluster() {
                    const inherited = parent.selectedOptions[0]?.dataset.cluster;
                    cluster.disabled = Boolean(parent.value);
                    cluster.value = cluster.disabled ? (inherited || '') : pillarCluster;
                    help.textContent = cluster.disabled
                        ? (inherited ? 'Inherited from the parent article.' : 'The selected parent has no SEO cluster.')
                        : defaultHelp;
                }

                cluster.addEventListener('change', () => { pillarCluster = cluster.value; });
                jQuery(parent).on('change', syncCluster);
                syncCluster();
            })();
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>

<div class="mb-3">
    <label for="article-pillar" class="form-label">Parent article</label>
    <select id="article-pillar" name="parent_article_id" class="form-select select2" data-allow-clear="true" <?php if($article?->silo_path): echo 'disabled'; endif; ?>>
        <option value="">None (standalone or pillar)</option>
        <?php $__currentLoopData = $pillars; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pillar): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($pillar->id); ?>" data-cluster="<?php echo e($pillar->siloCluster()); ?>"
                <?php if(old('parent_article_id', $article?->parent_article_id) == $pillar->id): echo 'selected'; endif; ?>>
                <?php echo e($pillar->title); ?> (<?php echo e($pillar->blogCategory->name); ?>, <?php echo e(strtoupper($pillar->lang)); ?>)
                <?php if($pillar->silo_path): ?>
                    · <?php echo e($clusters[$pillar->siloCluster()]['heading'] ?? ''); ?>

                <?php endif; ?>
            </option>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </select>
    <?php if (! ($article?->silo_path)): ?>
        <p class="form-text mb-0">Choose a pillar in the same category and language. Supporting articles are public while both articles are published.</p>
    <?php endif; ?>
</div>

<?php if($article?->silo_path): ?>
    <p class="form-text mb-1">SEO cluster <strong><?php echo e($clusters[$article->siloCluster()]['heading'] ?? ''); ?></strong></p>
    <p class="form-text mb-3">Guide URL <span class="text-break"><?php echo e($article->publicUrl()); ?></span></p>
    <?php if($article->parent_article_id): ?>
        <p class="form-text">To move this guide, edit its <a href="<?php echo e(route('articles.edit', $article->parent_article_id)); ?>">parent article</a>.</p>
    <?php else: ?>
        <details class="mb-3" <?php if($errors->has('move_to_cluster') || old('move_to_cluster')): ?> open <?php endif; ?>>
            <summary>Move to another cluster</summary>
            <label for="move-to-cluster" class="form-label mt-2">Destination cluster</label>
            <input type="hidden" name="move_from_path" value="<?php echo e($article->silo_path); ?>">
            <select id="move-to-cluster" name="move_to_cluster" class="form-select">
                <option value="">Keep current cluster</option>
                <?php $__currentLoopData = $clusters; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $cluster): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($key === $article->siloCluster()) continue; ?>
                    <option value="<?php echo e($key); ?>" data-url="<?php echo e(url($key.'/'.\Illuminate\Support\Str::afterLast($article->silo_path, '/'))); ?>"
                        <?php if(old('move_from_path') === $article->silo_path && old('move_to_cluster') === $key): echo 'selected'; endif; ?>><?php echo e($cluster['heading']); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <p class="form-text mb-1">Save to move this article and all its supporting guides. Old links will redirect to their new URLs.</p>
            <output id="move-guide-preview" for="move-to-cluster" class="form-text text-break"></output>
            <?php $__errorArgs = ['move_to_cluster'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> <p class="text-danger"><?php echo e($message); ?></p> <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
        </details>
        <?php $__env->startPush('scripts'); ?>
            <script>
                (() => {
                    const select = document.getElementById('move-to-cluster');
                    const preview = document.getElementById('move-guide-preview');
                    function showDestination() {
                        const url = select.selectedOptions[0]?.dataset.url;
                        preview.textContent = url ? 'New guide URL: ' + url : '';
                    }
                    select.addEventListener('change', showDestination);
                    showDestination();
                })();
            </script>
        <?php $__env->stopPush(); ?>
    <?php endif; ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\partials\publishing.blade.php ENDPATH**/ ?>