<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Landing Page FAQs
    |--------------------------------------------------------------------------
    |
    | Frequently Asked Questions displayed on the landing page.
    | Each FAQ should have a 'question' and 'answer' key.
    |
    */
    
    'faqs' => [
        [
            'question' => 'What does "non-repaint" mean here?',
            'answer' => 'Tradeless strategies are designed to use close-confirmed logic, meaning signals only appear after a candle closes. This prevents the misleading "repainting" effect where signals change or disappear after they appear, giving you reliable, actionable alerts you can trust.',
        ],
        [
            'question' => 'Why are there fewer trades on Daily/4H timeframes?',
            'answer' => 'Higher timeframes filter noise and reduce chop, leading to fewer but higher-quality trade signals. This approach focuses on significant market moves rather than frequent small fluctuations, which often results in better risk-adjusted returns and less time spent monitoring charts.',
        ],
        [
            'question' => 'Can I use these strategies for automated trading?',
            'answer' => 'Yes! All Tradeless strategies are designed with automation in mind. They include properly structured alerts that can be connected to trading bots and automation platforms. The close-confirmed logic ensures your automated system receives reliable signals without false triggers.',
        ],
        [
            'question' => 'Do I need coding experience to use these strategies?',
            'answer' => 'No coding experience is required. Simply add the strategy to your TradingView chart, configure your preferred settings, and set up alerts. Each strategy comes with clear documentation explaining the parameters and how to optimize them for your trading style.',
        ],
        [
            'question' => 'What\'s included in my subscription?',
            'answer' => 'Your subscription includes access to all strategies in your plan tier, regular updates and improvements, detailed documentation, strategy performance metrics, and priority support. You can use the strategies on unlimited TradingView charts and set up as many alerts as your TradingView plan allows.',
        ],
        [
            'question' => 'Can I cancel my subscription anytime?',
            'answer' => 'Absolutely. You can cancel your subscription at any time from your account dashboard. There are no cancellation fees or hidden charges. If you cancel, you\'ll retain access to your strategies until the end of your current billing period.',
        ],
        [
            'question' => 'How do I get started after subscribing?',
            'answer' => 'After subscribing, you\'ll receive immediate access to your strategy dashboard. From there, you can browse available strategies, view their performance metrics, and get TradingView access links. Each strategy includes step-by-step setup instructions to get you trading quickly.',
        ],
        [
            'question' => 'Are the performance metrics real or backtested?',
            'answer' => 'All performance metrics shown are from rigorous backtesting using TradingView\'s Strategy Tester with realistic conditions including slippage and commissions. We display actual historical performance to give you an honest view of what each strategy has achieved. Past performance doesn\'t guarantee future results, but it provides valuable insight into strategy behavior.',
        ],
    ],

    'automation_faqs' => [
        [
            'question' => 'Does Tradeless hold my trading funds?',
            'answer' => 'No. Trading execution happens through the exchange account you connect. Tradeless acts as the automation layer between your configured signals and your exchange.',
        ],
        [
            'question' => 'Can I use TradingView alerts?',
            'answer' => 'Yes. Tradeless provides bot-specific webhook endpoints that can receive and process TradingView alert actions.',
        ],
        [
            'question' => 'How does private copy trading work?',
            'answer' => 'You share access to an automation. The invited user connects their own supported exchange account and runs a child copy using their own capital settings.',
        ],
        [
            'question' => 'Can a copier see my exchange API credentials?',
            'answer' => 'No. Exchange credentials belong to the user who connected the account and are never shared with other Tradeless users.',
        ],
        [
            'question' => 'Can I use more than one exchange?',
            'answer' => 'Yes, subject to your Tradeless plan and the exchange and market combinations supported by the platform.',
        ],
    ],
];
