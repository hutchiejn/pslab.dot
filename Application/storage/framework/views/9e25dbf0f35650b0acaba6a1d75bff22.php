
<section class="bot-target-overview mb-4" aria-labelledby="botOverviewHeading" data-bot-target-overview>
    <div class="bot-target-overview-heading">
        <div>
            <div class="bot-target-overview-kicker">ONE STRATEGY · <?php echo e($overview['configured_count']); ?> <?php echo e($overview['configured_count'] === 1 ? 'EXCHANGE ACCOUNT' : 'EXCHANGE ACCOUNTS'); ?></div>
            <h2 id="botOverviewHeading">Performance overview</h2>
            <p>Recorded closed trades and independent allocations across your exchange accounts.</p>
        </div>
        <div class="bot-target-overview-shortcuts" aria-label="Bot details shortcuts">
            <?php if (! ($bot->is_child_bot)): ?>
                <?php if(($additionalExecutionAccounts ?? collect())->isNotEmpty()): ?>
                    <a href="#bot-add-exchange-account" data-bs-toggle="collapse" role="button"
                       aria-expanded="<?php echo e($errors->any() ? 'true' : 'false'); ?>"
                       aria-controls="bot-add-exchange-account">
                        <i class="fas fa-plus-circle" aria-hidden="true"></i> Add Exchange Account
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="#botDetailTabs">Positions &amp; history <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
            <?php if (! ($bot->is_child_bot)): ?>
                <a href="#webhook-setup">TradingView setup <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (! ($bot->is_child_bot)): ?>
        <?php if(($additionalExecutionAccounts ?? collect())->isNotEmpty()): ?>
            <div id="bot-add-exchange-account" class="collapse <?php echo e($errors->any() ? 'show' : ''); ?> mb-3">
                <div class="bot-panel p-3 rounded-3">
                    <h3 class="h6 mb-2">Add an exchange account to this bot</h3>
                    <p class="small text-muted mb-3">
                        The bot must be paused, with all positions and orders settled. The added account
                        starts with execution OFF and will not place an order until enabled separately.
                        Available: verified futures exchanges, matching live/demo environment and <?php echo e($bot->symbol); ?> symbol.
                    </p>
                    <?php if($bot->status): ?>
                        <div class="bot-callout bot-callout-warning mb-3 py-2 small">Pause this bot and finish closing/reconciling its positions before adding an exchange.</div>
                    <?php endif; ?>
                    <?php if($errors->any()): ?>
                        <div class="bot-callout bot-callout-danger mb-3 py-2" role="alert">
                            <?php echo e($errors->first()); ?>

                        </div>
                    <?php endif; ?>
                    <form method="POST" action="<?php echo e(route('user.bots.execution-targets.store', $bot)); ?>">
                        <?php echo csrf_field(); ?>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label" for="botAdditionalExchangeAccount">Connected exchange account</label>
                                <select class="form-select" id="botAdditionalExchangeAccount" name="exchange_api_key_id" required>
                                    <option value="">Select account...</option>
                                    <?php $__currentLoopData = $additionalExecutionAccounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $additionalAccount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option value="<?php echo e($additionalAccount->id); ?>" <?php if((int) old('exchange_api_key_id') === (int) $additionalAccount->id): echo 'selected'; endif; ?>>
                                            <?php echo e($additionalAccount->exchange?->displayLabel() ?? $additionalAccount->exchange?->name); ?> — <?php echo e($additionalAccount->name); ?> (<?php echo e($additionalAccount->is_live ? 'Live' : 'Testnet'); ?>)
                                        </option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalInvestmentType">Investment</label>
                                <select class="form-select" name="investment_type" id="botAdditionalInvestmentType" required>
                                    <option value="Fixed" <?php if(old('investment_type', 'Fixed') === 'Fixed'): echo 'selected'; endif; ?>>Fixed</option>
                                    <option value="Compounding" <?php if(old('investment_type') === 'Compounding'): echo 'selected'; endif; ?>>Compounding</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalMargin">Initial margin (USDT)</label>
                                <input class="form-control" type="number" name="investment_value" id="botAdditionalMargin"
                                       min="<?php echo e($minParentMargin); ?>" step="0.01" value="<?php echo e(old('investment_value')); ?>" required>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label" for="botAdditionalLeverage">Leverage</label>
                                <input class="form-control" type="number" name="leverage" id="botAdditionalLeverage"
                                       min="1" max="125" step="1" value="<?php echo e(old('leverage', 1)); ?>" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="botAdditionalCompound">Compound (%)</label>
                                <input class="form-control" type="number" name="compounding_percentage" id="botAdditionalCompound"
                                       min="0" max="100" step="0.01" value="<?php echo e(old('compounding_percentage', 100)); ?>">
                            </div>
                            <div class="col-12 d-flex gap-2 flex-wrap align-items-center">
                                <button type="submit" class="btn btn-primary btn-sm" <?php if($bot->status): echo 'disabled'; endif; ?> data-processing-submit>
                                    Add Account (Execution OFF)
                                </button>
                                <span class="small text-muted">Maximum <?php echo e($maxExecutionAccounts); ?> accounts on your plan. Existing allocations will not change.</span>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php elseif(! $bot->is_child_bot): ?>
            <p class="small text-muted mb-2">No additional compatible exchange account is available, or your plan's account limit has been reached.
                <a href="<?php echo e(route('user.exchange-accounts.index')); ?>">Manage exchange accounts</a>.
            </p>
        <?php endif; ?>
    <?php endif; ?>

    <div class="bot-target-overview-nav" role="tablist" aria-label="Performance by exchange">
        <button type="button" class="bot-target-overview-tab is-active" role="tab" id="bot-overview-tab-overall" aria-controls="bot-overview-panel-overall" aria-selected="true" data-overview-tab="overall">
            <i class="fas fa-layer-group" aria-hidden="true"></i><span>Overall</span>
        </button>
        <?php $__currentLoopData = $overview['targets']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <button type="button" class="bot-target-overview-tab" role="tab" id="bot-overview-tab-<?php echo e($target['key']); ?>" aria-controls="bot-overview-panel-<?php echo e($target['key']); ?>" aria-selected="false" data-overview-tab="<?php echo e($target['key']); ?>" tabindex="-1">
                <?php if($target['logo_url']): ?>
                    <img src="<?php echo e($target['logo_url']); ?>" alt="" width="21" height="21" loading="lazy">
                <?php else: ?>
                    <i class="fas fa-building-columns" aria-hidden="true"></i>
                <?php endif; ?>
                <span>
                    <?php echo e($target['name']); ?>

                    <?php if($target['target_id'] !== null && !$target['enabled']): ?>
                        <span class="bot-target-overview-off" aria-hidden="true">Off</span>
                        <span class="visually-hidden">Execution off</span>
                    <?php endif; ?>
                    <small><?php echo e($target['account']); ?></small>
                </span>
            </button>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    <?php $__currentLoopData = array_merge([['key' => 'overall', 'statistics' => $overview['overall']]], $overview['targets']); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php
            $isOverall = $item['key'] === 'overall';
            $stats = $item['statistics'];
            $pnl = (float) $stats['closed_pnl'];
        ?>
        <div class="bot-target-overview-pane" id="bot-overview-panel-<?php echo e($item['key']); ?>" role="tabpanel" aria-labelledby="bot-overview-tab-<?php echo e($item['key']); ?>" data-overview-panel="<?php echo e($item['key']); ?>" <?php if(!$isOverall): ?> hidden <?php endif; ?>>
            <div class="bot-target-overview-context">
                <div>
                    <strong><?php echo e($isOverall ? 'All recorded exchange activity' : $item['name'] . ' — ' . $item['account']); ?></strong>
                    <span><?php echo e($isOverall ? 'One logical bot, independent execution histories' : ($item['market'] ? $item['market'] . ' · ' . $item['mode'] : 'Historical positions without a current execution target')); ?></span>
                    <?php if(!$isOverall && $item['target_id'] !== null && !$bot->is_child_bot && $overview['configured_count'] > 1): ?>
                        <span>This control applies to your account only. Copiers keep their own exchange settings.</span>
                    <?php endif; ?>
                </div>
                <?php if(!$isOverall && $item['target_id'] !== null): ?>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="bot-target-overview-state <?php echo e($item['enabled'] ? 'is-enabled' : ''); ?>"><?php echo e($item['enabled'] ? 'Execution on' : 'Execution off'); ?></span>
                        <?php if(!$bot->is_child_bot && $overview['configured_count'] > 1): ?>
                            <form id="botExchangeExecutionForm-<?php echo e($item['target_id']); ?>" action="<?php echo e(route('user.bots.execution-targets.update', [$bot, $item['target_id']])); ?>" method="POST">
                                <?php echo csrf_field(); ?>
                                <?php echo method_field('PATCH'); ?>
                                <input type="hidden" name="enabled" value="<?php echo e($item['enabled'] ? '0' : '1'); ?>">
                                <?php if($item['enabled']): ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#botExchangeExecutionOffModal-<?php echo e($item['target_id']); ?>"
                                        aria-label="Turn off execution for <?php echo e($item['name']); ?> <?php echo e($item['account']); ?>">
                                        Turn off
                                    </button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-outline-secondary btn-sm" data-processing-submit
                                        aria-label="Turn on execution for <?php echo e($item['name']); ?> <?php echo e($item['account']); ?>">
                                        Turn on
                                    </button>
                                <?php endif; ?>
                            </form>
                            <?php if($item['enabled']): ?>
                                <?php $__env->startPush('modals'); ?>
                                    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => ''.e('botExchangeExecutionOffModal-' . $item['target_id']).'','title' => 'Turn off exchange execution?','theme' => 'dark','keyboard' => true]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => ''.e('botExchangeExecutionOffModal-' . $item['target_id']).'','title' => 'Turn off exchange execution?','theme' => 'dark','keyboard' => true]); ?>
                                        <p class="mb-0">This bot will stop trading on <strong><?php echo e($item['name']); ?> — <?php echo e($item['account']); ?></strong> until you turn execution back on.</p>
                                         <?php $__env->slot('footer', null, []); ?> 
                                            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" form="botExchangeExecutionForm-<?php echo e($item['target_id']); ?>"
                                                class="btn btn-danger btn-sm px-4" data-processing-submit data-processing-text="Turning off...">
                                                Turn off
                                            </button>
                                         <?php $__env->endSlot(); ?>
                                     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
                                <?php $__env->stopPush(); ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="bot-target-overview-kpis">
                <div class="bot-target-overview-kpi">
                    <span>Recorded closed P&amp;L</span>
                    <strong class="<?php echo e($pnl > 0 ? 'text-success' : ($pnl < 0 ? 'text-danger' : '')); ?>"><?php echo e($stats['closed_trades'] ? ($pnl > 0 ? '+' : '') . number_format($pnl, 2) . ' USDT' : '—'); ?></strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Win rate</span>
                    <strong><?php echo e($stats['win_rate'] !== null ? number_format($stats['win_rate'], 1) . '%' : '—'); ?></strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Closed trades</span>
                    <strong><?php echo e($stats['closed_trades']); ?> <small><?php echo e($stats['wins']); ?>W / <?php echo e($stats['losses']); ?>L</small></strong>
                </div>
                <div class="bot-target-overview-kpi">
                    <span>Open / unresolved records</span>
                    <strong><?php echo e($stats['open_records']); ?></strong>
                </div>
            </div>
            <div class="bot-target-overview-bottom">
                <div class="bot-target-overview-chart">
                    <div class="bot-target-overview-chart-title">Recorded cumulative closed P&amp;L <small>Last 36 closes</small></div>
                    <?php if($stats['closed_trades'] > 0): ?>
                        
                        <?php
                            $plotData = collect($stats['chart'] ?? [])->filter(
                                fn ($point) => is_array($point) && isset($point['value']) && is_numeric($point['value'])
                            )->values();
                            $plotValues = $plotData->map(fn ($point) => (float) $point['value'])->all();
                            $plotMin = min(array_merge([0.0], $plotValues));
                            $plotMax = max(array_merge([0.0], $plotValues));
                            $plotSpan = max(0.01, $plotMax - $plotMin);
                            $plotLeft = 76;
                            $plotTop = 14;
                            $plotWidth = 630;
                            $plotHeight = 164;
                            $plotCount = count($plotValues);
                            $plotPoints = [];
                            foreach ($plotValues as $plotIndex => $plotValue) {
                                $plotX = $plotLeft + ($plotCount === 1 ? $plotWidth / 2 : $plotIndex * $plotWidth / ($plotCount - 1));
                                $plotY = $plotTop + ($plotMax - $plotValue) / $plotSpan * $plotHeight;
                                $plotPoints[] = ['x' => round($plotX, 2), 'y' => round($plotY, 2)];
                            }
                            $plotPolyline = collect($plotPoints)->map(fn ($point) => $point['x'] . ',' . $point['y'])->implode(' ');
                            $plotColor = ($plotValues[$plotCount - 1] ?? 0) < 0 ? '#f87171' : '#2dd4bf';
                            $plotZeroY = round($plotTop + $plotMax / $plotSpan * $plotHeight, 2);
                        ?>
                        <div class="bot-target-overview-canvas">
                            <svg class="bot-target-overview-svg" width="100%" height="100%" viewBox="0 0 720 210" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Cumulative closed P&amp;L chart for <?php echo e($isOverall ? 'all exchanges' : $item['name']); ?>. Last recorded value <?php echo e(number_format($plotValues[$plotCount - 1] ?? 0, 2)); ?> USDT">
                                <title>Recorded cumulative closed P&amp;L — <?php echo e($isOverall ? 'Overall' : $item['name']); ?></title>
                                <?php $__currentLoopData = [0, 1, 2, 3, 4]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gridIndex): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $gridY = $plotTop + $gridIndex * $plotHeight / 4;
                                        $gridValue = $plotMax - $gridIndex * $plotSpan / 4;
                                    ?>
                                    <line x1="<?php echo e($plotLeft); ?>" y1="<?php echo e($gridY); ?>" x2="<?php echo e($plotLeft + $plotWidth); ?>" y2="<?php echo e($gridY); ?>" stroke="rgba(148,163,184,.15)" stroke-width="1" />
                                    <text x="<?php echo e($plotLeft - 8); ?>" y="<?php echo e($gridY + 3); ?>" text-anchor="end" fill="#aab4c7" font-size="10"><?php echo e(number_format($gridValue, 2)); ?></text>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                <line x1="<?php echo e($plotLeft); ?>" y1="<?php echo e($plotZeroY); ?>" x2="<?php echo e($plotLeft + $plotWidth); ?>" y2="<?php echo e($plotZeroY); ?>" stroke="rgba(148,163,184,.4)" stroke-dasharray="4 5" />
                                <?php if($plotCount > 1): ?>
                                    <polyline points="<?php echo e($plotPolyline); ?>" fill="none" stroke="<?php echo e($plotColor); ?>" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                                <?php endif; ?>
                                <?php $__currentLoopData = $plotPoints; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plotIndex => $plotPoint): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php if($plotCount <= 12 || $plotIndex === $plotCount - 1 || $plotIndex === 0): ?>
                                        <circle cx="<?php echo e($plotPoint['x']); ?>" cy="<?php echo e($plotPoint['y']); ?>" r="3" fill="<?php echo e($plotColor); ?>" />
                                    <?php endif; ?>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                <text x="<?php echo e($plotLeft); ?>" y="202" fill="#aab4c7" font-size="10"><?php echo e($plotData->first()['label'] ?? 'First close'); ?></text>
                                <text x="<?php echo e($plotLeft + $plotWidth); ?>" y="202" text-anchor="end" fill="#aab4c7" font-size="10"><?php echo e($plotData->last()['label'] ?? 'Last close'); ?></text>
                            </svg>
                        </div>
                    <?php else: ?>
                        <div class="bot-target-overview-empty"><i class="fas fa-chart-line" aria-hidden="true"></i> No synchronized closed trades recorded yet.</div>
                    <?php endif; ?>
                </div>
                <dl class="bot-target-overview-allocation">
                    <?php if($isOverall): ?>
                        <div><dt>Configured exchange accounts</dt><dd><?php echo e($overview['configured_count']); ?></dd></div>
                        <div><dt>Combined initial margin / quote spend</dt><dd><?php echo e(number_format((float) $overview['combined_initial_margin'], 2)); ?> USDT</dd></div>
                        <div><dt>Combined entry notional</dt><dd><?php echo e(number_format((float) $overview['combined_entry_notional'], 2)); ?> USDT</dd></div>
                        <div><dt>Trading pair</dt><dd><?php echo e($bot->symbol); ?></dd></div>
                    <?php elseif($item['target_id'] !== null || $item['key'] === 'legacy'): ?>
                        <div><dt>Investment type</dt><dd><?php echo e($item['investment_type']); ?></dd></div>
                        <div><dt><?php echo e($item['market'] === 'Spot' ? 'Quote spend' : 'Initial margin'); ?></dt><dd><?php echo e(number_format((float) $item['initial_margin'], 2)); ?> USDT</dd></div>
                        <div><dt>Configured entry notional</dt><dd><?php echo e(number_format((float) $item['entry_notional'], 2)); ?> USDT</dd></div>
                        <?php if($item['leverage'] !== null): ?><div><dt>Leverage</dt><dd><?php echo e($item['leverage']); ?>×</dd></div><?php endif; ?>
                        <?php if(strtolower((string) $item['investment_type']) === 'compounding'): ?>
                            <div><dt>Compounding rate</dt><dd><?php echo e(number_format((float) $item['compounding_percentage'], 2)); ?>%</dd></div>
                        <?php endif; ?>
                        <?php if($item['sync_pending']): ?><div><dt>Position sync</dt><dd class="text-warning">Awaiting flat confirmation</dd></div><?php endif; ?>
                    <?php else: ?>
                        <div class="bot-target-overview-historical-note">Some older trades do not have a saved execution target. They are included in Overall but never assigned to an exchange without evidence.</div>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <p class="bot-target-overview-footnote">Historical values use saved position P&amp;L, not exchange balances or live account-wide exposure. Open/unresolved records are excluded from closed-trade results. Combined allocations estimate one configured entry per account; they are not maximum risk or guaranteed fills.</p>
    <?php if($overview['has_unattributed_history']): ?>
        <p class="bot-target-overview-unattributed"><i class="fas fa-circle-info" aria-hidden="true"></i> Some historical positions have no current target association. Select <strong>Unattributed history</strong> to see them separately.</p>
    <?php endif; ?>
    
    <script>
        (function () {
            'use strict';
            var root = document.currentScript && document.currentScript.closest('[data-bot-target-overview]');
            if (!root || root.dataset.overviewInitialized === 'true') return;
            var tabs = Array.from(root.querySelectorAll('[data-overview-tab]'));
            var panels = Array.from(root.querySelectorAll('[data-overview-panel]'));
            if (!tabs.length || panels.length !== tabs.length) return;
            root.dataset.overviewInitialized = 'true';

            function select(key, focus) {
                if (!tabs.some(function (tab) { return tab.dataset.overviewTab === key; })) return;
                tabs.forEach(function (tab) {
                    var active = tab.dataset.overviewTab === key;
                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', String(active));
                    tab.tabIndex = active ? 0 : -1;
                    if (active && focus) tab.focus();
                });
                panels.forEach(function (panel) {
                    panel.hidden = panel.dataset.overviewPanel !== key;
                });
            }

            tabs.forEach(function (tab, index) {
                tab.addEventListener('click', function () { select(tab.dataset.overviewTab); });
                tab.addEventListener('keydown', function (event) {
                    if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    var next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                        : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                    select(tabs[next].dataset.overviewTab, true);
                });
            });

            var selectedPanel = panels.find(function (panel) { return '#' + panel.id === window.location.hash; });
            select(selectedPanel ? selectedPanel.dataset.overviewPanel : 'overall');
        })();
    </script>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\target-overview.blade.php ENDPATH**/ ?>