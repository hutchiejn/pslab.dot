<?php $__env->startSection('title', $blogArticle->title); ?>
<?php $__env->startSection('description', $blogArticle->short_description); ?>
<?php $__env->startSection('canonical', $blogArticle->publicUrl()); ?>
<?php $__env->startSection('og_type', 'article'); ?>
<?php
    $readerCover = $blogArticle->editorialCoverUrl();
?>
<?php $__env->startPush('head'); ?>
    <script type="application/ld+json"><?php echo \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::article($blogArticle->title, $blogArticle->publicUrl(), $blogArticle->short_description, $blogArticle->lang, $readerCover)); ?></script>
<?php $__env->stopPush(); ?>
<?php if($readerCover): ?>
    <?php $__env->startSection('og_image', $readerCover); ?>
<?php endif; ?>
<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>
<?php $__env->startSection('editorial_listing', '1'); ?>
<?php $__env->startSection('content'); ?>
    <main id="main-content" tabindex="-1" class="section-body article-reader article-reader-v2" aria-labelledby="article-reader-title" data-article-reader data-article-reader-v2>
        <div class="reader-grid">
            <article class="article-reader-main blog-post">
                <?php if(!empty($breadcrumbs)): ?>
                    <?php if (isset($component)) { $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.guide-breadcrumbs','data' => ['items' => $breadcrumbs]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('guide-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($breadcrumbs)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643)): ?>
<?php $attributes = $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643; ?>
<?php unset($__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643)): ?>
<?php $component = $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643; ?>
<?php unset($__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643); ?>
<?php endif; ?>
                <?php else: ?>
                    <?php
                        $blogTrail = [
                            ['name' => 'Home', 'item' => route('home')],
                            ['name' => 'Blog', 'item' => route('blog.index')],
                        ];
                        if ($blogArticle->blogCategory) {
                            $blogTrail[] = ['name' => $blogArticle->blogCategory->name, 'item' => route('blog.category', $blogArticle->blogCategory->slug)];
                        }
                        $blogTrail[] = ['name' => $blogArticle->title, 'item' => $blogArticle->publicUrl()];
                    ?>
                    <?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => $blogTrail]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($blogTrail)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $attributes = $__attributesOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__attributesOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal60d56938df787e8c775c117329c7b0e7)): ?>
<?php $component = $__componentOriginal60d56938df787e8c775c117329c7b0e7; ?>
<?php unset($__componentOriginal60d56938df787e8c775c117329c7b0e7); ?>
<?php endif; ?>
                <?php endif; ?>
                <header class="article-reader-header">
                    <?php if($blogArticle->blogCategory): ?>
                        <a class="reader-topic" href="<?php echo e($blogArticle->siloCluster() ? route('learn.index', ['topic' => $blogArticle->siloCluster()]) : route('blog.category', $blogArticle->blogCategory->slug)); ?>"><?php echo e($blogArticle->blogCategory->name); ?></a>
                    <?php endif; ?>
                    <?php if($blogArticle->silo_path && !$blogArticle->parent_article_id): ?>
                        <span class="reader-core" data-silo-pillar-intro>Core guide</span>
                    <?php endif; ?>
                    <h1 class="reader-title" id="article-reader-title"><?php echo e($blogArticle->title); ?></h1>
                    <?php
                        $publisher = trim(($blogArticle->admin?->firstname ?? '').' '.($blogArticle->admin?->lastname ?? ''));
                    ?>
                    <div class="reader-meta" data-article-reader-meta>
                        <?php if(!$blogArticle->silo_path && $publisher !== ''): ?>
                            <span><i class="fa-regular fa-user me-1" aria-hidden="true"></i> Published by <?php echo e($publisher); ?></span>
                        <?php endif; ?>
                        <?php if($blogArticle->created_at): ?>
                            <span><i class="fa-regular fa-calendar me-1" aria-hidden="true"></i> Added <time datetime="<?php echo e($blogArticle->created_at->toDateString()); ?>"><?php echo e(dateFormat($blogArticle->created_at)); ?></time></span>
                        <?php endif; ?>
                        <?php if($blogArticle->updated_at && $blogArticle->created_at && $blogArticle->updated_at->gt($blogArticle->created_at)): ?>
                            <span>Updated <time datetime="<?php echo e($blogArticle->updated_at->toDateString()); ?>"><?php echo e(dateFormat($blogArticle->updated_at)); ?></time></span>
                        <?php endif; ?>
                        <span><i class="fa-regular fa-clock me-1" aria-hidden="true"></i> <?php echo e($readingMinutes); ?> min read</span>
                    </div>
                    <?php if($blogArticle->difficulty): ?><p class="reader-difficulty">Difficulty: <?php echo e(ucfirst($blogArticle->difficulty)); ?></p><?php endif; ?>
                    <?php if($blogArticle->tags): ?>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <?php $__currentLoopData = $blogArticle->tags; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tag): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php if($blogArticle->silo_path): ?><a class="small link link-primary" href="<?php echo e(route('learn.index', ['tag' => $tag])); ?>">#<?php echo e($tag); ?></a><?php else: ?><span class="small text-muted">#<?php echo e($tag); ?></span><?php endif; ?>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    <?php endif; ?>
                    <?php if($blogArticle->short_description && (!$blogArticle->silo_path || $blogArticle->parent_article_id)): ?>
                        <p class="article-reader-summary"><?php echo e($blogArticle->short_description); ?></p>
                    <?php endif; ?>
                </header>
                <?php if(count($readingSections) > 0): ?>
                    <details class="article-reader-mobile-toc d-lg-none reader-mobile-toc">
                        <summary>On this page (<?php echo e(count($readingSections)); ?> sections)</summary>
                        <?php echo $__env->make('blog.includes.article-toc', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    </details>
                <?php endif; ?>
                <?php if($readerCover): ?>
                    <figure class="reader-figure">
                        <img src="<?php echo e($readerCover); ?>" alt="<?php echo e($blogArticle->title); ?>" class="article-reader-cover" <?php if (! ($blogArticle->hasEditorialCover())): ?> width="1200" height="675" <?php endif; ?> decoding="async" fetchpriority="high">
                    </figure>
                <?php elseif($blogArticle->silo_path === '/tradingview-automation/how-it-works'): ?>
                    <figure class="reader-figure reader-workflow editorial-listing-art" data-reader-workflow>
                        <?php echo $__env->make('blog.includes.workflow-art', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        <figcaption class="reader-workflow-caption">TradingView alert → Tradeless validation → Exchange execution check</figcaption>
                    </figure>
                <?php endif; ?>
                <div class="blog-content article-reader-content" data-article-reader-content>
                    <?php echo ads_blog_page_article_top(); ?>

                    <?php echo $renderedContent; ?>

                    <?php echo ads_blog_page_article_Bottom(); ?>

                </div>
                <?php
                    $readerLinks = [];
                    foreach ($supportingArticles ?? [] as $guide) {
                        $readerLinks[$guide->publicUrl()] = ['title' => $guide->title, 'summary' => $guide->short_description, 'kind' => 'Supporting guide'];
                    }
                    foreach ($relatedArticles ?? [] as $guide) {
                        $readerLinks[$guide->publicUrl()] ??= ['title' => $guide->title, 'summary' => $guide->short_description, 'kind' => 'Related article'];
                    }
                    foreach (array_merge($relatedGuideLinks ?? [], $guideLinks ?? []) as $guide) {
                        $readerLinks[$guide['url']] ??= ['title' => $guide['label'], 'summary' => null, 'kind' => 'Guide'];
                    }
                    if ($blogArticle->siloCluster() === 'crypto-exchanges' && !$blogArticle->parent_article_id && data_get($settings, 'actions.blog_status')) {
                        $readerLinks[route('blog.article', 'tradingview-integration-tutorial')] ??= ['title' => 'TradingView integration tutorial', 'summary' => null, 'kind' => 'Tutorial'];
                    }
                    unset($readerLinks[$blogArticle->publicUrl()]);
                ?>
                <?php if(!empty($readerLinks)): ?>
                    <nav class="reader-resources" aria-labelledby="reader-resources-title" data-reader-resources <?php if(isset($supportingArticles) && $supportingArticles->isNotEmpty()): ?> data-silo-supporting-grid <?php endif; ?>>
                        <h2 id="reader-resources-title">Continue learning</h2>
                        <div class="reader-resource-list" data-article-related-guides>
                            <?php $__currentLoopData = $readerLinks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $url => $guide): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <a class="reader-resource" href="<?php echo e($url); ?>">
                                    <span><span class="reader-resource-kind"><?php echo e($guide['kind']); ?></span><strong><?php echo e($guide['title']); ?></strong><?php if($guide['summary']): ?><span class="reader-resource-summary"><?php echo e($guide['summary']); ?></span><?php endif; ?></span>
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </a>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </nav>
                <?php endif; ?>
                <?php if(!empty($articleTools)): ?>
                    <section class="reader-tools" aria-labelledby="article-tools-title" data-article-related-tools>
                        <h2 id="article-tools-title">Put your knowledge into practice</h2>
                        <?php $__currentLoopData = $articleTools; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tool): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <a class="reader-resource" href="<?php echo e($tool['url']); ?>"><span><strong><?php echo e($tool['label']); ?></strong><span class="reader-resource-summary"><?php echo e($tool['description']); ?></span></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </section>
                <?php endif; ?>
                <div class="share reader-share" role="group" aria-label="Share article">
                    <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo e(url()->current()); ?>"
                        class="social-btn social-facebook" aria-label="Share on Facebook" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="https://twitter.com/intent/tweet?text=<?php echo e(url()->current()); ?>"
                        class="social-btn social-twitter" aria-label="Share on Twitter" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo e(url()->current()); ?>"
                        class="social-btn social-linkedin" aria-label="Share on Linkedin" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-linkedin"></i>
                    </a>
                    <a href="https://wa.me/?text=<?php echo e(url()->current()); ?>" class="social-btn social-whatsapp" aria-label="Share on Whatsapp"
                        target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-whatsapp"></i>
                    </a>
                    <a href="https://pinterest.com/pin/create/button/?url=<?php echo e(url()->current()); ?>"
                        class="social-btn social-pinterest" aria-label="Share on Pinterest" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-pinterest"></i>
                    </a>
                </div>
                <details class="reader-discussion" data-reader-comments <?php if($errors->any()): ?> open <?php endif; ?>>
                    <summary><i class="far fa-comments me-2" aria-hidden="true"></i><?php echo e(lang('Comments', 'blog')); ?> (<?php echo e($blogArticleComments->count()); ?>)</summary>
                    <div class="comments reader-comments">
                        <?php $__empty_1 = true; $__currentLoopData = $blogArticleComments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $blogArticleComment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <div class="comment">
                                <div class="comment-img">
                                    <img src="<?php echo e(asset($blogArticleComment->user->avatar)); ?>"
                                        alt="<?php echo e($blogArticleComment->user->name); ?>" loading="lazy" decoding="async">
                                </div>
                                <div class="comment-info">
                                    <div class="d-flex flex-column">
                                        <h6 class="comment-title mb-1">
                                            <?php echo e($blogArticleComment->user->name); ?></h6>
                                        <time
                                            class="comment-time text-muted mb-2"><?php echo e(dateFormat($blogArticleComment->created_at)); ?></time>
                                    </div>
                                    <p class="comment-text mb-0 text-muted"><?php echo allowBr($blogArticleComment->comment); ?></p>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <span class="text-muted"><?php echo e(lang('No comments found', 'blog')); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="reader-comment-form">
                        <?php if(auth()->guard()->check()): ?>
                            <h5 class="card-v-title mb-4"><?php echo e(lang('Leave a comment', 'blog')); ?></h5>
                            <form action="<?php echo e(route('blog.article', $blogArticle->slug)); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <div class="mb-3">
                                    <label for="reader-comment" class="visually-hidden"><?php echo e(lang('Your comment', 'blog')); ?></label>
                                    <textarea id="reader-comment" name="comment" class="form-control" rows="6" placeholder="<?php echo e(lang('Your comment', 'blog')); ?>" required></textarea>
                                </div>
                                <?php if (isset($component)) { $__componentOriginalff0a9fdc5428085522b49c68070c11d6 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalff0a9fdc5428085522b49c68070c11d6 = $attributes; } ?>
<?php $component = App\View\Components\Captcha::resolve([] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('captcha'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\App\View\Components\Captcha::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $attributes = $__attributesOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__attributesOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalff0a9fdc5428085522b49c68070c11d6)): ?>
<?php $component = $__componentOriginalff0a9fdc5428085522b49c68070c11d6; ?>
<?php unset($__componentOriginalff0a9fdc5428085522b49c68070c11d6); ?>
<?php endif; ?>
                                <button class="btn btn-primary ldp-btn-gradient btn-md"><?php echo e(lang('Publish', 'blog')); ?></button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-center">
                                <?php echo e(lang('Login or create account to leave comments', 'blog')); ?>

                            </span>
                        <?php endif; ?>
                    </div>
                </details>
                
                <?php echo ads_blog_page_sidebar_top(); ?>

            </article>
            <aside class="article-reader-aside d-none d-lg-block" aria-label="Article navigation">
                <div class="article-reader-sidebar">
                    <?php if(count($readingSections) > 0): ?>
                        <div class="reader-desktop-toc" data-article-desktop-toc>
                            <h2>On this page</h2>
                            <?php echo $__env->make('blog.includes.article-toc', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>
                    <?php endif; ?>
                    <a class="article-reader-return" href="<?php echo e($blogArticle->siloCluster() ? route('learn.index') : route('blog.index')); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> <?php echo e($blogArticle->siloCluster() ? 'Back to learning hub' : 'Back to blog'); ?></a>
                </div>
            </aside>
        </div>
    </main>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
(() => {
    const reader = document.querySelector('[data-article-reader-v2]');
    if (!reader) return;
    const links = [...reader.querySelectorAll('.article-toc-link')];
    const headings = [...reader.querySelectorAll('[data-article-reader-content] :is(h2,h3,h4)[id]')];
    if (!links.length || !headings.length) return;
    let frame = 0;
    const update = () => {
        frame = 0;
        let active = headings[0];
        for (const heading of headings) {
            if (heading.getBoundingClientRect().top <= (parseFloat(getComputedStyle(heading).scrollMarginTop) || 112) + 16) active = heading;
            else break;
        }
        for (const link of links) {
            if (link.getAttribute('href') === '#' + active.id) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        }
    };
    const schedule = () => { if (!frame) frame = requestAnimationFrame(update); };
    addEventListener('scroll', schedule, { passive: true });
    addEventListener('resize', schedule);
    addEventListener('hashchange', schedule);
    schedule();
})();
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\article.blade.php ENDPATH**/ ?>