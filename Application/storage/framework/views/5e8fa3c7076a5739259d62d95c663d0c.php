<?php
    $isSpotWebhookBot = $isSpotWebhookBot ?? \App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($bot);
    $isReversalWebhookBot = !$isSpotWebhookBot && (string) ($bot->bot_type ?? '') === 'reversal';
    $webhookUrlFieldId = $webhookUrlFieldId ?? ('webhookUrl' . $bot->id);
    $tradingTemplateFieldId = $tradingTemplateFieldId ?? ('tradingTemplate' . $bot->id);
    $tradingTemplateToggleFieldId = $tradingTemplateToggleFieldId ?? ('tradingTemplateToggle' . $bot->id);
    $nativeTemplateFieldId = $nativeTemplateFieldId ?? ('nativeTradingTemplate' . $bot->id);
    $nativeTemplateToggleFieldId = $nativeTemplateToggleFieldId ?? ('nativeTradingTemplateToggle' . $bot->id);
    $nativeSignalFieldId = $nativeSignalFieldId ?? ('nativeTradingSignal' . $bot->id);
    $adaptiveTemplateFieldId = $adaptiveTemplateFieldId ?? ('adaptiveTradingTemplate' . $bot->id);
    $adaptiveTemplateToggleFieldId = $adaptiveTemplateToggleFieldId ?? ('adaptiveTradingTemplateToggle' . $bot->id);
    $pineStrategyStarterFieldId = $pineStrategyStarterFieldId ?? ('pineStrategyStarter' . $bot->id);
    $pineIndicatorStarterFieldId = $pineIndicatorStarterFieldId ?? ('pineIndicatorStarter' . $bot->id);
    $manualOpenFieldId = $manualOpenFieldId ?? ('manualOpenTemplate' . $bot->id);
    $manualOpenToggleFieldId = $manualOpenToggleFieldId ?? ('manualOpenTemplateToggle' . $bot->id);
    $manualCloseFieldId = $manualCloseFieldId ?? ('manualCloseTemplate' . $bot->id);
    $manualCloseToggleFieldId = $manualCloseToggleFieldId ?? ('manualCloseTemplateToggle' . $bot->id);
    $manualReversalStopFieldId = $manualReversalStopFieldId ?? ('manualReversalStopTemplate' . $bot->id);
    $manualReversalStopToggleFieldId = $manualReversalStopToggleFieldId ?? ('manualReversalStopTemplateToggle' . $bot->id);
    $manualDirectionFieldId = $manualDirectionFieldId ?? ('manualDirection' . $bot->id);
    $manualDirectionHelpId = $manualDirectionHelpId ?? ('manualDirectionHelp' . $bot->id);
    $sampleSymbol = $isSpotWebhookBot ? $bot->symbol : $bot->symbol . '.P';
    $tutorialCollapseId = 'tradingViewTutorial' . $bot->id;
    $tutorialExchangeName = strtoupper((string) optional(optional($bot->exchangeApiKey)->exchange)->name ?: 'YOUR EXCHANGE');
    $tutorialSymbolName = strtoupper((string) $sampleSymbol);
    $activeDirection = strtolower((string) optional($bot->activePosition)->type);
    $defaultDirection = in_array($activeDirection, ['long', 'short'], true)
        ? $activeDirection
        : 'long';
    $pineStrategyExitMessage = $isReversalWebhookBot ? 'Action: Long Exit Only' : 'Action: Long Exit';
    $nativeLongExitAction = $isReversalWebhookBot ? 'close_only' : 'close';
    $pineStrategyStarter = <<<PINE
//@version=6
strategy("PSLAB EMA Starter - Long Only", overlay = true, pyramiding = 0)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma) and strategy.position_size == 0
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma) and strategy.position_size > 0

if longEntry
    strategy.entry("Long", strategy.long, alert_message = "Action: Long Entry")

if longExit
    strategy.close("Long", alert_message = "{$pineStrategyExitMessage}")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")
PINE;
    $pineIndicatorStarter = <<<'PINE'
//@version=6
indicator("PSLAB EMA Alert Starter - Long Only", overlay = true)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma)
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma)

alertcondition(longEntry, "PSLAB Long Entry", "PSLAB Long Entry")
alertcondition(longExit, "PSLAB Long Exit", "PSLAB Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")
PINE;
    $nativeTemplate = json_encode([
        'format' => \App\Services\TradingBots\BotWebhookService::TRADINGVIEW_NATIVE_FORMAT,
        'alert_id' => 'native-open-long-{{timenow}}',
        'timestamp' => '{{timenow}}',
        'symbol' => '{{ticker}}',
        'action' => 'open',
        'position_type' => 'long',
        'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $adaptiveTemplate = json_encode([
        'format' => \App\Services\TradingBots\BotWebhookService::TRADINGVIEW_ADAPTIVE_FORMAT,
        'alert_id' => '{{strategy.order.id}}',
        'timestamp' => '{{timenow}}',
        'symbol' => '{{ticker}}',
        'side' => '{{strategy.order.action}}',
        'contracts' => '{{strategy.order.contracts}}',
        'fill_price' => '{{strategy.order.price}}',
        'previous_position' => '{{strategy.prev_market_position}}',
        'previous_position_size' => '{{strategy.prev_market_position_size}}',
        'current_position' => '{{strategy.market_position}}',
        'current_position_size' => '{{strategy.market_position_size}}',
        'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $manualOpenTemplate = json_encode([
        'alert_id' => 'manual-' . $defaultDirection . '-entry',
        'timestamp' => now()->toISOString(),
        'symbol' => $sampleSymbol,
        'message' => 'Action: ' . ucfirst($defaultDirection) . ' Entry',
        'side' => $defaultDirection === 'short' ? 'sell' : 'buy',
        'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $manualCloseTemplate = json_encode([
        'alert_id' => 'manual-' . $defaultDirection . '-close',
        'timestamp' => now()->toISOString(),
        'symbol' => $sampleSymbol,
        'message' => 'Action: ' . ucfirst($defaultDirection) . ' Exit',
        'side' => $defaultDirection === 'short' ? 'buy' : 'sell',
        'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $manualReversalStopTemplate = json_encode([
        'alert_id' => 'manual-' . $defaultDirection . '-close-only',
        'timestamp' => now()->toISOString(),
        'symbol' => $sampleSymbol,
        'message' => 'Action: ' . ucfirst($defaultDirection) . ' Exit Only',
        'side' => $defaultDirection === 'short' ? 'buy' : 'sell',
        'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $strategyTemplate = json_encode([
        'alert_id' => '{{strategy.order.id}}', 'timestamp' => '{{timenow}}',
        'symbol' => '{{ticker}}', 'message' => '{{strategy.order.alert_message}}',
        'side' => '{{strategy.order.action}}', 'webhook_id' => $bot->webhook_id,
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $quickExitTemplate = json_encode(array_replace(json_decode($nativeTemplate, true), [
        'alert_id' => 'native-' . $nativeLongExitAction . '-long-{{timenow}}',
        'action' => $nativeLongExitAction,
    ]), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $quickTemplates = [
        ['id' => 'quickEntry' . $bot->id, 'label' => 'Buy / Long', 'payload' => $nativeTemplate],
        ['id' => 'quickExit' . $bot->id, 'label' => 'Sell / Exit', 'payload' => $quickExitTemplate],
        ['id' => 'quickStrategy' . $bot->id, 'label' => 'Strategy', 'payload' => $strategyTemplate],
    ];
?>

<div
    class="bot-webhook-sidebar<?php echo e(($compactSidebar ?? false) ? ' bot-webhook-compact' : ''); ?>"
    data-bot-webhook-setup
    data-trading-template-field-id="<?php echo e($tradingTemplateFieldId); ?>"
    data-adaptive-template-field-id="<?php echo e($adaptiveTemplateFieldId); ?>"
    data-native-template-field-id="<?php echo e($nativeTemplateFieldId); ?>"
    data-native-signal-field-id="<?php echo e($nativeSignalFieldId); ?>"
    data-manual-open-field-id="<?php echo e($manualOpenFieldId); ?>"
    data-manual-close-field-id="<?php echo e($manualCloseFieldId); ?>"
    data-manual-reversal-stop-field-id="<?php echo e($manualReversalStopFieldId); ?>"
    data-manual-direction-field-id="<?php echo e($manualDirectionFieldId); ?>"
    data-manual-direction-help-id="<?php echo e($manualDirectionHelpId); ?>"
    data-sample-symbol="<?php echo e($sampleSymbol); ?>"
    data-webhook-id="<?php echo e($bot->webhook_id); ?>"
    data-is-spot-bot="<?php echo e($isSpotWebhookBot ? 'true' : 'false'); ?>">
    <?php if($compactSidebar ?? false): ?>
        <div class="bot-webhook-quick">
            <div class="bot-webhook-quick-heading"><span>Alert Message (JSON Payload)</span><span class="bot-muted">Native / Strategy</span></div>
            <div class="nav bot-webhook-quick-tabs" role="tablist" aria-label="Webhook payload examples">
                <?php $__currentLoopData = $quickTemplates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $template): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <button type="button" id="<?php echo e($template['id']); ?>Tab" class="nav-link<?php echo e($index === 0 ? ' active' : ''); ?>" data-bs-toggle="tab" data-bs-target="#<?php echo e($template['id']); ?>Pane" role="tab" aria-controls="<?php echo e($template['id']); ?>Pane" aria-selected="<?php echo e($index === 0 ? 'true' : 'false'); ?>"><?php echo e($template['label']); ?></button>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
            <div class="tab-content bot-webhook-quick-code">
                <?php $__currentLoopData = $quickTemplates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $template): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div id="<?php echo e($template['id']); ?>Pane" class="tab-pane<?php echo e($index === 0 ? ' show active' : ''); ?>" role="tabpanel" aria-labelledby="<?php echo e($template['id']); ?>Tab">
                        <div class="bot-webhook-quick-tools">
                            <button type="button" class="btn btn-light btn-sm bot-copy" data-copy-target="<?php echo e($template['id']); ?>">Copy JSON</button>
                            <button type="button" class="btn btn-light btn-sm" data-template-toggle-target="<?php echo e($template['id']); ?>" aria-label="Reveal <?php echo e($template['label']); ?> JSON"><span data-template-toggle-label>Show</span></button>
                        </div>
                        <textarea id="<?php echo e($template['id']); ?>" class="form-control font-monospace bot-code-box" rows="9" readonly data-webhook-quick-template aria-label="<?php echo e($template['label']); ?> JSON"><?php echo e($template['payload']); ?></textarea>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </div>
        <details class="bot-detail-disclosure bot-webhook-templates-panel mt-3" id="botWebhookTemplatesDisclosure" data-bot-webhook-templates>
            <summary class="bot-detail-disclosure-summary">
                <span>Webhook URL &amp; TradingView templates</span>
                <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
            </summary>
            <div class="bot-detail-disclosure-content">
    <?php endif; ?>
    <div class="bot-webhook-section">
        <details class="bot-detail-disclosure bot-tutorial-guide" id="<?php echo e($tutorialCollapseId); ?>" data-tradingview-tutorial>
            <summary class="bot-detail-disclosure-summary">
                <span>TradingView Setup Tutorial</span>
                <span class="bot-detail-disclosure-aside"><i class="fas fa-chevron-down" aria-hidden="true"></i></span>
            </summary>
                <div class="bot-detail-disclosure-content">
                    <div data-tradingview-custom-strategy-guide>
                        <p class="form-text mt-0 mb-3">Match your chart to this bot, then connect an alert using the private URL and a template below.</p>

                        <div class="mb-3">
                            <div class="fw-semibold mb-2">Connection checklist</div>
                            <ol class="mb-0 ps-3">
                                <li class="mb-2">Sign up for TradingView or sign in to your existing account.</li>
                                <li class="mb-2">Open your strategy settings and confirm it is running on <strong><?php echo e($tutorialExchangeName); ?></strong> with the symbol <strong><?php echo e($tutorialSymbolName); ?></strong>.</li>
                                <li class="mb-2">Use a TradingView plan that supports webhooks so alerts can send automated payloads.</li>
                                <li class="mb-2">Review the <strong>Inputs</strong> tab and configure your own entry, exit, take-profit, stop-loss, and other strategy conditions.</li>
                                <li class="mb-2">Review the <strong>Properties</strong> tab and make sure your order sizing matches the risk setup you want this bot to follow.</li>
                                <li>Create the TradingView alert and use the private Webhook URL with either the current Strategy Message Template or the optional TradingView Native template below.</li>
                            </ol>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold mb-2">Current Tradeless strategy contract</div>
                            <p class="form-text mt-0 mb-2">Keep the Message Template below unchanged. It uses TradingView strategy placeholders and sends these values to Tradeless:</p>
                            <ul class="mb-2 ps-3">
                                <li><code>alert_id</code> - <code>{{strategy.order.id}}</code>, the TradingView strategy order identifier.</li>
                                <li><code>timestamp</code> - <code>{{timenow}}</code>, used with <code>alert_id</code> for duplicate protection.</li>
                                <li><code>symbol</code> - <code>{{ticker}}</code>, which must resolve to this bot's configured symbol after normalization.</li>
                                <li><code>message</code> - <code>{{strategy.order.alert_message}}</code>, the supported Tradeless action phrase.</li>
                                <li><code>side</code> - <code>{{strategy.order.action}}</code>, which must agree with the action message.</li>
                                <li><code>webhook_id</code> - this bot's identifier and it must match the receiving bot.</li>
                            </ul>
                            <p class="form-text mb-0">This current template is strategy-specific because it relies on <code>strategy.order.*</code> placeholders. The optional TradingView Native template below accepts explicit action and direction fields without those strategy-only placeholders.</p>
                        </div>

                        <div class="mb-3" data-tradingview-pine-starter-guide>
                            <div class="fw-semibold mb-2">Pine Script v6 starter examples</div>
                            <div class="alert alert-warning py-2 mb-3">
                                <strong class="d-block mb-1">Reference integration examples only</strong>
                                <span>These EMA examples show the integration, not a trading recommendation. Use your own tested signal logic and keep the supported action contract.</span>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold mb-2">Strategy starter (long-only)</label>
                                <textarea id="<?php echo e($pineStrategyStarterFieldId); ?>" class="form-control font-monospace bot-code-box" rows="18" readonly><?php echo e($pineStrategyStarter); ?></textarea>
                                <div class="d-flex justify-content-end mt-2">
                                    <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($pineStrategyStarterFieldId); ?>">Copy Strategy Starter</button>
                                </div>
                                <p class="form-text mb-0 mt-2">This sample waits for confirmed bars, keeps <code>pyramiding = 0</code>, and uses order-fill <code>alert_message</code> values supported by the current Strategy Message Template. <?php if($isReversalWebhookBot): ?> Its long exit uses <code>Action: Long Exit Only</code> so the example stays flat instead of auto-flipping. <?php else: ?> Its long exit uses <code>Action: Long Exit</code>. <?php endif; ?></p>
                            </div>

                            <div class="mb-0">
                                <label class="form-label fw-semibold mb-2">Indicator starter (long-only)</label>
                                <textarea id="<?php echo e($pineIndicatorStarterFieldId); ?>" class="form-control font-monospace bot-code-box" rows="16" readonly><?php echo e($pineIndicatorStarter); ?></textarea>
                                <div class="d-flex justify-content-end mt-2">
                                    <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($pineIndicatorStarterFieldId); ?>">Copy Indicator Starter</button>
                                </div>
                                <p class="form-text mb-0 mt-2">Two alert conditions; contains no Tradeless webhook ID. Keep the private ID in the Native alert message.</p>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold mb-2">Supported strategy messages</div>
                            <p class="form-text mt-0 mb-2">Set each strategy order alert message to a supported action phrase. Tradeless derives the action and position direction from <code>message</code>; the resolved <code>side</code> must match it.</p>
                            <ul class="mb-2 ps-3">
                                <li><code>Action: Long Entry</code> - expected side: <code>buy</code>.</li>
                                <li><code>Action: Long Exit</code> - expected side: <code>sell</code>.</li>
                                <?php if (! ($isSpotWebhookBot)): ?>
                                    <li><code>Action: Short Entry</code> - expected side: <code>sell</code>.</li>
                                    <li><code>Action: Short Exit</code> - expected side: <code>buy</code>.</li>
                                <?php endif; ?>
                                <?php if($isReversalWebhookBot): ?>
                                    <li><code>Action: Long Exit Only</code> / <code>Action: Short Exit Only</code> - close and stay flat.</li>
                                    <li><code>Action: Long Reverse</code> / <code>Action: Short Reverse</code> - explicit reversal signals.</li>
                                <?php endif; ?>
                            </ul>
                            <?php if($isSpotWebhookBot): ?>
                                <p class="form-text mb-0">Spot bots accept long-entry and long-exit signals only; short and reverse signals are rejected.</p>
                            <?php elseif($isReversalWebhookBot): ?>
                                <p class="form-text mb-0">For this reversal bot, a normal Exit closes the current position and can auto-open the opposite side after cooldown. Use Exit Only when you want to close and remain flat.</p>
                            <?php else: ?>
                                <p class="form-text mb-0">For this one-way bot, use Long/Short Entry and Exit signals. Reverse and Exit Only signals are rejected.</p>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold mb-2">Position and Scale-In rules</div>
                            <ul class="mb-2 ps-3">
                                <?php if($isSpotWebhookBot): ?>
                                    <li>An Entry while flat can open a Long position when the bot and exchange are ready.</li>
                                <?php else: ?>
                                    <li>An Entry while flat can open the matching Long or Short position when the bot and exchange are ready.</li>
                                <?php endif; ?>
                                <li>An Exit must match the active position direction. An Exit while flat is rejected.</li>
                                <li>While Tradeless is reconciling inherited or unresolved exchange state, new entries can be blocked until the bot is safe to trade.</li>
                            </ul>
                            <?php if((bool) $bot->scale_in_enabled && (float) $bot->scale_in_value > 0): ?>
                                <p class="form-text mb-0"><strong>Scale-In is configured:</strong> a same-direction Entry received while that direction is already open can be converted internally to Scale-In. Keep sending the normal Entry message; do not invent a separate external Scale-In action.</p>
                            <?php else: ?>
                                <p class="form-text mb-0"><strong>No eligible Scale-In is configured:</strong> a same-direction Entry will not be used to increase the current exposure.</p>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold mb-2">Symbol and duplicate protection</div>
                            <ul class="mb-0 ps-3">
                                <li class="mb-2"><code>symbol</code> is required. Tradeless normalizes common TradingView formatting such as an exchange prefix and a trailing <code>.P</code>, then compares the result with this bot's symbol.</li>
                                <li>Keep a stable <code>alert_id</code> for each TradingView strategy order and send <code>{{timenow}}</code>. Duplicate protection uses <code>alert_id + timestamp</code> together.</li>
                            </ul>
                        </div>

                        <div class="mb-3" data-tradingview-end-to-end-workflow>
                            <div class="fw-semibold mb-2">End-to-end alert creation</div>

                            <div class="fw-semibold small mb-1">Strategy / order-fill workflow</div>
                            <ol class="mb-3 ps-3">
                                <li class="mb-2">Add one strategy to the matching TradingView chart. Use the Adaptive Strategy Order-Fill template when the strategy does not provide Tradeless <code>alert_message</code> values.</li>
                                <li class="mb-2">Create an alert from the strategy and select <strong>Order fills only</strong> so the webhook follows executed strategy orders rather than merely-created orders.</li>
                                <li class="mb-2">Paste this bot's private Webhook URL and either the existing <strong>Message Template</strong> or the new <strong>Adaptive Strategy Order-Fill</strong> template below.</li>
                                <li>After changing strategy code or Inputs, recreate the TradingView alert so its server-side copy uses the updated strategy settings.</li>
                            </ol>

                            <div class="fw-semibold small mb-1">Indicator / Native workflow</div>
                            <ol class="mb-3 ps-3">
                                <li class="mb-2">Add the indicator to the matching chart, then create separate TradingView alerts for <strong>PSLAB Long Entry</strong> and <strong>PSLAB Long Exit</strong>.</li>
                                <li class="mb-2">Choose <strong>Once Per Bar Close</strong>. The starter conditions also use confirmed bars so they do not intentionally fire intrabar.</li>
                                <li class="mb-2">Paste this bot's private Webhook URL into each alert.</li>
                                <li class="mb-2">For Long Entry, copy the Native template and keep <code>action = open</code> with <code>position_type = long</code>. Give the alert a stable entry-specific <code>alert_id</code> prefix.</li>
                                <li>For Long Exit, copy the Native template, keep <code>position_type = long</code>, and change <code>action</code> to <code><?php echo e($nativeLongExitAction); ?></code>. Give the alert a separate exit-specific <code>alert_id</code> prefix.</li>
                            </ol>

                            <?php if($manualTestPayloadsEnabled ?? true): ?>
                                <p class="form-text mb-2">Use the Manual Tests section below when you need explicit sample JSON. TradingView placeholders are for TradingView alerts and must not be left unresolved in a manually posted request.</p>
                            <?php else: ?>
                                <p class="form-text mb-2">When testing outside TradingView, send explicit values. TradingView placeholders must not be left unresolved in a manually posted request.</p>
                            <?php endif; ?>
                            <p class="form-text mb-0"><strong>Before live automation:</strong> run the Native connection test, resolve every rejection, and confirm the bot/exchange position state matches what the Pine logic expects. These starters intentionally do not demonstrate Scale-In or cross-direction switching.</p>
                        </div>

                        <div>
                            <div class="fw-semibold mb-2">Common webhook rejections</div>
                            <ul class="mb-0 ps-3">
                                <li class="mb-2">Missing <code>alert_id</code>, <code>timestamp</code>, <code>symbol</code>, <code>side</code>, <code>webhook_id</code>, or an empty <code>message</code>.</li>
                                <li class="mb-2">Webhook ID or symbol does not match this bot, or a TradingView placeholder was sent without being resolved.</li>
                                <li class="mb-2">The action message and resolved side disagree.</li>
                                <li class="mb-2">An Entry arrives while a position is already open without an eligible Scale-In, or an Exit arrives while no position is open.</li>
                                <?php if($isSpotWebhookBot): ?>
                                    <li>Short or reverse signals are not supported by Spot bots.</li>
                                <?php elseif($isReversalWebhookBot): ?>
                                    <li>Exit, Exit Only, and Reverse signals must match the active position direction and state.</li>
                                <?php else: ?>
                                    <li>Reverse and Exit Only are available only to reversal bots.</li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
        </details>
        <a class="btn btn-light btn-sm mt-2" href="<?php echo e(route('user.tutorials.tradingview')); ?>">Full Tutorial <i class="fas fa-arrow-up-right-from-square ms-1" aria-hidden="true"></i></a>
    </div>

    <div class="bot-webhook-section">
        <h6 class="bot-webhook-heading"><?php echo e($webhookLabel ?? 'Webhook URL'); ?></h6>
        <div class="bot-copy-row">
            <input id="<?php echo e($webhookUrlFieldId); ?>" class="form-control font-monospace bot-copy-field" value="<?php echo e(route('tradingview-bots.webhook', $bot->webhook_url)); ?>" readonly>
            <button class="btn btn-light bot-copy" type="button" data-copy-target="<?php echo e($webhookUrlFieldId); ?>">Copy</button>
        </div>
    </div>

    <div class="bot-webhook-section">
        <h6 class="bot-webhook-heading mt-3 mb-2"><?php echo e($tradingTemplateLabel ?? 'Message Template'); ?></h6>
        <textarea id="<?php echo e($tradingTemplateFieldId); ?>" class="form-control font-monospace bot-code-box" rows="6" readonly><?php echo e($strategyTemplate); ?></textarea>
        <div class="d-flex justify-content-end gap-2 mt-2">
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($tradingTemplateFieldId); ?>">Copy Template</button>
            <button
                id="<?php echo e($tradingTemplateToggleFieldId); ?>"
                class="btn btn-light btn-sm"
                type="button"
                title="Show template"
                data-template-toggle-target="<?php echo e($tradingTemplateFieldId); ?>">
                <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                <span data-template-toggle-label>Show</span>
            </button>
        </div>
    </div>

    <div class="bot-webhook-section" data-tradingview-adaptive-template>
        <h6 class="bot-webhook-heading mt-3 mb-2">Adaptive Strategy Order-Fill <span class="badge bg-secondary ms-1">Strategy only</span></h6>
        <p class="form-text mt-0 mb-2">For one strategy's order-fill stream. Position changes determine entry, full exit, configured Scale-In, or reversal.</p>
        <textarea id="<?php echo e($adaptiveTemplateFieldId); ?>" class="form-control font-monospace bot-code-box" rows="14" readonly><?php echo e($adaptiveTemplate); ?></textarea>
        <div class="d-flex justify-content-end gap-2 mt-2">
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($adaptiveTemplateFieldId); ?>">Copy Adaptive Template</button>
            <button
                id="<?php echo e($adaptiveTemplateToggleFieldId); ?>"
                class="btn btn-light btn-sm"
                type="button"
                title="Show template"
                data-template-toggle-target="<?php echo e($adaptiveTemplateFieldId); ?>">
                <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                <span data-template-toggle-label>Show</span>
            </button>
        </div>
        <ul class="form-text mt-2 mb-0 ps-3">
            <li>Bot investment, leverage, margin, and Scale-In settings control order size.</li>
            <li>No partial exits. Direction flips require a Futures Reversal bot.</li>
            <li>Spot supports Long/Flat only; new entries require a flat exchange balance.</li>
            <li>Use one strategy stream. Do not mix strategies or indicator alerts.</li>
        </ul>
    </div>

    <div class="bot-webhook-section" data-tradingview-native-template>
        <h6 class="bot-webhook-heading mt-3 mb-2">TradingView Native Template <span class="badge bg-secondary ms-1">Optional</span></h6>
        <p class="form-text mt-0 mb-2">Explicit JSON for custom alerts and indicators.</p>
        <div class="mb-3" data-native-signal-selector>
            <label class="form-label fw-semibold" for="<?php echo e($nativeSignalFieldId); ?>">TradingView Alert Condition</label>
            <select id="<?php echo e($nativeSignalFieldId); ?>" class="form-select">
                <option value="open|long">Long Entry — Open Long</option>
                <option value="close|long">Long Exit — <?php echo e($isReversalWebhookBot ? 'Reverse to Short' : 'Close Long'); ?></option>
                <?php if($isReversalWebhookBot): ?>
                    <option value="close_only|long">Long Exit Only — Close and Stay Flat</option>
                    <option value="reverse|long">Long Reverse — Reverse to Short</option>
                <?php endif; ?>
                <?php if (! ($isSpotWebhookBot)): ?>
                    <option value="open|short">Short Entry — Open Short</option>
                    <option value="close|short">Short Exit — <?php echo e($isReversalWebhookBot ? 'Reverse to Long' : 'Close Short'); ?></option>
                    <?php if($isReversalWebhookBot): ?>
                        <option value="close_only|short">Short Exit Only — Close and Stay Flat</option>
                        <option value="reverse|short">Short Reverse — Reverse to Long</option>
                    <?php endif; ?>
                <?php endif; ?>
            </select>
            <div class="form-text mt-1">Copy one payload per condition. Do not reuse an Entry message for an Exit alert.</div>
        </div>
        <textarea id="<?php echo e($nativeTemplateFieldId); ?>" class="form-control font-monospace bot-code-box" rows="9" readonly><?php echo e($nativeTemplate); ?></textarea>
        <div class="d-flex justify-content-end gap-2 mt-2">
            <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($nativeTemplateFieldId); ?>">Copy Selected Native Template</button>
            <button
                id="<?php echo e($nativeTemplateToggleFieldId); ?>"
                class="btn btn-light btn-sm"
                type="button"
                title="Show template"
                data-template-toggle-target="<?php echo e($nativeTemplateFieldId); ?>">
                <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                <span data-template-toggle-label>Show</span>
            </button>
        </div>
        <ul class="form-text mt-2 mb-0 ps-3">
            <li>Keep <code>format: <?php echo e(\App\Services\TradingBots\BotWebhookService::TRADINGVIEW_NATIVE_FORMAT); ?></code>. Actions: <code>open</code>, <code>close</code>, <code>close_only</code>, <code>reverse</code>, <code>test</code>.</li>
            <li>Set <code>position_type</code> to <code>long</code> or <code>short</code>. Spot rejects shorts and reversals.</li>
            <li><code>side</code> is optional; if supplied, it must match action and direction.</li>
            <li>Use a stable <code>alert_id</code> prefix per condition. Same-second events need unique Pine IDs.</li>
        </ul>
    </div>

    <?php if($manualTestPayloadsEnabled ?? true): ?>
        <div class="bot-webhook-section">
            <h6 class="bot-webhook-heading mb-2">Manual Tests</h6>
            <?php if (! ($isSpotWebhookBot)): ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Manual Test Direction</label>
                    <select id="<?php echo e($manualDirectionFieldId); ?>" class="form-select">
                        <option value="long" <?php echo e($defaultDirection === 'long' ? 'selected' : ''); ?>>Long</option>
                        <option value="short" <?php echo e($defaultDirection === 'short' ? 'selected' : ''); ?>>Short</option>
                    </select>
                    <div id="<?php echo e($manualDirectionHelpId); ?>" class="form-text mt-1">Sets the direction for both test messages.</div>
                </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label fw-semibold mb-2">Webhook Test Template</label>
                <textarea id="<?php echo e($manualOpenFieldId); ?>" class="form-control font-monospace bot-code-box" rows="8" readonly><?php echo e($manualOpenTemplate); ?></textarea>
                <div class="d-flex justify-content-end gap-2 mt-2">
                    <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($manualOpenFieldId); ?>">Copy Test Template</button>
                    <button
                        id="<?php echo e($manualOpenToggleFieldId); ?>"
                        class="btn btn-light btn-sm"
                        type="button"
                        title="Show template"
                        data-template-toggle-target="<?php echo e($manualOpenFieldId); ?>">
                        <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                        <span data-template-toggle-label>Show</span>
                    </button>
                </div>
            </div>

            <div class="mb-0">
                <label class="form-label fw-semibold mb-2"><?php echo e($isReversalWebhookBot ? 'Manual Reversal Close JSON' : 'Manual Close Test JSON'); ?></label>
                <textarea id="<?php echo e($manualCloseFieldId); ?>" class="form-control font-monospace bot-code-box" rows="8" readonly><?php echo e($manualCloseTemplate); ?></textarea>
                <div class="d-flex justify-content-end gap-2 mt-2">
                    <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($manualCloseFieldId); ?>">Copy Close JSON</button>
                    <button
                        id="<?php echo e($manualCloseToggleFieldId); ?>"
                        class="btn btn-light btn-sm"
                        type="button"
                        title="Show template"
                        data-template-toggle-target="<?php echo e($manualCloseFieldId); ?>">
                        <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                        <span data-template-toggle-label>Show</span>
                    </button>
                </div>
                <?php if($isReversalWebhookBot): ?>
                    <div class="form-text mt-2">Reversal close flips direction after cooldown.</div>
                <?php endif; ?>
            </div>

            <?php if($isReversalWebhookBot): ?>
                <div class="mt-3">
                    <label class="form-label fw-semibold mb-2">Manual Reversal Stop Close JSON</label>
                    <textarea id="<?php echo e($manualReversalStopFieldId); ?>" class="form-control font-monospace bot-code-box" rows="8" readonly><?php echo e($manualReversalStopTemplate); ?></textarea>
                    <div class="d-flex justify-content-end gap-2 mt-2">
                        <button class="btn btn-light btn-sm bot-copy" type="button" data-copy-target="<?php echo e($manualReversalStopFieldId); ?>">Copy Stop Close JSON</button>
                        <button
                            id="<?php echo e($manualReversalStopToggleFieldId); ?>"
                            class="btn btn-light btn-sm"
                            type="button"
                            title="Show template"
                            data-template-toggle-target="<?php echo e($manualReversalStopFieldId); ?>">
                            <i class="fas fa-eye me-1" data-template-toggle-icon></i>
                            <span data-template-toggle-label>Show</span>
                        </button>
                    </div>
                    <div class="form-text mt-2">Closes the reversal position without reopening.</div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="bot-webhook-section bot-webhook-notes">
        <h6 class="bot-webhook-heading mb-2">Notes</h6>
        <div class="form-text mb-2">Use stable IDs (<code>{{strategy.order.id}}</code> for Strategy; an alert-specific prefix for Native) and <code>timestamp: {{timenow}}</code>. Duplicate checks use both ID and timestamp.</div>
        <div class="alert alert-warning mt-0 mb-0">
            <strong class="d-block mb-1">Webhook flow</strong>
            <span class="d-block">Active bots process valid alerts sent to this private URL.</span>
        </div>
    </div>
    <?php if($compactSidebar ?? false): ?></div></details><?php endif; ?>
</div>

<?php if (! $__env->hasRenderedOnce('fda4dd74-c776-4a41-9207-bbfda15d8889')): $__env->markAsRenderedOnce('fda4dd74-c776-4a41-9207-bbfda15d8889'); ?>
    <?php $__env->startPush('scripts'); ?>
        <script src="<?php echo e(asset('assets/extra/js/trading-bot-webhook-setup.js')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/js/trading-bot-webhook-setup.js'))); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\partials\trading-bots\webhook-setup.blade.php ENDPATH**/ ?>