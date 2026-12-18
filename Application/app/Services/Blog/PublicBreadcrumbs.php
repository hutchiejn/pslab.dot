<?php

namespace App\Services\Blog;

/** Short presentation labels only; canonical titles and URLs remain untouched. */
final class PublicBreadcrumbs
{
    private const LABELS = [
        '/cryptocurrencies' => 'Cryptocurrency',
        '/crypto-exchanges' => 'Exchanges',
        '/trading-indicators' => 'Indicators',
        '/tradingview-automation' => 'Automation',
        '/cryptocurrencies/bitcoin' => 'Bitcoin',
        '/cryptocurrencies/bitcoin/how-it-works' => 'Transactions',
        '/cryptocurrencies/bitcoin/mining' => 'Mining',
        '/cryptocurrencies/bitcoin/halving' => 'Halving',
        '/cryptocurrencies/bitcoin/wallets' => 'Wallets',
        '/cryptocurrencies/bitcoin/transaction-fees' => 'Transaction fees',
        '/cryptocurrencies/bitcoin/history' => 'Bitcoin history',
        '/cryptocurrencies/ethereum' => 'Ethereum',
        '/cryptocurrencies/ethereum/gas-fees' => 'Gas fees',
        '/cryptocurrencies/solana' => 'Solana',
        '/cryptocurrencies/solana/token-transfers' => 'Token transfers',
        '/cryptocurrencies/xrp' => 'XRP',
        '/cryptocurrencies/bnb' => 'BNB',
        '/cryptocurrencies/dogecoin' => 'Dogecoin',
        '/cryptocurrencies/stablecoins' => 'Stablecoins',
        '/cryptocurrencies/altcoins' => 'Altcoins',
        '/crypto-exchanges/binance' => 'Binance',
        '/crypto-exchanges/binance/spot-vs-usd-m-futures' => 'Spot vs. futures',
        '/crypto-exchanges/bybit' => 'Bybit',
        '/crypto-exchanges/bybit/unified-trading-account' => 'Unified account',
        '/trading-indicators/moving-averages' => 'Moving averages',
        '/trading-indicators/ema-and-sma' => 'EMA vs. SMA',
        '/trading-indicators/rsi' => 'RSI',
        '/trading-indicators/macd' => 'MACD',
        '/trading-indicators/bollinger-bands' => 'Bollinger Bands',
        '/trading-indicators/fibonacci-retracement' => 'Fibonacci retracement',
        '/trading-indicators/supertrend' => 'Supertrend',
        '/trading-indicators/volume-indicators' => 'Volume indicators',
        '/tradingview-automation/how-it-works' => 'Overview',
        '/tradingview-automation/alert-types' => 'Alert types',
        '/tradingview-automation/connection-test' => 'Webhook testing',
        '/tradingview-automation/symbol-and-market-matching' => 'Symbol matching',
        '/tradingview-automation/webhook-troubleshooting' => 'Troubleshooting',
        '/tradingview-automation/backtest-to-bot' => 'Backtest to bot',
    ];

    public static function label(array $item): string
    {
        $path = parse_url($item['item'] ?? '', PHP_URL_PATH);

        return self::LABELS[rtrim(is_string($path) ? $path : '', '/')] ?? $item['name'];
    }
}
