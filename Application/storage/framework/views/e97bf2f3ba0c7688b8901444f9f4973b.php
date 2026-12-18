<?php $__env->startSection('editorial_listing', '1'); ?>
<?php if (! $__env->hasRenderedOnce('public-editorial-styles')): $__env->markAsRenderedOnce('public-editorial-styles');
$__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/blog-article.css')); ?>?v=<?php echo e(filemtime(public_path('assets/landing/css/blog-article.css'))); ?>">
<?php $__env->stopPush(); endif; ?>

<?php $__env->startSection('title', 'Learn Crypto, Trading and Automation'); ?>
<?php $__env->startSection('description', 'Explore cryptocurrency guides, exchange reviews, technical indicators and TradingView automation tutorials. Search the Tradeless learning hub.'); ?>
<?php $__env->startSection('canonical', $canonical); ?>
<?php if($filtered): ?>
    <?php $__env->startSection('robots_noindex', '1'); ?>
<?php endif; ?>
<?php $__env->startPush('head'); ?>
<?php if(!$filtered): ?>
    <?php
        $schemaArticles = $articles->getCollection();
        if ($discover && $featured) {
            $schemaArticles = collect([$featured])->concat($schemaArticles);
        }
    ?>
    <script type="application/ld+json"><?php echo \App\Services\Blog\LearningSeo::json(\App\Services\Blog\LearningSeo::collection('Learn Crypto, Trading and Automation', $canonical, $schemaArticles->map(fn ($article) => ['name' => $article->title, 'url' => $article->publicUrl()])->all())); ?></script>
<?php endif; ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'breadcrumb','data' => [['name' => 'Home', 'url' => route('home')], ['name' => 'Learn', 'url' => route('learn.index')]]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([['name' => 'Home', 'url' => route('home')], ['name' => 'Learn', 'url' => route('learn.index')]])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $attributes = $__attributesOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($__componentOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $component = $__componentOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__componentOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
<main class="section-body editorial-blog editorial-listing editorial-learning" id="main-content" tabindex="-1" aria-labelledby="learn-title" data-editorial-learning-v2>
    <?php if (isset($component)) { $__componentOriginal60d56938df787e8c775c117329c7b0e7 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal60d56938df787e8c775c117329c7b0e7 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.public-breadcrumbs','data' => ['items' => [
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Learn', 'item' => route('learn.index')],
    ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('public-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Learn', 'item' => route('learn.index')],
    ])]); ?>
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
            <p class="editorial-kicker">Tradeless / Learn</p>
            <h1 id="learn-title">Build your trading knowledge.</h1>
            <p class="editorial-listing-lead">Explore crypto fundamentals, compare exchanges, understand indicators and learn how trading automation works.</p>
            <p class="editorial-guide-count"><?php echo e(array_sum(array_column($topics, 'count'))); ?> published guides · <?php echo e(count($topics)); ?> topics</p>
        </div>
        <form action="<?php echo e(route('learn.index')); ?>" method="GET" role="search" aria-label="Search learning guides" id="learn-filter-form" class="editorial-learn-form">
            <div class="editorial-listing-search">
                <label for="learn-search" class="visually-hidden">Find a guide</label>
                <button type="submit" aria-label="Search guides"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button>
                <input type="search" name="q" id="learn-search" maxlength="120" value="<?php echo e($search); ?>" placeholder="Search guides…">
            </div>
            <label for="learn-topic" class="visually-hidden">Filter by topic</label>
            <select id="learn-topic" name="topic" class="editorial-filter-select">
                <option value="">All topics</option>
                <?php $__currentLoopData = $topics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($key); ?>" <?php if($key === $topic): echo 'selected'; endif; ?>><?php echo e($item['label']); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <label for="learn-difficulty" class="visually-hidden">Difficulty</label>
            <select id="learn-difficulty" name="difficulty" class="editorial-filter-select">
                <option value="">All difficulty levels</option>
                <?php $__currentLoopData = \App\Models\BlogArticle::DIFFICULTIES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $level): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($level); ?>" <?php if($difficulty === $level): echo 'selected'; endif; ?>><?php echo e(ucfirst($level)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <?php if($tag !== ''): ?><input type="hidden" name="tag" value="<?php echo e($tag); ?>"><?php endif; ?>
            <button class="editorial-action editorial-filter-submit" type="submit">Apply filters <span aria-hidden="true">→</span></button>
        </form>
    </header>
    <nav class="editorial-listing-tabs" aria-label="Filter learning topics">
        <?php
            $otherFilters = array_filter(['q' => $search, 'difficulty' => $difficulty, 'tag' => $tag], fn ($value) => $value !== '');
        ?>
        <a href="<?php echo e(route('learn.index', $otherFilters)); ?>" <?php if($topic === ''): ?> aria-current="page" <?php endif; ?>>All topics</a>
        <?php $__currentLoopData = $topics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <a href="<?php echo e(route('learn.index', array_merge($otherFilters, ['topic' => $key]))); ?>" <?php if($topic === $key): ?> aria-current="page" <?php endif; ?>><?php echo e($item['label']); ?></a>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <a class="editorial-listing-learn" href="<?php echo e(route('blog.index')); ?>">Blog <span aria-hidden="true">→</span></a>
    </nav>
    <?php if($discover && $featured): ?>
        <?php echo $__env->make('guides.editorial-feature', [
            'featureHeadingId' => 'featured-title', 'featureTitle' => $featured->title,
            'featureSummary' => $featured->short_description, 'featureUrl' => $featured->publicUrl(),
            'featureTopic' => $topics[$featured->siloCluster()]['label'], 'featureArticle' => $featured,
            'featureCover' => $featured->editorialCoverUrl(),
            'featureWorkflow' => $featured->silo_path === '/tradingview-automation/how-it-works',
        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>
    <?php if($discover): ?>
        <section class="editorial-guide-section" aria-labelledby="topics-title">
            <h2 id="topics-title" class="editorial-section-title">Explore by topic</h2>
            <div class="editorial-topic-directory">
                <?php $__currentLoopData = $topics; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <a href="<?php echo e($item['url']); ?>"><span><strong><?php echo e($item['label']); ?></strong><small><?php echo e($item['count']); ?> <?php echo e(Str::plural('guide', $item['count'])); ?></small></span><span aria-hidden="true">→</span></a>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </section>
    <?php endif; ?>
    <section aria-labelledby="articles-title" class="editorial-guide-section">
        <div class="editorial-listing-results-heading">
            <h2 id="articles-title" class="editorial-section-title mb-0"><?php echo e($search !== '' ? 'Search results' : ($topic !== '' ? $topics[$topic]['label'] : 'Browse guides')); ?></h2>
            <span><?php echo e($guideCount); ?> <?php echo e(Str::plural('guide', $guideCount)); ?><?php if($search !== ''): ?> matching “<?php echo e($search); ?>”<?php endif; ?> <?php if($tag !== ''): ?> · Tag: <?php echo e($tag); ?> <?php endif; ?> <?php if($difficulty !== ''): ?> · <?php echo e(ucfirst($difficulty)); ?> <?php endif; ?></span>
            <?php if($filtered): ?><a class="editorial-action" href="<?php echo e(route('learn.index')); ?>">Clear filters</a><?php endif; ?>
        </div>
        <?php if($articles->count()): ?>
            <div class="editorial-listing-grid">
                <?php $__currentLoopData = $articles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $article): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php echo $__env->make('blog.includes.listing-card', ['article' => $article, 'topicLabel' => $topics[$article->siloCluster()]['label'], 'showTags' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
            <div class="editorial-listing-pagination"><?php echo e($articles->links()); ?></div>
        <?php else: ?>
            <div class="editorial-listing-empty"><h3><?php echo e($discover && $featured ? 'More guides coming soon' : 'No guides found'); ?></h3><p><?php echo e($discover && $featured ? 'Explore the other topics for more resources.' : 'Try a different search or browse all topics.'); ?></p><a class="editorial-action" href="<?php echo e(route('learn.index')); ?>">Browse all guides →</a></div>
        <?php endif; ?>
    </section>
    <section class="editorial-guide-section editorial-guide-tools" aria-labelledby="tools-title">
        <h2 id="tools-title" class="editorial-section-title">Put your knowledge into practice</h2>
        <p>Explore calculators and strategy analysis tools to understand trade planning and risk.</p>
        <a class="editorial-action" href="<?php echo e(route('tools')); ?>">Explore tools →</a>
    </section>
</main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\learn\index.blade.php ENDPATH**/ ?>