<?php

return [
    'how-it-works' => [
        'label' => 'How TradingView automation works',
        'title' => 'How TradingView Automation Works with Tradeless',
        'summary' => 'Follow an alert from TradingView through the Tradeless webhook to the connected exchange, and learn where to verify each step.',
        'related' => ['webhook-troubleshooting', 'backtest-to-bot'],
        'sections' => [
            [
                'heading' => 'TradingView sends a message when the alert fires',
                'text' => 'TradingView evaluates the condition you selected for the running alert. When it fires, the webhook sends the configured message to the private URL you entered. Keep the URL and bot identifier private, and keep exchange API keys in the exchange-account settings in Tradeless.',
                'source' => ['TradingView webhook configuration guide', 'https://www.tradingview.com/support/solutions/43000529348-how-to-configure-webhook-alerts/'],
            ],
            [
                'heading' => 'Tradeless validates the alert and processes the action',
                'text' => 'Tradeless resolves the bot from its webhook URL and checks the message, including the bot identifier and the matching symbol. Eligible trading alerts are queued for processing. The bot’s status, position state, exchange permissions, and order rules still affect whether an order can be sent.',
            ],
            [
                'heading' => 'Check delivery, processing, and execution separately',
                'text' => 'Use TradingView’s alert log to confirm that the webhook was sent. Open the bot’s Recent Activity or View All Logs in Tradeless to see how it was handled. If an order is reported, verify the order and fill in the connected exchange account. An accepted or queued webhook only confirms the earlier step in that sequence.',
            ],
        ],
    ],
    'alert-types' => [
        'parent' => 'how-it-works',
        'label' => 'Choosing a TradingView alert type',
        'title' => 'TradingView Indicator Alerts and Strategy Order-Fill Alerts',
        'summary' => 'Choose the Tradeless template that matches indicator conditions, custom alerts, or strategy order fills, and verify the running TradingView alert.',
        'related' => ['connection-test', 'webhook-troubleshooting'],
        'sections' => [
            [
                'heading' => 'Send an explicit action with an indicator alert',
                'text' => 'If an indicator exposes named conditions, choose the entry or exit condition and its matching TradingView Native Template in the bot’s Setup Guide. If the script generates its message using alert(), verify that the generated message follows the same contract. Keep separate entry and exit intent so the bot receives the operation that corresponds to the alert.',
                'source' => ['TradingView guide to Pine Script alert types', 'https://www.tradingview.com/pine-script-docs/concepts/alerts/'],
            ],
            [
                'heading' => 'Use order fills for the strategy templates',
                'text' => 'The Strategy Message Template expects Tradeless action messages from the Pine strategy’s order-fill alerts. The Adaptive Strategy Order-Fill template reads changes in the strategy’s simulated position from a single order-fill stream. Choose Order fills only on the strategy alert and copy the corresponding template from the bot’s current Setup Guide.',
                'source' => ['TradingView alerts FAQ', 'https://www.tradingview.com/pine-script-docs/faq/alerts/'],
            ],
            [
                'heading' => 'Recreate alerts after changing the script or inputs',
                'text' => 'TradingView stores a snapshot of the script, inputs, chart symbol, and interval when the alert is created. If you change any of them, recreate the alert with the updated settings and retire the old alert. Verify the new connection before relying on the trading messages.',
            ],
        ],
    ],
    'connection-test' => [
        'parent' => 'how-it-works',
        'label' => 'Testing a webhook connection',
        'title' => 'How to Test a Tradeless Webhook Without Placing an Order',
        'summary' => 'Use the dedicated connection test, check the bot’s verification and activity, and know what a successful test confirms before enabling orders.',
        'related' => ['how-it-works', 'webhook-troubleshooting'],
        'sections' => [
            [
                'heading' => 'Use the dedicated connection-test example',
                'text' => 'In Tradeless, open the in-app TradingView tutorial and find Test safely before trading. Use its example with the explicit test action and the current values for the intended bot. Keep the bot disabled for the initial check. Manual Tests in the bot’s Setup Guide can show entry or close examples that carry trading actions, so check that the connection example says test before sending.',
            ],
            [
                'heading' => 'Verify the event on the intended bot',
                'text' => 'Look for the connection test in the bot’s Recent Activity or full logs. Check the recorded symbol, time, and result against the event you sent. A successful test verifies delivery and basic message validation. A disabled bot stays disabled after the test. On an active bot, the test can also check position synchronization with the exchange.',
            ],
            [
                'heading' => 'Check TradingView delivery when it sends the test',
                'text' => 'When the test is delivered through TradingView, enable its Webhook URL notification and review the Webhook status column in the alert log. TradingView requires two-factor authentication for webhook alerts. Keep your private endpoint and bot identifier out of screenshots, messages to support, and shared Pine code.',
                'source' => ['TradingView webhook setup and delivery help', 'https://www.tradingview.com/support/solutions/43000529348-how-to-configure-webhook-alerts/'],
            ],
        ],
    ],
    'symbol-and-market-matching' => [
        'parent' => 'how-it-works',
        'label' => 'Matching symbols and markets',
        'title' => 'Match TradingView Symbols to Tradeless Spot or Futures Bots',
        'summary' => 'Check the chart provider, market type, quote currency, and interval before connecting a TradingView alert to a Tradeless bot.',
        'related' => ['alert-types', 'webhook-troubleshooting'],
        'sections' => [
            [
                'heading' => 'Confirm the venue, instrument, and interval',
                'text' => 'Check the TradingView chart’s exchange, base and quote assets, Spot or Futures market, and interval. Compare them with the intended bot’s account and symbol. For example, a BTC/USDT Spot chart and a BTC/USDT perpetual chart track different instruments even when their ticker text is similar.',
                'source' => ['TradingView alert context and snapshots', 'https://www.tradingview.com/pine-script-docs/concepts/alerts/'],
            ],
            [
                'heading' => 'Check what Tradeless compares',
                'text' => 'Tradeless normalizes common symbol prefixes and the trailing .P before comparing the alert symbol with the bot’s symbol. The exchange account and market selected for the bot determine where and how it can execute. Review the chart and bot together to catch a Spot or Futures mismatch that normalized ticker text alone cannot reveal.',
            ],
            [
                'heading' => 'Verify supported directions and start-state',
                'text' => 'Spot bots support long and flat flows. Shorting and reversing require the applicable Futures setup. If activation detects an existing exchange position, Tradeless can wait for that position to clear before accepting new entries. Inspect the position state and resolve the setup before relying on a new signal.',
            ],
        ],
    ],
    'webhook-troubleshooting' => [
        'label' => 'Troubleshooting missing or rejected alerts',
        'title' => 'Troubleshoot TradingView Webhooks in Tradeless',
        'summary' => 'Find where a TradingView alert stopped by comparing the TradingView delivery log, the Tradeless bot event, and the exchange order history.',
        'related' => ['connection-test', 'symbol-and-market-matching'],
        'sections' => [
            [
                'heading' => 'Start with TradingView’s alert log',
                'text' => 'If the alert never fired, check that it is active, the condition matches your script, and you are looking at the chart interval used when it was created. If it fired, inspect Webhook status. For a delivery failure or an outdated alert, copy the bot’s current private URL from Setup Guide and verify the connection before sending a trading signal.',
                'source' => ['TradingView webhook delivery errors', 'https://www.tradingview.com/support/solutions/43000776894-what-do-errors-mean-when-sending-webhooks/'],
            ],
            [
                'heading' => 'Read the corresponding Tradeless event',
                'text' => 'Use the bot’s Recent Activity or View All Logs and match the event time and symbol. A validation error can point to a mismatched symbol, missing field, stale message, or unsupported action. An event still queued or processing may have a later outcome. A duplicate event can point back to the earlier attempt.',
            ],
            [
                'heading' => 'Check exchange state before taking another action',
                'text' => 'If the alert arrived and you cannot confirm the order outcome, check exchange orders and fills along with the bot’s position and execution logs. Hold off on resending a live signal while the first outcome is unknown. For support, provide the event time, status, and a redacted screenshot so private URLs and credentials stay private.',
            ],
        ],
    ],
    'backtest-to-bot' => [
        'label' => 'Going from backtest to bot',
        'title' => 'From a TradingView Backtest to a Tradeless Bot',
        'summary' => 'Compare simulated fills with bot rules, add realistic costs, verify the webhook connection, and review exchange state before enabling automation.',
        'related' => ['alert-types', 'symbol-and-market-matching'],
        'sections' => [
            [
                'heading' => 'Record the assumptions behind the backtest',
                'text' => 'TradingView strategy fills come from its broker emulator. Record the symbol, interval, test dates, order sizing, commissions, and slippage used in the report. Compare periods and inspect trade details, because a single performance figure can hide differences in fills and drawdowns.',
                'source' => ['TradingView broker emulator documentation', 'https://www.tradingview.com/support/solutions/43000786181-broker-emulator/'],
            ],
            [
                'heading' => 'Match the strategy’s actions to the bot’s rules',
                'text' => 'Review entries, exits, sizing, and whether the strategy adds to a position, takes partial exits, or flips direction. The connected exchange and the bot’s configured size, margin, and state govern actual orders. If you use Adaptive Strategy Order-Fill, keep it on one strategy stream and check its full-exit and supported direction rules before linking it.',
                'source' => ['TradingView strategy and backtesting guide', 'https://www.tradingview.com/pine-script-docs/concepts/strategies/'],
            ],
            [
                'heading' => 'Verify delivery and reconcile the account state',
                'text' => 'Use the connection test first and confirm the result in the bot’s logs. Before enabling trading, verify the correct market and account, whether the exchange is flat or the bot is waiting for flat, and how the bot will handle the next signal. If an exchange and market offer testnet in your setup, verify the workflow there before considering live execution.',
            ],
        ],
    ],
];
