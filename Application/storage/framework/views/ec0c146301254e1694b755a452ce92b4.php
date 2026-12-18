<?php $__env->startSection('title', 'TradingView Integration Tutorial'); ?>

<?php
    $tutorialSteps = [
        ['id' => 'overview', 'num' => 1, 'label' => 'What you are building'],
        ['id' => 'pine-basics', 'num' => 2, 'label' => 'Pine Script basics'],
        ['id' => 'standards', 'num' => 3, 'label' => 'Automation Standards'],
        ['id' => 'strategy-starter', 'num' => 4, 'label' => 'Strategy starter'],
        ['id' => 'indicator-starter', 'num' => 5, 'label' => 'Indicator starter'],
        ['id' => 'action-reference', 'num' => 6, 'label' => 'Signal reference'],
        ['id' => 'safe-testing', 'num' => 7, 'label' => 'Test safely'],
        ['id' => 'troubleshooting', 'num' => 8, 'label' => 'Troubleshooting'],
    ];
?>

<?php $__env->startSection('content'); ?>
<div class="bot-ui bot-tutorial" data-tradingview-integration-tutorial>
    <div class="bot-hero">
        <div>
            <span class="bot-eyebrow"><i class="fas fa-chart-line"></i> TradingView Integration</span>
            <h5 class="mb-2">Connect TradingView to your bot</h5>
            <p class="mb-0">Choose a starter, configure your alert, then test the connection.</p>
        </div>
        <div class="bot-card-actions">
            <a href="<?php echo e(route('user.bots.index')); ?>" class="btn btn-primary btn-md"><i class="fas fa-robot me-3"></i>Open Trading Bots</a>
        </div>
    </div>

    <div class="bot-callout mb-4">
        <i class="fas fa-circle-info mt-1"></i>
        <div>
            <strong class="d-block mb-1">Reference integration guide</strong>
            <span>Integration examples only, not a trading recommendation. Use your own tested signal logic and keep the alert contract.</span>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-3">
            <nav class="bot-tutorial-toc" id="tutorialToc" aria-label="On this page">
                <h6 class="bot-tutorial-toc-title"><i class="fas fa-list-ol me-3"></i>On this page</h6>
                <ul class="bot-tutorial-toc-list">
                    <?php $__currentLoopData = $tutorialSteps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li>
                            <a href="#<?php echo e($step['id']); ?>" data-tutorial-toc-link="<?php echo e($step['id']); ?>">
                                <span class="bot-tutorial-toc-num"><?php echo e($step['num']); ?></span>
                                <?php echo e($step['label']); ?>

                            </a>
                        </li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ul>
                <a href="<?php echo e(route('user.bots.index')); ?>" class="btn btn-primary btn-sm w-100 mt-3">
                    <i class="fas fa-robot me-3"></i>Open Trading Bots
                </a>
            </nav>
        </div>

        <div class="col-12 col-lg-9">
            <div class="bot-tutorial-content">
                <?php $__currentLoopData = $tutorialSteps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $panelHtml = '';
                        $id = $step['id'];
                        if ($id === 'overview') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="overview" open>
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">1. What you are building</strong><small class="bot-panel-subtitle">Pine sends signals. Your bot validates and executes them.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <ol class="mb-0 ps-3">
            <li class="mb-2">Create or adapt a Pine Script strategy or indicator.</li>
            <li class="mb-2">Make the signal follow the bot action and direction standards below.</li>
            <li class="mb-2">Create the matching TradingView alert.</li>
            <li class="mb-2">Copy the private Webhook URL and template from your bot Setup Guide.</li>
            <li>Run a connection test before allowing trading actions.</li>
        </ol>
    </div>
</details>
HTML;
                        } elseif ($id === 'pine-basics') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="pine-basics">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">2. Pine Script basics you need</strong><small class="bot-panel-subtitle">Choose strategy order fills or indicator conditions.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-chart-line mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Strategy</strong>
                        <span class="d-block">Use <code>strategy()</code> for order-fill alerts. The Strategy Message Template reads <code>@{{strategy.order.alert_message}}</code> and <code>@{{strategy.order.action}}</code>.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-bell mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Indicator</strong>
                        <span class="d-block">Use <code>indicator()</code> with <code>alertcondition()</code> for custom conditions and <code>tradingview_native_v1</code> JSON.</span>
                    </div>
                </div>
            </div>
        </div>
        <p class="form-text mt-3 mb-0">Starters wait for confirmed bars. Review alert timing before using different logic.</p>
    </div>
</details>
HTML;
                        } elseif ($id === 'standards') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="standards">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">3. Automation Standards</strong><small class="bot-panel-subtitle">Identity, symbol, direction, and bot-state rules.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-fingerprint mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Event identity</strong>
                        <span class="d-block"><code>alert_id</code> and <code>timestamp</code> are required. Duplicate protection uses the pair <code>alert_id + timestamp</code>.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-coins mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Symbol</strong>
                        <span class="d-block"><code>symbol</code> must resolve to the bot's configured symbol. Common TradingView prefixes and a trailing <code>.P</code> are normalized before comparison.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-arrow-trend-up mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Direction and action</strong>
                        <span class="d-block">Long Entry opens/increases long exposure when allowed. Short Entry is Futures-only. Exit direction must match the active position. Native <code>side</code> is optional, but if supplied it must agree with the action.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-layer-group mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Scale-In</strong>
                        <span class="d-block">A repeated same-direction Entry can become Scale-In when the bot is eligible. Keep using the normal Entry signal; do not invent a separate external Scale-In command.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-repeat mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">One-Way vs Reversal</strong>
                        <span class="d-block">One-Way bots use Entry/Exit. Reversal bots may auto-open the opposite side after a normal Exit; use <code>close_only</code> / <code>Exit Only</code> when you must close and remain flat.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="bot-callout h-100">
                    <i class="fas fa-shield-halved mt-1"></i>
                    <div>
                        <strong class="d-block mb-1">Security and testing</strong>
                        <span class="d-block">Never publish a private Webhook URL or webhook ID in reusable Pine source. Connection test first. Do not begin integration testing with a live <code>open</code>, <code>close</code>, or <code>reverse</code> action.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</details>
HTML;
                        } elseif ($id === 'strategy-starter') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="strategy-starter">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">4. Strategy starter — Pine Script v6</strong><small class="bot-panel-subtitle">One strategy alert stream per bot.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <div class="bot-code-head">
            <span class="bot-code-head-label"><i class="fas fa-file-code"></i> strategy.pine</span>
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="tradingViewStrategyStarterTutorial">Copy Strategy Starter</button>
        </div>
        <textarea id="tradingViewStrategyStarterTutorial" class="form-control font-monospace bot-code-box" rows="18" readonly>//@version=6
strategy("EMA Starter - Long Only", overlay = true, pyramiding = 0)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma) and strategy.position_size == 0
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma) and strategy.position_size > 0

if longEntry
    strategy.entry("Long", strategy.long, alert_message = "Action: Long Entry")

// Reversal bot + stay flat: change this alert message to "Action: Long Exit Only".
if longExit
    strategy.close("Long", alert_message = "Action: Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")</textarea>

        <div class="mt-3">
            <strong class="d-block mb-2">Adaptive strategy order-fill template</strong>
            <p class="form-text mb-2">Reads previous and resulting strategy positions. No custom action messages needed.</p>
            <div class="bot-code-head">
                <span class="bot-code-head-label"><i class="fas fa-file-code"></i> adaptive-strategy-order-fill.json</span>
                <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="tradingViewAdaptiveStrategyTutorial">Copy Adaptive Template</button>
            </div>
            <textarea id="tradingViewAdaptiveStrategyTutorial" class="form-control font-monospace bot-code-box" rows="14" readonly>{
  "format": "tradingview_native_v2",
  "alert_id": "@{{strategy.order.id}}",
  "timestamp": "@{{timenow}}",
  "symbol": "@{{ticker}}",
  "side": "@{{strategy.order.action}}",
  "contracts": "@{{strategy.order.contracts}}",
  "fill_price": "@{{strategy.order.price}}",
  "previous_position": "@{{strategy.prev_market_position}}",
  "previous_position_size": "@{{strategy.prev_market_position_size}}",
  "current_position": "@{{strategy.market_position}}",
  "current_position_size": "@{{strategy.market_position_size}}",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}</textarea>
        </div>

        <div class="bot-callout bot-callout-warning mt-3">
            <i class="fas fa-triangle-exclamation mt-1"></i>
            <div>
                <strong class="d-block mb-1">Reversal bots</strong>
                <span>Use <code>Action: Long Exit Only</code> (or Short Exit Only) to stay flat. A normal Exit can auto-open the opposite side after cooldown.</span>
            </div>
        </div>

        <div class="mt-3">
            <strong class="d-block mb-2">Connect the strategy alert</strong>
            <ol class="mb-0 ps-3">
                <li class="mb-2">Add the strategy to the chart that matches your bot's exchange/symbol.</li>
                <li class="mb-2">Create a TradingView alert from the strategy and select <strong>Order fills only</strong>.</li>
                <li class="mb-2">Open Trading Bots → your parent bot → Setup Guide.</li>
                <li class="mb-2">Copy the private Webhook URL and choose either the existing <strong>Strategy Message Template</strong> or <strong>Adaptive Strategy Order-Fill</strong> template.</li>
                <li class="mb-2">Use only one adaptive strategy alert stream per bot. Your bot settings determine real order size; TradingView contracts only describe the transition.</li>
                <li class="mb-2">Adaptive mode supports full opens, full closes, configured Scale-Ins, and full reversals. Reduced-but-still-open partial exits are rejected.</li>
                <li>After changing strategy code or Inputs, recreate the TradingView alert so the alert uses the updated strategy state.</li>
            </ol>
        </div>
    </div>
</details>
HTML;
                        } elseif ($id === 'indicator-starter') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="indicator-starter">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">5. Indicator starter — TradingView Native v1</strong><small class="bot-panel-subtitle">Separate Entry and Exit alerts with Native JSON.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <div class="bot-code-head">
            <span class="bot-code-head-label"><i class="fas fa-file-code"></i> indicator.pine</span>
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="tradingViewIndicatorStarterTutorial">Copy Indicator Starter</button>
        </div>
        <textarea id="tradingViewIndicatorStarterTutorial" class="form-control font-monospace bot-code-box" rows="16" readonly>//@version=6
indicator("EMA Alert Starter - Long Only", overlay = true)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma)
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma)

alertcondition(longEntry, "Long Entry", "Long Entry")
alertcondition(longExit, "Long Exit", "Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")</textarea>

        <div class="mt-3">
            <strong class="d-block mb-2">Native Long Entry example</strong>
            <div class="bot-code-head">
                <span class="bot-code-head-label"><i class="fas fa-file-code"></i> native-long-entry.json</span>
                <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="tradingViewNativeEntryTutorial">Copy Native Entry Example</button>
            </div>
            <textarea id="tradingViewNativeEntryTutorial" class="form-control font-monospace bot-code-box" rows="9" readonly>{
  "format": "tradingview_native_v1",
  "alert_id": "native-long-entry-@{{timenow}}",
  "timestamp": "@{{timenow}}",
  "symbol": "@{{ticker}}",
  "action": "open",
  "position_type": "long",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}</textarea>
        </div>

        <div class="mt-3">
            <strong class="d-block mb-2">Connect the indicator alerts</strong>
            <ol class="mb-0 ps-3">
                <li class="mb-2">Create separate TradingView alerts for <strong>Long Entry</strong> and <strong>Long Exit</strong>.</li>
                <li class="mb-2">Use <strong>Once Per Bar Close</strong> for this starter.</li>
                <li class="mb-2">Copy the bot's private Webhook URL and optional <strong>TradingView Native Template</strong> from Setup Guide.</li>
                <li class="mb-2">Entry: <code>action = open</code>, <code>position_type = long</code>.</li>
                <li>Exit: use <code>action = close</code> for Spot/Futures One-Way, or <code>action = close_only</code> for a Reversal bot when you want to stay flat.</li>
            </ol>
        </div>
    </div>
</details>
HTML;
                        } elseif ($id === 'action-reference') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="action-reference">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">6. Signal reference</strong><small class="bot-panel-subtitle">Supported messages, actions, and directions.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr><th>Intent</th><th>Strategy message</th><th>Native action</th><th>Direction</th></tr>
                </thead>
                <tbody>
                    <tr><td>Open Long</td><td><code>Action: Long Entry</code></td><td><code>open</code></td><td><code>long</code></td></tr>
                    <tr><td>Open Short (Futures)</td><td><code>Action: Short Entry</code></td><td><code>open</code></td><td><code>short</code></td></tr>
                    <tr><td>Close Long</td><td><code>Action: Long Exit</code></td><td><code>close</code></td><td><code>long</code></td></tr>
                    <tr><td>Close Short</td><td><code>Action: Short Exit</code></td><td><code>close</code></td><td><code>short</code></td></tr>
                    <tr><td>Close and stay flat (Reversal)</td><td><code>Action: Long/Short Exit Only</code></td><td><code>close_only</code></td><td>active direction</td></tr>
                    <tr><td>Explicit reverse (Reversal)</td><td><code>Action: Long/Short Reverse</code></td><td><code>reverse</code></td><td>active direction</td></tr>
                </tbody>
            </table>
        </div>
        <p class="form-text mt-3 mb-0">Spot bots are long-only. Short and reverse signals are rejected. A same-direction Entry while already positioned can become Scale-In only when the bot is eligible.</p>
    </div>
</details>
HTML;
                        } elseif ($id === 'safe-testing') {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="safe-testing">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">7. Test safely before trading</strong><small class="bot-panel-subtitle">Verify the connection without placing an order.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <p class="mb-2"><strong>Connection test first.</strong> Replace the timestamp, symbol, and webhook ID placeholders with fresh values from your bot. Keep private values out of public documentation and reusable Pine code.</p>
        <div class="bot-code-head">
            <span class="bot-code-head-label"><i class="fas fa-file-code"></i> connection-test.json</span>
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="tradingViewNativeConnectionTestTutorial">Copy Connection-Test Example</button>
        </div>
        <textarea id="tradingViewNativeConnectionTestTutorial" class="form-control font-monospace bot-code-box" rows="8" readonly>{
  "format": "tradingview_native_v1",
  "alert_id": "native-connection-test-001",
  "timestamp": "CURRENT_ISO_TIMESTAMP",
  "symbol": "YOUR_BOT_SYMBOL",
  "action": "test",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}</textarea>
        <div class="bot-callout mt-3">
            <i class="fas fa-check-circle mt-1"></i>
            <div>
                <strong class="d-block mb-1">Expected result</strong>
                <span>Confirms alert delivery without opening, scaling in, closing, or copying a trade.</span>
            </div>
        </div>
    </div>
</details>
HTML;
                        } else {
                            $panelHtml = <<<'HTML'
<details class="bot-panel bot-detail-disclosure mb-3" id="troubleshooting">
    <summary class="bot-detail-disclosure-summary">
        <span class="bot-tutorial-topic"><strong class="bot-panel-title">8. Troubleshooting</strong><small class="bot-panel-subtitle">Check the rejected alert and current bot state.</small></span>
        <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    <div class="bot-panel-body">
        <ul class="mb-0 ps-3">
            <li class="mb-2"><strong>Webhook not found:</strong> copy the current private URL again. Rotating a token invalidates the previous URL immediately.</li>
            <li class="mb-2"><strong>Symbol mismatch:</strong> use the chart for the same market/symbol as the bot.</li>
            <li class="mb-2"><strong>Unsupported action/direction:</strong> check Spot vs Futures and One-Way vs Reversal rules.</li>
            <li class="mb-2"><strong>Same-direction Entry rejected:</strong> verify whether Scale-In is configured and currently eligible.</li>
            <li class="mb-2"><strong>Exit rejected:</strong> the exit must match an active position and the bot may still be reconciling exchange state.</li>
            <li><strong>Duplicate/replay:</strong> send a fresh timestamp and an event identity that reflects the TradingView event being delivered.</li>
        </ul>
    </div>
</details>
HTML;
                        }
                        echo $panelHtml;
                    ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
    </div>


</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var content = document.querySelector('.bot-tutorial-content');
            var tocLinks = Array.prototype.slice.call(document.querySelectorAll('[data-tutorial-toc-link]'));

            if (!content || !tocLinks.length) {
                return;
            }

            var sections = Array.prototype.slice.call(content.querySelectorAll('.bot-panel'));

            function openLinkedTopic() {
                var section = sections.find(function (section) { return '#' + section.id === window.location.hash; });
                if (section) section.open = true;
            }
            tocLinks.forEach(function (link) {
                link.addEventListener('click', function () {
                    var section = document.getElementById(link.getAttribute('data-tutorial-toc-link'));
                    if (section) section.open = true;
                });
            });
            window.addEventListener('hashchange', openLinkedTopic);
            openLinkedTopic();

            function navigate(entries) {
                var visible = [];
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        visible.push(entry.target);
                    }
                });
                if (!visible.length) {
                    return;
                }
                visible.sort(function (a, b) {
                    return a.getBoundingClientRect().top - b.getBoundingClientRect().top;
                });
                var current = visible[0];
                if (!current) {
                    return;
                }
                var id = current.id;

                tocLinks.forEach(function (link) {
                    link.classList.toggle('active', link.getAttribute('data-tutorial-toc-link') === id);
                });
            }

            if ('IntersectionObserver' in window) {
                var observer = new IntersectionObserver(navigate, { rootMargin: '-35% 0px -60% 0px', threshold: 0 });
                sections.forEach(function (section) {
                    observer.observe(section);
                });
            } else {
                tocLinks.forEach(function (link) {
                    if (link.getAttribute('data-tutorial-toc-link') === sections[0].id) {
                        link.classList.add('active');
                    }
                });
            }
        });
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\tutorials\tradingview.blade.php ENDPATH**/ ?>