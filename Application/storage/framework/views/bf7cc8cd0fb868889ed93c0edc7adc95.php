
<?php $__env->startSection('section', admin_lang('Blog')); ?>
<?php $__env->startSection('title', $active . ' ' . admin_lang('Blog Articles')); ?>
<?php $__env->startSection('link', route('articles.create')); ?>
<?php $__env->startSection('language', true); ?>
<?php $__env->startSection('content'); ?>
    <?php echo $__env->make('admin.blog.articles.partials.filters', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x"><?php echo e(admin_lang('#')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Language')); ?></th>
                    <th class="tb-w-20x"><?php echo e(admin_lang('Article')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Author')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Category')); ?></th>
                    <th class="tb-w-7x">Status</th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Comments')); ?></th>
                    <th class="tb-w-3x"><?php echo e(admin_lang('Views')); ?></th>
                    <th class="tb-w-7x"><?php echo e(admin_lang('Published date')); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $articles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $article): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="item">
                        <td><?php echo e($article->id); ?></td>
                        <td><a href="<?php echo e(route('admin.settings.languages.translates', $article->lang)); ?>"><i
                                    class="fas fa-language me-2"></i><?php echo e($article->language->name); ?></a>
                        </td>
                        <td>
                            <div class="vironeer-content-box">
                                <a class="vironeer-content-image" href="<?php echo e(route('articles.edit', $article->id)); ?>">
                                    <img src="<?php echo e($article->coverUrl()); ?>" alt="">
                                </a>
                                <div>
                                    <a class="text-reset"
                                        href="<?php echo e(route('articles.edit', $article->id)); ?>"><?php echo e(shortertext($article->title, 30)); ?></a>
                                    <p class="text-muted mb-0"><?php echo e(shortertext($article->short_description, 40)); ?></p>
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        <?php if($article->is_featured): ?><span class="badge bg-primary">Featured</span><?php endif; ?>
                                        <?php if($article->difficulty): ?><span class="badge bg-secondary"><?php echo e(ucfirst($article->difficulty)); ?></span><?php endif; ?>
                                        <?php if(!$article->image): ?><span class="small text-muted">No cover</span><?php endif; ?>
                                    </div>
                                    <?php if($article->tags): ?><p class="small text-muted mb-0"><?php echo e(implode(', ', $article->tags)); ?></p><?php endif; ?>
                                    <?php if($article->parentArticle): ?>
                                        <p class="text-muted mb-0">Under <?php echo e($article->parentArticle->title); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if(authAdmin()->id == $article->admin->id): ?>
                                <?php echo e($article->admin->firstname . ' ' . $article->admin->lastname); ?>

                            <?php else: ?>
                                <a
                                    href="<?php echo e(route('admin.settings.admins.edit', $article->admin->id)); ?>"><?php echo e($article->admin->firstname . ' ' . $article->admin->lastname); ?></a>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-girl"><?php echo e($article->blogCategory->name); ?></span></td>
                        <td>
                            <?php if(!$article->is_published): ?>
                                <span class="badge bg-secondary">Draft</span>
                            <?php elseif($article->parentArticle && !$article->parentArticle->is_published): ?>
                                <span class="badge bg-warning text-dark">Pillar is draft</span>
                            <?php else: ?>
                                <span class="badge bg-success">Published</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-dark"><?php echo e($article->comments_count); ?></span></td>
                        <td><span class="badge bg-dark"><?php echo e($article->views); ?></span></td>
                        <td><?php echo e(dateFormat($article->created_at)); ?></td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <?php if($article->is_published && (!$article->parentArticle || $article->parentArticle->is_published)): ?>
                                        <li>
                                            <a class="dropdown-item" href="<?php echo e($article->publicUrl()); ?>"
                                                target="_blank"><i class="fa fa-eye me-2"></i><?php echo e(admin_lang('View')); ?></a>
                                        </li>
                                    <?php endif; ?>
                                    <li>
                                        <a class="dropdown-item"
                                            href="<?php echo e(route('comments.index') . '?article_id=' . $article->id); ?>"><i
                                                class="fa fa-comments me-2"></i><?php echo e(admin_lang('Comments')); ?></a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?php echo e(route('articles.edit', $article->id)); ?>"><i
                                                class="fa fa-edit me-2"></i><?php echo e(admin_lang('Edit')); ?></a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="<?php echo e(route('articles.destroy', $article->id)); ?>" method="POST">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                            <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                    class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?></button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\index.blade.php ENDPATH**/ ?>