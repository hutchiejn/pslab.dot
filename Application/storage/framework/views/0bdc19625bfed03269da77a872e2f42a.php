<?php
    $listingUrl = url()->current();
    $searchParams = $search !== '' ? ['search' => $search] : [];
?>
<main id="main-content" tabindex="-1" class="section-body editorial-blog editorial-listing" aria-labelledby="editorial-blog-title" data-editorial-blog data-editorial-listing-v2>
    <?php
        $listingTrail = [['name' => 'Home', 'item' => route('home')], ['name' => 'Blog', 'item' => route('blog.index')]];
        if ($blogCategory) {
            $listingTrail[] = ['name' => $blogCategory->name, 'item' => $listingUrl];
        } elseif ($listingUrl !== route('blog.index')) {
            $listingTrail[] = ['name' => 'Articles', 'item' => $listingUrl];
        }
    ?>
    <?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => $listingTrail]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($listingTrail)]); ?>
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
    <header class="editorial-listing-heading">
        <div>
            <p class="editorial-kicker">Tradeless / <?php echo e(lang('Blog', 'blog')); ?></p>
            <h1 id="editorial-blog-title"><?php echo e($blogCategory->name ?? ($topics[$topic] ?? 'Insights & guides')); ?></h1>
            <p class="editorial-listing-lead">Practical guides to cryptocurrency, technical analysis, exchanges and automated trading.</p>
        </div>
        <form action="<?php echo e($listingUrl); ?>" method="GET" role="search" aria-label="Search blog articles" class="editorial-listing-search">
            <?php if($topic !== ''): ?><input type="hidden" name="topic" value="<?php echo e($topic); ?>"><?php endif; ?>
            <label for="editorial-blog-search" class="visually-hidden">Find an article</label>
            <button type="submit" aria-label="Search articles"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
            <input type="search" id="editorial-blog-search" name="search" value="<?php echo e($search); ?>" maxlength="150" placeholder="Search articles…">
        </form>
    </header>
    <nav class="editorial-listing-tabs" aria-label="Filter by topic">
        <a href="<?php echo e(route('blog.index', $searchParams)); ?>" <?php if($topic === '' && !$blogCategory): ?> aria-current="page" <?php endif; ?>>All articles</a>
        <?php $__currentLoopData = $topics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <a href="<?php echo e(route('blog.index', array_merge($searchParams, ['topic' => $key]))); ?>" <?php if($topic === $key && !$blogCategory): ?> aria-current="page" <?php endif; ?>><?php echo e($label); ?></a>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <a class="editorial-listing-learn" href="<?php echo e(route('learn.index')); ?>">Learning hub <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
    </nav>
    <?php if($showFeatured): ?>
        <?php
            $featureCover = $showFeatured->editorialCoverUrl();
            $featureVisual = $featureCover || $showFeatured->silo_path === '/tradingview-automation/how-it-works';
        ?>
        <section class="editorial-listing-feature <?php echo e($featureVisual ? '' : 'editorial-listing-feature-text'); ?>" aria-labelledby="editorial-feature-title" data-editorial-feature>
            <?php if($featureVisual): ?>
                <div class="editorial-listing-art">
                    <?php if($featureCover): ?>
                        <img src="<?php echo e($featureCover); ?>" alt="" loading="eager" fetchpriority="high" decoding="async">
                    <?php else: ?>
                        <?php echo $__env->make('blog.includes.workflow-art', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="editorial-listing-feature-copy">
                <p class="editorial-kicker">Featured guide / <?php echo e($topics[$showFeatured->siloCluster()] ?? $showFeatured->blogCategory?->name ?? 'Blog'); ?></p>
                <h2 id="editorial-feature-title"><a href="<?php echo e($showFeatured->publicUrl()); ?>"><?php echo e($showFeatured->title); ?></a></h2>
                <p><?php echo e($showFeatured->short_description); ?></p>
                <?php echo $__env->make('blog.includes.listing-meta', ['article' => $showFeatured], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <a class="editorial-action" href="<?php echo e($showFeatured->publicUrl()); ?>">Read guide <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
            </div>
        </section>
    <?php endif; ?>
    <section aria-labelledby="editorial-results-title">
        <div class="editorial-listing-results-heading">
            <h2 id="editorial-results-title" class="editorial-section-title mb-0"><?php echo e($search !== '' ? 'Search results' : 'Browse articles'); ?></h2>
            <span><?php echo e($articleCount); ?> articles</span>
        </div>
        <?php if($blogArticles->isNotEmpty()): ?>
            <div class="editorial-listing-grid">
                <?php $__currentLoopData = $blogArticles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $blogArticle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php echo $__env->make('blog.includes.listing-card', ['article' => $blogArticle], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
            <div class="editorial-listing-pagination"><?php echo e($blogArticles->links()); ?></div>
        <?php else: ?>
            <div class="editorial-listing-empty">
                <h3><?php echo e($showFeatured ? 'More articles coming soon' : lang('No articles found', 'blog')); ?></h3>
                <p><?php echo e($showFeatured ? 'Explore the learning hub for more guides.' : 'Try another search or explore a different topic.'); ?></p>
                <a class="editorial-action" href="<?php echo e(route('blog.index')); ?>">Browse all articles <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
            </div>
        <?php endif; ?>
    </section>
    <?php if($popular->isNotEmpty()): ?>
        <section class="editorial-listing-popular" aria-labelledby="editorial-popular-title">
            <h2 class="editorial-section-title" id="editorial-popular-title">Popular articles</h2>
            <div class="editorial-listing-grid">
                <?php $__currentLoopData = $popular; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $article): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php echo $__env->make('blog.includes.listing-card', ['article' => $article], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </section>
    <?php endif; ?>
    <nav class="editorial-listing-categories" aria-label="Blog categories">
        <h2>Explore categories</h2>
        <div>
            <?php $__currentLoopData = $blogCategories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $categoryItem): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(route('blog.category', $categoryItem->slug)); ?>" <?php if($blogCategory?->id === $categoryItem->id): ?> aria-current="page" <?php endif; ?>><?php echo e($categoryItem->name); ?></a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            <a href="<?php echo e(route('blog.categories')); ?>">All categories <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
        </div>
    </nav>
    <?php if($showListingAd): ?>
        <?php echo ads_blog_page_sidebar_top(); ?>

    <?php endif; ?>
</main>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\listing.blade.php ENDPATH**/ ?>