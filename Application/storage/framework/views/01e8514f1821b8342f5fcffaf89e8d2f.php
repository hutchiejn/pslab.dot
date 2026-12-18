<div class="<?php echo e(!empty($embeddedArticleSidebar) ? 'blog-sidebar' : 'col-12 col-xl-3 blog-sidebar'); ?>">
    <?php if(empty($listingSidebar)): ?>
    <div class="card-v mb-4">
        <form action="<?php echo e(route('blog.index')); ?>" method="GET">
            <div class="form-search">
                <input type="search" name="search" aria-label="Search blog articles" placeholder="<?php echo e(lang('Search…', 'blog')); ?>"
                    value="<?php echo e(request('search') ?? ''); ?>" required>
                <button class="icon" type="submit" aria-label="Search">
                    <i class="fa fa-search"></i>
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
    <?php echo ads_blog_page_sidebar_top(); ?>

    <div class="card-v mb-4">
        <h5 class="card-v-title mb-4"><?php echo e(lang('Categories', 'blog')); ?></h5>
        <div class="categories">
            <?php $__empty_1 = true; $__currentLoopData = $blogCategories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $categoryItem): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <a href="<?php echo e(route('blog.category', $categoryItem->slug)); ?>" class="category link link-primary <?php echo e((isset($blogCategory) && $blogCategory->id == $categoryItem->id) ? 'active' : ''); ?>">
                    <span class="category-title"><?php echo e($categoryItem->name); ?></span>
                    <i class="fa fa-angle-right"></i>
                </a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <span class="text-muted"><?php echo e(lang('No categories found', 'blog')); ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-v">
        <h5 class="card-v-title mb-4"><?php echo e(lang('Popular Articles', 'blog')); ?></h5>
        <div class="posts">
            <?php $__empty_1 = true; $__currentLoopData = $popularBlogArticles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $popularBlogArticle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="post">
                    <a href="<?php echo e($popularBlogArticle->publicUrl()); ?>" class="editorial-sidebar-thumb" tabindex="-1" aria-hidden="true">
                        <?php echo $__env->make('blog.includes.cover', ['article' => $popularBlogArticle, 'compact' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    </a>
                    <div class="post-info">
                        <div class="post-title h6 card-title">
                            <a href="<?php echo e($popularBlogArticle->publicUrl()); ?>"
                                class="link link-secondary"><?php echo e($popularBlogArticle->title); ?></a>
                        </div>
                        <div class="post-meta">
                            <div class="post-meta-item">
                                <i class="fa-regular fa-calendar"></i>
                                <time><?php echo e(dateFormat($popularBlogArticle->created_at)); ?></time>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <span class="text-muted text-center"><?php echo e(lang('No articles found', 'blog')); ?></span>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\sidebar.blade.php ENDPATH**/ ?>