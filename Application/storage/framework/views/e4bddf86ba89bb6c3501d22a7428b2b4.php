<?php if($settings->actions->blog_status && $blogArticles->count() > 0): ?>
    <section id="blogArticles" class="section">
        <div class="container">
            <div class="section-inner">
                <div class="section-header">
                    <h2 class="section-title"><?php echo e(lang('Latest blog posts', 'home page')); ?></h2>
                    <p class="fw-light text-muted col-lg-7 mb-0">
                        <?php echo e(lang('blog section description', 'home page')); ?>

                    </p>
                </div>
                <div class="section-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 justify-content-center g-3">
                        <?php $__currentLoopData = $blogArticles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $blogArticle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="col" data-aos="fade-up" data-aos-duration="1000" data-aos-delay="200">
                                <div class="blog-post">
                                    <div class="blog-post-header">
                                        <a href="<?php echo e($blogArticle->publicUrl()); ?>">
                                            <img src="<?php echo e($blogArticle->editorialCoverUrl() ?? $blogArticle->coverUrl()); ?>" alt="<?php echo e($blogArticle->title); ?>"
                                                class="blog-post-img">
                                        </a>
                                    </div>
                                    <div class="blog-post-body">
                                        <div class="blog-post-time">
                                            <time><?php echo e(dateFormat($blogArticle->created_at)); ?></time>
                                        </div>
                                        <a href="<?php echo e($blogArticle->publicUrl()); ?>"
                                            class="blog-post-title">
                                            <h4><?php echo e($blogArticle->title); ?></h4>
                                        </a>
                                        <p class="blog-post-text"><?php echo e($blogArticle->short_description); ?></p>
                                        <div class="mt-2">
                                            <a href="<?php echo e($blogArticle->publicUrl()); ?>"
                                                class="link link-secondary">
                                                <?php echo e(lang('Read More', 'home page')); ?> <i
                                                    class="fa fa-arrow-right fa-sm ms-1"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                    <div class="d-flex justify-content-center mt-5">
                        <a href="<?php echo e(route('blog.index')); ?>"
                            class="btn btn-primary-icon ldp-btn-gradient btn-md"><?php echo e(lang('View More', 'home page')); ?>

                            <i class="fas fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\articles.blade.php ENDPATH**/ ?>