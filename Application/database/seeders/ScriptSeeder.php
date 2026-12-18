<?php

namespace Database\Seeders;

use App\Models\Script;
use App\Models\ScriptCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ScriptSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ensure we have categories first
        $trendFollowingCategory = ScriptCategory::firstOrCreate(
            ['slug' => 'trend-following'],
            ['name' => 'Trend Following', 'description' => 'Strategies that follow market trends']
        );

        $meanReversionCategory = ScriptCategory::firstOrCreate(
            ['slug' => 'mean-reversion'],
            ['name' => 'Mean Reversion', 'description' => 'Strategies based on price returning to average']
        );

        $momentumCategory = ScriptCategory::firstOrCreate(
            ['slug' => 'momentum'],
            ['name' => 'Momentum', 'description' => 'Strategies based on price momentum']
        );

        $scripts = [
            [
                'name' => 'BTC Trend Master Pro',
                'category_id' => $trendFollowingCategory->id,
                'market_id' => null,
                'type' => 'strategy',
                'short_description' => 'Advanced Bitcoin trend following strategy with high win rate',
                'description' => '<p>This strategy uses advanced trend detection algorithms to identify and capitalize on Bitcoin price movements. It combines multiple timeframe analysis with volume confirmation for optimal entry and exit points.</p><p><strong>Key Features:</strong></p><ul><li>Multi-timeframe trend analysis</li><li>Volume-based confirmation</li><li>Dynamic stop-loss management</li><li>Risk-reward optimization</li></ul>',
                'thumbnail' => null,
                'preview_image' => null,
                'screenshots' => null,
                'instrument' => 'BTCUSDT',
                'timeframe' => '4h',
                'order_size' => '10',
                'leverage' => '3',
                'upload_path' => null,
                'original_filename' => null,
                'backtesting_info' => 'Backtested on 2 years of historical data with consistent results',
                'tradingview_script_url' => 'https://www.tradingview.com/script/example-trend-following/',
                'analysis_data' => null,
                'chart_url' => null,
                'is_paid' => 1,
                'is_enabled' => 1,
                'features' => json_encode(['Trend Detection', 'Volume Analysis', 'Risk Management', 'Multi-Timeframe']),
                'performance_summary' => null,
                'settings' => json_encode(['stop_loss' => 2.5, 'take_profit' => 5.0, 'trailing_stop' => true]),
                'coins' => json_encode(['BTC', 'ETH']),
                'total_trades' => 245,
                'wins' => 172,
                'losses' => 73,
                'win_rate' => 70.20,
                'average_trade_duration' => 0.77, // ~18.5 hours in days
                'highest_holding_position' => 5,
                'profit_factor' => 2.45,
                'max_drawdown_percent' => 12.5,
                'longest_no_profit_streak' => 5,
                'longest_profitable_streak' => 12,
                'default_performance' => json_encode([
                    'total_profit' => 45.8,
                    'monthly_return' => 3.82,
                    'sharpe_ratio' => 1.85
                ]),
                'backtest_data_updated_at' => now()->subDays(7),
                'overall_profit' => 45.8,
                'return_on_initial_capital' => 45.8,
                'average_profit' => 2.15,
                'created_at' => now()->subDays(90),
                'updated_at' => now()->subDays(7),
            ],
            [
                'name' => 'ETH Scalper Elite',
                'category_id' => $momentumCategory->id,
                'market_id' => null,
                'type' => 'strategy',
                'short_description' => 'High-frequency Ethereum scalping strategy for quick profits',
                'description' => '<p>Designed for traders who prefer quick in-and-out trades, this strategy identifies short-term momentum shifts in Ethereum price action.</p><p><strong>Perfect for:</strong></p><ul><li>Active traders</li><li>Short-term profit taking</li><li>High volatility markets</li><li>Quick decision making</li></ul>',
                'thumbnail' => null,
                'preview_image' => null,
                'screenshots' => null,
                'instrument' => 'ETHUSDT',
                'timeframe' => '15m',
                'order_size' => '15',
                'leverage' => '5',
                'upload_path' => null,
                'original_filename' => null,
                'backtesting_info' => 'Tested across multiple market conditions with positive results',
                'tradingview_script_url' => 'https://www.tradingview.com/script/example-momentum/',
                'analysis_data' => null,
                'chart_url' => null,
                'is_paid' => 1,
                'is_enabled' => 1,
                'features' => json_encode(['Scalping', 'Quick Trades', 'Momentum Detection', 'High Frequency']),
                'performance_summary' => null,
                'settings' => json_encode(['stop_loss' => 1.0, 'take_profit' => 1.5, 'max_trades_per_day' => 20]),
                'coins' => json_encode(['ETH', 'BNB']),
                'total_trades' => 892,
                'wins' => 589,
                'losses' => 303,
                'win_rate' => 66.03,
                'average_trade_duration' => 0.10, // ~2.3 hours in days
                'highest_holding_position' => 3,
                'profit_factor' => 1.95,
                'max_drawdown_percent' => 8.2,
                'longest_no_profit_streak' => 7,
                'longest_profitable_streak' => 15,
                'default_performance' => json_encode([
                    'total_profit' => 38.5,
                    'monthly_return' => 3.21,
                    'sharpe_ratio' => 1.65
                ]),
                'backtest_data_updated_at' => now()->subDays(5),
                'overall_profit' => 38.5,
                'return_on_initial_capital' => 38.5,
                'average_profit' => 1.85,
                'created_at' => now()->subDays(75),
                'updated_at' => now()->subDays(5),
            ],
            [
                'name' => 'Altcoin Mean Reversion',
                'category_id' => $meanReversionCategory->id,
                'market_id' => null,
                'type' => 'strategy',
                'short_description' => 'Capitalize on altcoin price corrections and reversals',
                'description' => '<p>This mean reversion strategy identifies oversold and overbought conditions in altcoin markets, taking advantage of price corrections back to the mean.</p><p><strong>Strategy Highlights:</strong></p><ul><li>RSI-based entry signals</li><li>Bollinger Band confirmation</li><li>Multiple altcoin support</li><li>Conservative risk management</li></ul>',
                'thumbnail' => null,
                'preview_image' => null,
                'screenshots' => null,
                'instrument' => 'ADAUSDT',
                'timeframe' => '1h',
                'order_size' => '20',
                'leverage' => '2',
                'upload_path' => null,
                'original_filename' => null,
                'backtesting_info' => 'Proven performance across 50+ altcoins',
                'tradingview_script_url' => 'https://www.tradingview.com/script/example-rsi-divergence/',
                'analysis_data' => null,
                'chart_url' => null,
                'is_paid' => 0,
                'is_enabled' => 1,
                'features' => json_encode(['Mean Reversion', 'RSI Signals', 'Bollinger Bands', 'Multi-Coin']),
                'performance_summary' => null,
                'settings' => json_encode(['rsi_oversold' => 30, 'rsi_overbought' => 70, 'bb_period' => 20]),
                'coins' => json_encode(['ADA', 'DOT', 'LINK', 'UNI']),
                'total_trades' => 456,
                'wins' => 301,
                'losses' => 155,
                'win_rate' => 65.99,
                'average_trade_duration' => 0.53, // ~12.8 hours in days
                'highest_holding_position' => 4,
                'profit_factor' => 2.15,
                'max_drawdown_percent' => 15.3,
                'longest_no_profit_streak' => 6,
                'longest_profitable_streak' => 10,
                'default_performance' => json_encode([
                    'total_profit' => 32.4,
                    'monthly_return' => 2.70,
                    'sharpe_ratio' => 1.45
                ]),
                'backtest_data_updated_at' => now()->subDays(10),
                'overall_profit' => 32.4,
                'return_on_initial_capital' => 32.4,
                'average_profit' => 1.65,
                'created_at' => now()->subDays(60),
                'updated_at' => now()->subDays(10),
            ],
            [
                'name' => 'Crypto Swing Trader',
                'category_id' => $trendFollowingCategory->id,
                'market_id' => null,
                'type' => 'strategy',
                'short_description' => 'Multi-day swing trading strategy for major cryptocurrencies',
                'description' => '<p>A swing trading strategy designed to capture medium-term price movements in major cryptocurrencies. Ideal for traders who cannot monitor markets constantly.</p><p><strong>Benefits:</strong></p><ul><li>Lower time commitment</li><li>Reduced trading stress</li><li>Captures larger moves</li><li>Works in trending markets</li></ul>',
                'thumbnail' => null,
                'preview_image' => null,
                'screenshots' => null,
                'instrument' => 'BTCUSDT',
                'timeframe' => '1d',
                'order_size' => '8',
                'leverage' => '2',
                'upload_path' => null,
                'original_filename' => null,
                'backtesting_info' => 'Consistent performance over 3 years of data',
                'tradingview_script_url' => 'https://www.tradingview.com/script/example-volume-profile/',
                'analysis_data' => null,
                'chart_url' => null,
                'is_paid' => 1,
                'is_enabled' => 1,
                'features' => json_encode(['Swing Trading', 'Daily Timeframe', 'Low Maintenance', 'Trend Following']),
                'performance_summary' => null,
                'settings' => json_encode(['ema_fast' => 9, 'ema_slow' => 21, 'atr_multiplier' => 2.0]),
                'coins' => json_encode(['BTC', 'ETH', 'BNB']),
                'total_trades' => 128,
                'wins' => 89,
                'losses' => 39,
                'win_rate' => 69.53,
                'average_trade_duration' => 4.20, // 4.2 days
                'highest_holding_position' => 2,
                'profit_factor' => 2.68,
                'max_drawdown_percent' => 18.7,
                'longest_no_profit_streak' => 4,
                'longest_profitable_streak' => 9,
                'default_performance' => json_encode([
                    'total_profit' => 52.3,
                    'monthly_return' => 4.36,
                    'sharpe_ratio' => 2.05
                ]),
                'backtest_data_updated_at' => now()->subDays(3),
                'overall_profit' => 52.3,
                'return_on_initial_capital' => 52.3,
                'average_profit' => 2.85,
                'created_at' => now()->subDays(120),
                'updated_at' => now()->subDays(3),
            ],
            [
                'name' => 'RSI Divergence Hunter',
                'category_id' => $momentumCategory->id,
                'market_id' => null,
                'type' => 'indicator',
                'short_description' => 'Identifies RSI divergences for potential trend reversals',
                'description' => '<p>This indicator automatically detects bullish and bearish RSI divergences, which are powerful signals for potential trend reversals.</p><p><strong>Features:</strong></p><ul><li>Automatic divergence detection</li><li>Visual alerts on chart</li><li>Customizable RSI settings</li><li>Works on all timeframes</li></ul>',
                'thumbnail' => null,
                'preview_image' => null,
                'screenshots' => null,
                'instrument' => 'BTCUSDT',
                'timeframe' => '4h',
                'order_size' => null,
                'leverage' => null,
                'upload_path' => null,
                'original_filename' => null,
                'backtesting_info' => 'Indicator for manual trading - no automated backtest',
                'tradingview_script_url' => 'https://www.tradingview.com/script/example-support-resistance/',
                'analysis_data' => null,
                'chart_url' => null,
                'is_paid' => 0,
                'is_enabled' => 1,
                'features' => json_encode(['Divergence Detection', 'Visual Alerts', 'Customizable', 'All Timeframes']),
                'performance_summary' => null,
                'settings' => json_encode(['rsi_period' => 14, 'lookback_bars' => 50]),
                'coins' => json_encode(['BTC', 'ETH', 'All Coins']),
                'total_trades' => null,
                'wins' => null,
                'losses' => null,
                'win_rate' => null,
                'average_trade_duration' => null,
                'highest_holding_position' => null,
                'profit_factor' => null,
                'max_drawdown_percent' => null,
                'longest_no_profit_streak' => null,
                'longest_profitable_streak' => null,
                'default_performance' => null,
                'backtest_data_updated_at' => null,
                'overall_profit' => null,
                'return_on_initial_capital' => null,
                'average_profit' => null,
                'created_at' => now()->subDays(45),
                'updated_at' => now()->subDays(15),
            ],
        ];

        foreach ($scripts as $scriptData) {
            // Check if script already exists by name
            $exists = Script::where('name', $scriptData['name'])->exists();
            if (!$exists) {
                Script::create($scriptData);
            }
        }
    }
}
