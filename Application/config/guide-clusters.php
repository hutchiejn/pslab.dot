<?php

return [
    'crypto-exchanges' => [
        'heading' => 'Crypto exchange reviews',
        'hub_view' => 'crypto-exchanges.index',
        'guide_links' => [
            'tradingview-automation.index' => 'TradingView automation guides',
        ],
    ],
    'cryptocurrencies' => [
        'title' => 'Cryptocurrency Guides',
        'heading' => 'Cryptocurrency guides',
        'description' => 'Learn how Bitcoin, Ethereum, Solana, XRP, BNB, Dogecoin, stablecoins, and altcoins work and what to check before making a transfer or using a trading pair.',
        'intro' => 'Learn what each asset does, how its network handles transfers, and how to identify the right trading pair.',
        'hub_links' => [
            'crypto-exchanges.index' => 'Compare crypto exchanges',
            'trading-indicators.index' => 'Explore trading indicators',
        ],
        'guide_links' => [
            'crypto-exchanges.index' => 'Crypto exchange reviews',
        ],
    ],
    'trading-indicators' => [
        'title' => 'Trading Indicator Guides',
        'heading' => 'Trading indicator guides',
        'description' => 'Learn how RSI, MACD, moving averages, Bollinger Bands, Fibonacci retracement, Supertrend, and volume indicators work on TradingView.',
        'intro' => 'See what each indicator measures, try it on a TradingView chart, and understand where its signals can mislead.',
        'hub_links' => [
            'tools.tradingview-strategy-tester' => 'Analyze a TradingView backtest',
            'cryptocurrencies.index' => 'Explore cryptocurrency guides',
            'tradingview-automation.index' => 'Explore TradingView automation',
        ],
        'guide_links' => [
            'tools.tradingview-strategy-tester' => 'Analyze a TradingView backtest',
        ],
    ],
    'tradingview-automation' => [
        'title' => 'TradingView Automation Guides',
        'heading' => 'TradingView automation guides',
        'description' => 'Learn how to connect TradingView alerts to Tradeless, choose an alert type, verify webhook delivery, and troubleshoot automation.',
        'intro' => 'Follow an alert from TradingView to Tradeless. Check your chart and market, verify delivery, and review how the bot handles the signal before enabling trading.',
        'tutorial' => 'tradingview-integration-tutorial',
        'hub_links' => [
            'trading-indicators.index' => 'Explore trading indicators',
            'tools.tradingview-strategy-tester' => 'Analyze a TradingView backtest',
        ],
        'guide_links' => [
            'user.tutorials.tradingview' => 'Open the in-app TradingView tutorial (sign in)',
        ],
    ],
];
