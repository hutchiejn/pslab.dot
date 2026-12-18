<?php $__env->startSection('content'); ?>
    <main class="section-body text-muted" aria-labelledby="exchange-review-title">
        <?php if (isset($component)) { $__componentOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal93dc87e4c461a3a7f35ae4257a0fa643 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.guide-breadcrumbs','data' => ['items' => [
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Learn', 'item' => route('learn.index')],
            ['name' => $cluster['heading'], 'item' => route($clusterKey . '.index')],
            ['name' => $guide['label'], 'item' => route($clusterKey . '.show', $slug)],
        ]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('guide-breadcrumbs'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Learn', 'item' => route('learn.index')],
            ['name' => $cluster['heading'], 'item' => route($clusterKey . '.index')],
            ['name' => $guide['label'], 'item' => route($clusterKey . '.show', $slug)],
        ])]); ?>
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

        <article class="card-v text-muted">
            <header class="mb-4">
                <h1 id="exchange-review-title"><?php echo $__env->yieldContent('title'); ?></h1>
                <p>Official sources checked on <?php echo $__env->yieldContent('sources_checked'); ?></p>
                <?php echo $__env->yieldContent('intro'); ?>
            </header>

            <?php echo $__env->make('guides.supporting', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

            <nav class="mb-4" aria-label="On this page">
                <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <li><a class="link text-reset text-decoration-underline" href="#fees">Fees</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#markets">Markets and coins</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#transfers">Deposits and withdrawals</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#security">Security</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#availability">Availability</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#tradeless">Using Tradeless</a></li>
                </ul>
            </nav>

            <?php echo $__env->yieldContent('review'); ?>

            <section id="tradeless" aria-labelledby="tradeless-heading">
                <h2 class="h4" id="tradeless-heading">Using this exchange with Tradeless</h2>
                <p>Check the exchange and market type included in your <a class="link text-reset text-decoration-underline" href="<?php echo e(route('pricing')); ?>">Tradeless plan</a>. When setting up a bot, match its exchange, market type, and symbol to your TradingView alert. Create a dedicated API key with the required trading permissions and keep withdrawals disabled on that key.</p>
                <p class="mb-0">
                    Run the connection test before sending a signal that places an order.
                    <?php if(data_get($settings, 'actions.blog_status')): ?>
                        See the <a class="link text-reset text-decoration-underline" href="<?php echo e(route('blog.article', 'tradingview-integration-tutorial')); ?>">TradingView integration tutorial</a> for the setup steps.
                    <?php endif; ?>
                </p>
            </section>
        </article>
    </main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.single', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\crypto-exchanges\review.blade.php ENDPATH**/ ?>