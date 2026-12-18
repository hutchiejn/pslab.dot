<?php $__env->startSection('title', $tool['name'].' | Free Crypto Tools'); ?>
<?php $__env->startSection('description', $tool['description']); ?>
<?php $__env->startSection('canonical', route('tools.crypto', $slug)); ?>
<?php $__env->startPush('head'); ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'software','data' => ['name' => $tool['name'], 'description' => $tool['description'], 'url' => route('tools.crypto', $slug)]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'software','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(['name' => $tool['name'], 'description' => $tool['description'], 'url' => route('tools.crypto', $slug)])]); ?>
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
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'breadcrumb','data' => [['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')], ['name' => $tool['name'], 'url' => route('tools.crypto', $slug)]]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([['name' => 'Home', 'url' => route('home')], ['name' => 'Tools', 'url' => route('tools')], ['name' => $tool['name'], 'url' => route('tools.crypto', $slug)]])]); ?>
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
<?php $__env->startPush('styles'); ?>
<link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/crypto-tools.css')); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
<script type="module" src="<?php echo e(asset('assets/extra/js/crypto-tools.js')); ?>?v=pass016"></script>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<main id="main-content" class="ct-page ct-detail container py-5" data-crypto-tool="<?php echo e($slug); ?>" data-analytics-url="<?php echo e(route('tools.analytics', [], false)); ?>" data-analytics-token="<?php echo e(csrf_token()); ?>">
    <?php echo $__env->make('tools.partials.breadcrumb', ['current' => $tool['name']], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <header class="ct-hero ct-detail-hero">
        <span class="ct-eyebrow"><?php echo e($tool['group']); ?></span>
        <h1><?php echo e($tool['name']); ?></h1>
        <p><?php echo e($tool['description']); ?></p>
        <a class="ct-back-link" href="<?php echo e(route('tools')); ?>">← All tools</a>
    </header>
    <div class="ct-workspace">
        <form class="ct-panel" id="crypto-form">
            <div class="ct-panel-head">
                <span class="ct-step" aria-hidden="true">01</span>
                <div><h2><?php echo e(str_ends_with($slug, 'tracker') ? 'Data settings' : 'Your inputs'); ?></h2>
                <p><?php echo e($slug === 'market-sentiment-tracker' ? 'Select a reading window.' : 'Enter values to explore a scenario.'); ?></p></div>
            </div>
            <div class="ct-fields">
                <?php $__currentLoopData = ($tool['field_groups'] ?? ['' => array_keys($tool['fields'])]); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $legend => $keys): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($legend): ?>
                        <fieldset class="ct-input-group"><legend><?php echo e($legend); ?></legend><div class="ct-fields">
                    <?php endif; ?>
                    <?php echo $__env->make('tools.partials.fields', ['fields' => \Illuminate\Support\Arr::only($tool['fields'], $keys)], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php if($legend): ?>
                        </div></fieldset>
                    <?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
            <?php if($slug === 'crypto-converter'): ?>
                <button class="btn btn-link" type="button" id="ct-swap">Swap currencies ⇄</button>
            <?php endif; ?>
            <div class="ct-actions">
                <button class="btn btn-primary" type="submit"><?php echo e($slug === 'market-sentiment-tracker' ? 'Load readings' : ($slug === 'strategy-backtester' ? 'Run backtest' : 'Calculate')); ?></button>
                <?php if($slug === 'crypto-converter' || $slug === 'bitcoin-halving-tracker'): ?>
                    <button class="btn btn-outline-secondary" id="ct-fetch" type="button"><?php echo e($slug === 'crypto-converter' ? 'Fetch reference rate' : 'Fetch latest height'); ?></button>
                <?php endif; ?>
                <button class="btn btn-link ct-reset" type="reset">Reset</button>
            </div>
            <p id="ct-status" role="status" class="ct-status"></p>
            <noscript>Enable JavaScript to use this tool.</noscript>
        </form>
        <section class="ct-panel ct-result" aria-labelledby="ct-result-heading">
            <div class="ct-panel-head">
                <span class="ct-step" aria-hidden="true">02</span>
                <div><h2 id="ct-result-heading">Results</h2><p>Review the output and supporting metrics.</p></div>
            </div>
            <div id="ct-results" aria-live="polite">Waiting for inputs…</div>
            <div id="ct-visuals"></div>
            <p id="ct-freshness" class="ct-scale"></p>
            <?php if($slug === 'market-sentiment-tracker'): ?>
                <a href="https://alternative.me/crypto/fear-and-greed-index/">Data from Alternative.me’s Crypto Fear &amp; Greed Index</a>
            <?php elseif($slug === 'bitcoin-halving-tracker'): ?>
                <a href="https://mempool.space/">Block height from mempool.space</a>
            <?php elseif($slug === 'crypto-converter'): ?>
                <a href="https://www.coinbase.com/converter">Reference rates from Coinbase</a>
            <?php endif; ?>
        </section>
    </div>
    <section class="ct-notes ct-help-layout">
        <div class="ct-help-panel">
        <details open><summary><h2>How it works</h2></summary><p><?php echo e($tool['method']); ?></p>
        <?php if($slug === 'liquidation-calculator'): ?>
            <p><a href="https://www.bybit.com/en/help-center/article/Liquidation-Price-USDT-Contract">See how Bybit calculates liquidation for USDT contracts</a>.</p>
        <?php elseif($slug === 'bitcoin-halving-tracker'): ?>
            <p><a href="https://developer.bitcoin.org/devguide/block_chain.html">Read about Bitcoin block rewards and consensus rules</a>.</p>
        <?php endif; ?>
        <?php if($slug === 'exchange-comparison-tool'): ?>
            <div class="ct-scroll" tabindex="0" role="region" aria-label="Exchange features"><table class="table"><caption>Exchange features and fee schedules</caption><thead><tr><th>Exchange</th><th>Markets covered</th><th>Account details to check</th></tr></thead><tbody>
                <tr><th><a href="<?php echo e(route('crypto-exchanges.show', 'binance')); ?>">Binance</a></th><td>Spot and USDⓈ-M futures</td><td><a href="https://www.binance.com/en/fee/trading">Maker/taker tier and discounts</a></td></tr>
                <tr><th><a href="<?php echo e(route('crypto-exchanges.show', 'bybit')); ?>">Bybit</a></th><td>Spot and perpetual contracts</td><td><a href="https://www.bybit.com/en/fee/">Fee tier and product schedule</a></td></tr>
            </tbody></table></div>
        <?php elseif($slug === 'strategy-backtester'): ?>
            <p>Already have a TradingView report? <a href="<?php echo e(app(\App\Services\TradingviewToolDomainService::class)->getPublicTesterUrl()); ?>">Analyze your TradingView backtest</a>.</p>
        <?php endif; ?>
        </details>
        <details><summary><?php echo e($tool['faq'][0]); ?></summary><p><?php echo e($tool['faq'][1]); ?></p></details>
        </div>
        <aside class="ct-help-panel ct-related">
        <nav aria-label="Related tools"><h2>Related tools</h2>
            <?php $__currentLoopData = collect(config('crypto-tools'))->where('group', $tool['group'])->except($slug)->take(3); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $otherSlug => $other): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <a href="<?php echo e(route('tools.crypto', $otherSlug)); ?>"><span><strong><?php echo e($other['name']); ?></strong><small><?php echo e($other['description']); ?></small></span><span aria-hidden="true">→</span></a>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </nav>
        <a href="<?php echo e(route($tool['guide'].'.index')); ?>"><?php echo e(config('guide-clusters')[$tool['guide']]['heading']); ?></a>
        <a class="ct-back-link" href="<?php echo e(route('tools')); ?>">Browse all crypto tools →</a>
        </aside>
    </section>
</main>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\tools\crypto.blade.php ENDPATH**/ ?>