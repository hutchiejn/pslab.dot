<?php

return [
    'moving-averages' => [
        'label' => 'Moving Averages',
        'title' => 'Moving Averages in Trading',
        'summary' => 'Learn what moving averages measure, how chart intervals change the lookback, and how to read price crossings without treating them as forecasts.',
        'related' => ['bollinger-bands', 'supertrend'],
        'sections' => [
            [
                'heading' => 'What a moving average measures',
                'text' => 'A moving average smooths a series such as candle closes. Its direction helps describe the recent trend, and the distance from price shows how far price has moved away from the average. The line uses observations already available, so it reacts to changes with a delay.',
                'source' => ['TradingView guide to moving averages', 'https://www.tradingview.com/support/solutions/43000502589-moving-averages/'],
            ],
            [
                'heading' => 'Choose the source, length, and chart interval',
                'text' => 'Add a moving average to a TradingView chart and set the source to Close and the length to 20. On a daily chart, 20 means 20 daily bars. On a one-hour chart, it means 20 hourly bars. Shorter lengths generally react faster, while longer lengths smooth more price movement. Record the chart interval and source whenever you compare results.',
            ],
            [
                'heading' => 'Read crossings in context',
                'text' => 'Repeated crossings of price and the average can occur in a sideways range. A single crossing only tells you which side of the line price has reached. If you want to backtest a crossing, define which direction counts and whether the candle must close across the line. Include trading costs and test on a separate period from the one used to choose settings.',
                'source' => ['TradingView strategy and backtesting guide', 'https://www.tradingview.com/pine-script-docs/concepts/strategies/'],
            ],
        ],
    ],
    'ema-and-sma' => [
        'parent' => 'moving-averages',
        'label' => 'EMA and SMA',
        'title' => 'EMA and SMA Compared',
        'summary' => 'Compare how simple and exponential moving averages weight prices, see how each reacts to a new close, and try both on the same chart.',
        'related' => ['moving-averages', 'macd'],
        'sections' => [
            [
                'heading' => 'How an SMA weights the last N bars',
                'text' => 'A simple moving average (SMA) gives each observation in the window equal weight. If the last five closes are 100, 101, 102, 103, and 104, the five-bar SMA is 102. When the next close is 106, the oldest close drops out and the SMA becomes 103.2.',
                'source' => ['TradingView Simple Moving Average guide', 'https://www.tradingview.com/support/solutions/43000696841-simple-moving-average/'],
            ],
            [
                'heading' => 'How an EMA responds to a new close',
                'text' => 'An exponential moving average (EMA) gives recent observations more weight and updates from its previous value. The new price gets a weight of 2 ÷ (length + 1). With length five, a previous EMA of 100, and a new close of 106, the next EMA is 102. The old observations continue to affect the result through the previous EMA, with weights that shrink over time.',
                'source' => ['TradingView Exponential Moving Average guide', 'https://www.tradingview.com/support/solutions/43000592270-exponential-moving-average/'],
            ],
            [
                'heading' => 'Compare the two on the same chart',
                'text' => 'Add a 20-bar SMA and a 20-bar EMA to the same TradingView chart and use Close as the source for both. After a sharp price move, compare how quickly each line changes and how often price crosses it during quieter periods. An EMA usually reacts more quickly, which can also create more changes during choppy moves.',
            ],
        ],
    ],
    'rsi' => [
        'label' => 'RSI',
        'title' => 'Relative Strength Index (RSI)',
        'summary' => 'Learn how RSI measures price momentum, what the familiar 30 and 70 levels mean, and how to check an RSI alert at the candle close.',
        'related' => ['macd', 'bollinger-bands'],
        'sections' => [
            [
                'heading' => 'What the RSI line measures',
                'text' => 'RSI compares recent upward and downward price changes using smoothed averages and displays the result on a scale from 0 to 100. A common starting length is 14 bars. For example, when the smoothed average gain is three times the smoothed average loss, RSI is 75.',
                'source' => ['TradingView Relative Strength Index guide', 'https://www.tradingview.com/support/solutions/43000502338-relative-strength-index-rsi/'],
            ],
            [
                'heading' => 'Read 30 and 70 in the context of the trend',
                'text' => 'The familiar 30 and 70 levels flag relatively weak or strong recent momentum. An RSI above 70 can persist while price trends upward. Compare a reading above 70 during a sustained trend with a crossing above 70 in a sideways range. They can describe different market conditions even though the threshold is the same.',
            ],
            [
                'heading' => 'Check whether the threshold holds at the close',
                'text' => 'On TradingView, compare the RSI value while a candle is moving with its final value at the close. A reading can cross a threshold during the bar and finish back inside it. If your rule depends on closed candles, choose the bar-close alert option when available or require a confirmed bar in your Pine logic. Keep the length and interval fixed when comparing the two behaviors.',
                'source' => ['TradingView guide to repainting and confirmed values', 'https://www.tradingview.com/pine-script-docs/concepts/repainting/'],
            ],
        ],
    ],
    'macd' => [
        'parent' => 'moving-averages',
        'label' => 'MACD',
        'title' => 'MACD Line, Signal Line and Histogram',
        'summary' => 'Understand the three parts of MACD and learn how to tell a signal-line crossover from a zero-line crossing on TradingView.',
        'related' => ['ema-and-sma', 'rsi'],
        'sections' => [
            [
                'heading' => 'Calculate the three MACD components',
                'text' => 'MACD is short for moving average convergence divergence. A common setup subtracts the 26-bar EMA from the 12-bar EMA to get the MACD line. A nine-bar EMA of that difference gives the signal line. The histogram plots the MACD line minus the signal line.',
                'source' => ['TradingView MACD indicator guide', 'https://www.tradingview.com/support/solutions/43000502344-moving-average-convergence-divergence-macd-indicator/'],
            ],
            [
                'heading' => 'Distinguish the two crossings',
                'text' => 'When the MACD line crosses zero, the two underlying averages have crossed. When the histogram crosses zero, the MACD line and the signal line have crossed. For example, a MACD value of 2 and a signal value of 3 give a histogram of −1, even though the MACD line is above zero.',
            ],
            [
                'heading' => 'Compare signals with the price chart',
                'text' => 'Add MACD on TradingView and keep the length, moving average type, and source constant while switching between a trend and a range. The histogram can shrink while price is still rising because the gap between MACD and its signal line has narrowed. Record the exact crossing you mean before setting an alert or testing a rule.',
            ],
        ],
    ],
    'bollinger-bands' => [
        'label' => 'Bollinger Bands',
        'title' => 'Bollinger Bands and Volatility',
        'summary' => 'Learn how Bollinger Bands use a moving average and standard deviation, and how to read a band touch or a change in width.',
        'related' => ['moving-averages', 'rsi'],
        'sections' => [
            [
                'heading' => 'How the middle and outer bands are calculated',
                'text' => 'A common Bollinger Bands setup uses a 20-bar simple moving average in the middle and places the outer bands two standard deviations above and below it. If the average is 100 and the standard deviation is 3, the upper band is 106 and the lower band is 94.',
                'source' => ['TradingView Bollinger Bands guide', 'https://www.tradingview.com/support/solutions/43000501840-bollinger-bands-bb/'],
            ],
            [
                'heading' => 'Read a squeeze and a band touch',
                'text' => 'Bands narrow when prices cluster more closely and widen when the recent price dispersion increases. Narrow bands describe lower recent volatility. The next move can go in either direction. During a sustained trend, several candles can stay near the same outer band, so a touch alone gives little context about a reversal.',
            ],
            [
                'heading' => 'Use consistent settings when comparing charts',
                'text' => 'Add Bollinger Bands on TradingView and take note of the length, multiplier, and source. Compare the band width and candle closes during the same historical period. If you test a rule that uses a band touch or a close outside the band, define which event counts before inspecting the results.',
            ],
        ],
    ],
    'fibonacci-retracement' => [
        'label' => 'Fibonacci Retracement',
        'title' => 'Fibonacci Retracement Levels on TradingView',
        'summary' => 'Learn how to anchor Fibonacci retracements, calculate common pullback levels, and avoid changing swing points after seeing the result.',
        'related' => ['moving-averages', 'volume-indicators'],
        'sections' => [
            [
                'heading' => 'Anchor the tool to a defined swing',
                'text' => 'Fibonacci retracement places percentage levels between two chosen prices. On TradingView, select the Fib Retracement drawing tool and use the low and high of the move you want to measure. Decide whether your swing rule uses wicks or candle closes, and use that choice consistently. TradingView also has a log-scale calculation option, so record which scale you used.',
                'source' => ['TradingView Fibonacci retracement drawing guide', 'https://www.tradingview.com/support/solutions/43000518158-fibonacci-retracement-drawing-tool/'],
            ],
            [
                'heading' => 'Calculate a retracement on a linear chart',
                'text' => 'Suppose price rises from 100 to 150. The move spans 50 points. A 38.2% pullback measured down from 150 is 130.90, and a 61.8% pullback is 119.10. The 50% level is the midpoint. Check the tool direction and its Reverse setting if the chart labels the levels in the opposite order.',
            ],
            [
                'heading' => 'Keep swing selection consistent in a backtest',
                'text' => 'The levels depend directly on the anchor points. If you change the swing after seeing where price bounced, you change the question being tested. Use a rule that identifies both points using information available at the time. Treat each level as a measured reference and define any separate conditions you want to test there.',
                'source' => ['TradingView guide to lookahead bias in strategies', 'https://www.tradingview.com/support/solutions/43000614705-strategy-produces-unrealistically-good-results-by-peeking-into-the-future/'],
            ],
        ],
    ],
    'supertrend' => [
        'label' => 'Supertrend',
        'title' => 'Supertrend and Average True Range (ATR)',
        'summary' => 'See how Supertrend uses ATR to place its trend line, how its settings affect flips, and how to compare confirmed-bar alerts.',
        'related' => ['bollinger-bands', 'moving-averages'],
        'sections' => [
            [
                'heading' => 'Why Supertrend uses ATR',
                'text' => 'Supertrend is a trend-following indicator that uses Average True Range, a measure of recent price movement. It uses the midpoint of each bar and an ATR multiplier to calculate bands, then applies trend and band rules to display a line above or below price. The line can move farther from price when measured volatility increases.',
                'source' => ['TradingView Supertrend guide', 'https://www.tradingview.com/support/solutions/43000634738-supertrend/'],
            ],
            [
                'heading' => 'Change one setting at a time',
                'text' => 'Add Supertrend on TradingView and compare two copies on the same chart. Keep ATR length fixed and change the multiplier. The larger multiplier makes the initial bands wider at the same ATR value. Compare where the direction flips in both trending and sideways markets, where several flips can happen in a short time.',
            ],
            [
                'heading' => 'Test the same timing you plan to use',
                'text' => 'Define whether a direction flip counts when it first appears or when the bar closes. Then use the same timing in the strategy and its alert where possible. Test fills with trading costs and inspect individual trades if results depend on the exact moment a flip is detected.',
                'source' => ['TradingView strategy and backtesting guide', 'https://www.tradingview.com/pine-script-docs/concepts/strategies/'],
            ],
        ],
    ],
    'volume-indicators' => [
        'label' => 'Volume Indicators',
        'title' => 'Trading Volume, Relative Volume and OBV',
        'summary' => 'Learn what volume bars show, why the exchange and instrument matter, and how to read relative volume and On Balance Volume.',
        'related' => ['bollinger-bands', 'fibonacci-retracement'],
        'sections' => [
            [
                'heading' => 'Start with the chart’s volume feed',
                'text' => 'Volume bars show the amount of activity reported for that symbol and interval. Check whether the feed uses units of the asset, quote currency, or contracts. A Spot chart on one exchange and a perpetual chart on another can report different volumes for the same underlying coin.',
                'source' => ['TradingView volume indicator guide', 'https://www.tradingview.com/support/solutions/43000591617-volume/'],
            ],
            [
                'heading' => 'Compare the current bar with its own recent history',
                'text' => 'A simple relative-volume comparison divides the bar’s volume by the average from an earlier window. If 900 units traded compared with a 600-unit average, the ratio is 1.5. Keep the symbol and chart interval fixed, and check whether the current bar has closed before comparing it with completed bars.',
                'source' => ['TradingView guide to relative volume', 'https://www.tradingview.com/support/solutions/43000635874-how-do-we-calculate-relative-volume-and-relative-volume-at-time/'],
            ],
            [
                'heading' => 'Use OBV to track a cumulative series',
                'text' => 'On Balance Volume (OBV) adds the bar’s volume when the close rises, subtracts it when the close falls, and stays unchanged when the close is equal. An OBV change combines price direction and volume. Compare it with the candles and verify the volume feed before using it in an alert or backtest.',
                'source' => ['TradingView On Balance Volume guide', 'https://www.tradingview.com/support/solutions/43000502593-on-balance-volume-obv/'],
            ],
        ],
    ],
];
