<?php

return [
    'binance' => [
        'label' => 'Binance review',
        'summary' => 'Compare the Spot and USDⓈ-M Futures fee schedules, check available pairs, and see how withdrawal fees and address controls work.',
        'view' => 'crypto-exchanges.binance',
        'articles' => [
            'spot-vs-usd-m-futures' => [
                'label' => 'Binance Spot and USDⓈ-M Futures',
                'title' => 'Binance Spot and USDⓈ-M Futures Compared',
                'summary' => 'Compare Binance Spot and USDⓈ-M Futures by asset, settlement, order size, and chart setup before choosing a Tradeless bot market.',
                'related' => [],
                'sections' => [
                    [
                        'heading' => 'Identify the asset or contract on the market screen',
                        'text' => 'A Binance Spot BTC/USDT order exchanges the two assets. A USDⓈ-M Futures order changes exposure to a contract whose collateral and settlement rules are specified by Binance. A perpetual contract also has a funding mechanism. Open the exact instrument in your account so you can check which rules and products apply there.',
                        'source' => ['Binance USDⓈ-M contract specifications', 'https://www.binance.com/en/support/faq/detail/360033161972'],
                    ],
                    [
                        'heading' => 'Check order filters and margin separately',
                        'text' => 'The minimum order value, quantity increment, and price increment may differ between the Spot pair and the Futures contract. Check these for the actual symbol. Futures margin is the collateral needed for the position. Estimate the position’s full value and the margin requirement separately when reviewing an intended bot size.',
                        'source' => ['Binance Futures margin requirements', 'https://www.binance.com/en/support/faq/detail/4f83b65d83654b5e933f85ef12bf769d'],
                    ],
                    [
                        'heading' => 'Match the Tradeless bot to the correct chart',
                        'text' => 'Compare the TradingView exchange, symbol, and market type with the connected account and bot settings in Tradeless. Check whether the selected account supports the intended market and direction. Once they match, use the dedicated connection test before enabling trading alerts.',
                    ],
                ],
            ],
        ],
    ],
    'bybit' => [
        'label' => 'Bybit review',
        'summary' => 'Check Bybit’s Spot and perpetual contract fees, how the Unified Trading Account works, and what to verify for your region.',
        'view' => 'crypto-exchanges.bybit',
        'articles' => [
            'unified-trading-account' => [
                'label' => 'Bybit Unified Trading Account',
                'title' => 'Bybit Unified Trading Account and Bot Setup Checks',
                'summary' => 'Understand Bybit’s Unified Trading Account, check available collateral and margin mode, and match the account to your Tradeless bot.',
                'related' => [],
                'sections' => [
                    [
                        'heading' => 'Confirm where the balance is available',
                        'text' => 'Bybit’s Unified Trading Account brings eligible Spot and derivatives products together. In the account screen, check which balance is available to trade and which assets qualify as collateral for a derivatives position. A wallet balance and the margin available for a new order can differ.',
                        'source' => ['Bybit Unified Trading Account FAQ', 'https://www.bybit.com/en/help-center/article/FAQ-Unified-Trading-Account'],
                    ],
                    [
                        'heading' => 'Review how the selected margin mode uses collateral',
                        'text' => 'Bybit offers different ways to allocate and calculate margin. Depending on the mode, positions may draw on a shared collateral pool or have margin assigned separately. Check the account’s active mode and eligibility for the specific product before sizing a bot or comparing its behavior with a backtest.',
                        'source' => ['Bybit guide to managing Unified Trading Account funds', 'https://www.bybit.com/en/help-center/article/How-to-Manage-Funds-in-Unified-Trading-Account'],
                    ],
                    [
                        'heading' => 'Verify the specific market in Tradeless',
                        'text' => 'Choose the Bybit account and the market type that match the TradingView chart. Check the API key permissions, the exact symbol, and whether the account has an existing position before enabling orders. If the bot is waiting for flat, review that state before relying on the next entry signal.',
                    ],
                ],
            ],
        ],
    ],
];
