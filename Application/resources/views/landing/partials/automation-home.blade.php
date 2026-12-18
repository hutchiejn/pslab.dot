<div class="tl-home">
    <nav class="tl-coin-strip" aria-label="Explore popular cryptocurrencies">
        <div class="container tl-coin-grid">
            @foreach (['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'SOL' => 'Solana', 'XRP' => 'XRP'] as $ticker => $coin)
                <a href="{{ route('learn.index', ['topic' => 'cryptocurrencies', 'q' => $coin]) }}">
                    <span class="tl-coin-symbol">{{ $ticker }}</span>
                    <span><strong>{{ $coin }}</strong><small>Coin guides</small></span>
                    <span class="tl-link-arrow" aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    </nav>

    <header id="top" class="tl-hero">
        <div class="container tl-hero-grid">
            <div class="tl-hero-copy">
                <div class="tl-eyebrow">Your crypto knowledge hub</div>
                <h1>Explore crypto.<br><span class="ldp-gradient-text">Trade smarter.</span></h1>
                <p>Compare exchanges, understand cryptocurrency, plan your trades and turn TradingView alerts into automated exchange orders.</p>
                <div class="tl-actions">
                    <a class="tl-button ldp-btn-gradient" href="{{ route('crypto-exchanges.index') }}">Explore crypto exchanges <span aria-hidden="true">→</span></a>
                    <a class="tl-button ldp-btn-outline" href="{{ route('pricing') }}">Start Automating</a>
                </div>
                <div class="tl-proof" aria-label="Platform highlights">
                    <span>Crypto guides</span><span>Free calculators</span><span>Trading automation</span>
                </div>
            </div>
            <div class="tl-market-illustration">
                <div class="tl-market-label"><span><i class="fas fa-chart-line" aria-hidden="true"></i> Market perspective</span><small>Illustrative chart</small></div>
                <svg viewBox="0 0 480 260" role="img" aria-label="Illustrative candlestick chart showing both rising and falling prices">
                    <g class="tl-chart-grid" fill="none" stroke-dasharray="5 7"><path d="M12 40H468M12 95H468M12 150H468M12 205H468M12 250H468"/></g>
                    <g class="tl-chart-up"><path d="M33 175v64M79 148v70M171 123v76M217 142v69M309 70v85M401 41v79M447 18v78"/><rect x="23" y="193" width="20" height="29" rx="2"/><rect x="69" y="164" width="20" height="37" rx="2"/><rect x="161" y="144" width="20" height="40" rx="2"/><rect x="207" y="161" width="20" height="30" rx="2"/><rect x="299" y="91" width="20" height="41" rx="2"/><rect x="391" y="66" width="20" height="39" rx="2"/><rect x="437" y="36" width="20" height="38" rx="2"/></g>
                    <g class="tl-chart-down"><path d="M125 157v76M263 87v85M355 96v70"/><rect x="115" y="174" width="20" height="41" rx="2"/><rect x="253" y="108" width="20" height="41" rx="2"/><rect x="345" y="115" width="20" height="34" rx="2"/></g>
                    <path class="tl-chart-line" d="M12 227 79 177 125 205 171 151 217 180 263 126 309 103 355 131 401 78 463 25" fill="none" stroke-linejoin="round" stroke-linecap="round"/>
                </svg>
                <p>Learn the market. Plan the risk. Make informed decisions.</p>
            </div>
        </div>
    </header>

    <section class="tl-discovery" aria-labelledby="explore-heading">
        <div class="container">
            <div class="tl-discovery-head"><h2 id="explore-heading">Explore cryptocurrency</h2><a href="{{ route('learn.index') }}">All learning resources →</a></div>
            <div class="tl-explore-grid">
                @foreach ([
                    ['Crypto exchanges', 'fas fa-exchange-alt', route('crypto-exchanges.index')],
                    ['Cryptocurrencies', 'fab fa-bitcoin', route('cryptocurrencies.index')],
                    ['Trading indicators', 'fas fa-chart-line', route('trading-indicators.index')],
                    ['Academy', 'fas fa-graduation-cap', route('learn.index')],
                    ['Trading automation', 'fas fa-robot', route('tradingview-automation.index')],
                    ['Copy trading', 'fas fa-copy', route('copy-trading')],
                    ['Calculators', 'fas fa-calculator', route('tools')],
                    ['Risk management', 'fas fa-shield-alt', route('tools.crypto', 'position-size-calculator')],
                ] as [$label, $icon, $url])
                    <a href="{{ $url }}"><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="tl-discovery" aria-labelledby="exchange-heading">
        <div class="container">
            <div class="tl-discovery-head"><h2 id="exchange-heading">Compare crypto exchanges</h2><a href="{{ route('crypto-exchanges.index') }}">All exchanges →</a></div>
            <div class="tl-exchange-list">
                @foreach (config('crypto-exchanges', []) as $slug => $exchange)
                    <a class="tl-exchange-row" href="{{ route('crypto-exchanges.show', $slug) }}">
                        <span class="tl-exchange-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                        <span class="tl-exchange-copy"><strong>{{ $exchange['label'] }}</strong><small>{{ $exchange['summary'] }}</small></span>
                        <span class="tl-review-button">View review <span aria-hidden="true">↗</span></span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <section class="tl-discovery" aria-labelledby="guides-heading">
        <div class="container">
            <div class="tl-discovery-head"><h2 id="guides-heading">{{ $latestGuides->isNotEmpty() ? 'Latest crypto guides' : 'Start learning crypto' }}</h2><a href="{{ route('learn.index') }}">View all guides →</a></div>
            <div class="tl-guide-grid">
                @forelse ($latestGuides as $article)
                    <a class="tl-guide-card" href="{{ $article->publicUrl() }}">
                        @if ($article->editorialCoverUrl())
                            <img src="{{ $article->editorialCoverUrl() }}" width="640" height="360" alt="" loading="lazy">
                        @else
                            <div class="tl-guide-placeholder"><i class="fas fa-book-open" aria-hidden="true"></i></div>
                        @endif
                        <span class="tl-guide-body"><strong>{{ $article->title }}</strong><small>{{ $article->short_description }}</small></span>
                    </a>
                @empty
                    @foreach ([
                        ['Cryptocurrency fundamentals', 'Discover how Bitcoin and other assets work.', 'cryptocurrencies.index', '/cryptocurrencies/bitcoin'],
                        ['TradingView automation', 'Learn how signals become automated orders.', 'tradingview-automation.index', '/tradingview-automation/how-it-works'],
                    ] as [$title, $summary, $destination, $cover])
                        <a class="tl-guide-card" href="{{ route($destination) }}">
                            <img src="{{ asset(config('editorial-covers')[$cover]) }}" width="640" height="360" alt="" loading="lazy">
                            <span class="tl-guide-body"><strong>{{ $title }}</strong><small>{{ $summary }}</small></span>
                        </a>
                    @endforeach
                @endforelse
            </div>
        </div>
    </section>

    <section class="tl-discovery tl-calculators" aria-labelledby="calculators-heading">
        <div class="container">
            <div class="tl-discovery-head"><h2 id="calculators-heading">Free crypto calculators</h2><a href="{{ route('tools') }}">All tools →</a></div>
            <div class="tl-calculator-grid">
                @foreach ([
                    'crypto-profit-calculator' => 'Profit & Loss',
                    'trading-fee-calculator' => 'Trading Fees',
                    'dca-calculator' => 'DCA Calculator',
                    'position-size-calculator' => 'Position Size',
                ] as $slug => $label)
                    <a href="{{ route('tools.crypto', $slug) }}"><i class="fas fa-calculator" aria-hidden="true"></i>{{ $label }} <span aria-hidden="true">→</span></a>
                @endforeach
            </div>
        </div>
    </section>

    <section id="features" class="tl-section">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Built for automation</span>
                <h2>Everything you need to run your trading workflow automatically.</h2>
                <p>{{ $settings->general->site_name ?? 'Tradeless' }} connects the strategy logic you already use with your exchange accounts and manages execution, monitoring, and private copying in one place.</p>
                @if ($marketplaceAvailable)
                    <a class="tl-button ldp-btn-outline mt-3" href="{{ route('public-bots.index') }}">Browse Marketplace</a>
                @endif
                <a class="tl-button ldp-btn-outline mt-3" href="#how">See How It Works</a>
            </div>

            <div class="tl-features">
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                    <h3>TradingView webhooks</h3>
                    <p>Convert TradingView alerts into automated bot actions with secure webhook tokens and validation.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-chart-area" aria-hidden="true"></i></span>
                    <h3>Spot &amp; futures</h3>
                    <p>Automate supported spot and futures workflows across your connected exchange accounts.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                    <h3>Multiple exchanges</h3>
                    <p>Connect Binance, Bybit, Bitget, KuCoin, and OKX accounts under one {{ $settings->general->site_name ?? 'Tradeless' }} account.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-copy" aria-hidden="true"></i></span>
                    <h3>Private copy trading</h3>
                    <p>Share an automation privately. Copiers execute through their own exchange credentials and capital.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                    <h3>Execution controls</h3>
                    <p>Configure leverage, investment amount, scale-ins, stop loss, take profit, schedules, and bot state.</p>
                </article>
                <article class="tl-feature-card">
                    <span class="tl-card-icon"><i class="fas fa-chart-bar" aria-hidden="true"></i></span>
                    <h3>Monitoring &amp; activity</h3>
                    <p>Track positions, P&amp;L, webhook events, execution history, copy activity, and operational status.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="how" class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Setup in minutes</span>
                <h2>From alert to automated execution in four steps.</h2>
                <p>No need to rebuild your strategy. Connect the tools you already use and let {{ $settings->general->site_name ?? 'Tradeless' }} handle the execution layer.</p>
            </div>

            <div class="tl-steps">
                <article class="tl-step-card">
                    <span class="tl-step-number">1</span>
                    <h3>Connect an exchange</h3>
                    <p>Add your exchange API account and verify that it is ready for trading.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">2</span>
                    <h3>Create your bot</h3>
                    <p>Select a symbol, market type, order sizing, leverage, and execution rules.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">3</span>
                    <h3>Add your webhook</h3>
                    <p>Connect your TradingView alert to the secure webhook generated for the bot.</p>
                </article>
                <article class="tl-step-card">
                    <span class="tl-step-number">4</span>
                    <h3>Run or share it</h3>
                    <p>Automate your own account or privately invite others to copy the same trading logic.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="copy" class="tl-section">
        <div class="container tl-copy-grid">
            <div class="tl-copy-panel">
                <span class="tl-overline">Private copy automation · example</span>
                <h2>BTC Trend Automation</h2>
                <p>Each copier runs on their own account.</p>

                <div class="tl-copy-row">
                    <div><small>Owner</small><strong>Bybit Futures</strong></div>
                    <div><small>Status</small><strong class="tl-positive">Running</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier A</small><strong>Binance Futures</strong></div>
                    <div><small>Allocation</small><strong>$250</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier B</small><strong>OKX Futures</strong></div>
                    <div><small>Allocation</small><strong>$500</strong></div>
                </div>
                <div class="tl-copy-row">
                    <div><small>Copier C</small><strong>Bitget Futures</strong></div>
                    <div><small>Allocation</small><strong>$1,000</strong></div>
                </div>
            </div>

            <div class="tl-copy-content">
                <span class="tl-badge">Private sharing</span>
                <h2>Share the automation, not your exchange account.</h2>
                <p>Invite another {{ $settings->general->site_name ?? 'Tradeless' }} user to copy your bot. They connect their own exchange account and choose their own investment settings while following the same automation actions.</p>
                <ul class="tl-check-list">
                    <li><span>✓</span>Each copier uses their own exchange API credentials.</li>
                    <li><span>✓</span>Each copier keeps separate capital, leverage, positions, and P&amp;L.</li>
                    <li><span>✓</span>Private invitations can be limited and expired.</li>
                    <li><span>✓</span>The bot owner can manage sharing without seeing copier API secrets.</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head tl-section-head-compact">
                <span class="tl-badge">Supported connections</span>
                <h2>Use the exchanges you already trade on.</h2>
                <p>{{ $settings->general->site_name ?? 'Tradeless' }} supports multiple exchange connections while execution stays inside each user's own account.</p>
                <div class="tl-exchanges" aria-label="Supported exchanges">
                    <span>Binance</span>
                    <span>Bybit</span>
                    <span>Bitget</span>
                    <span>KuCoin</span>
                    <span>OKX</span>
                </div>
            </div>
        </div>
    </section>

    @php
        $dailyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_DAILY)->values();
        $monthlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_MONTHLY)->values();
        $yearlyPlans = $plans->where('interval', \App\Models\Plan::INTERVAL_YEARLY)->values();
        $planGroups = collect([
            ['key' => 'monthly', 'label' => 'Monthly', 'plans' => $monthlyPlans->concat($dailyPlans)->values()],
            ['key' => 'yearly', 'label' => 'Yearly', 'plans' => $yearlyPlans],
        ])->filter(fn ($group) => $group['plans']->isNotEmpty())->values();
    @endphp

    <section id="pricing" class="tl-section tl-pricing">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Simple plans</span>
                <h2>Choose the automation capacity that fits your workflow.</h2>
                <p>Plan values and limits below come directly from the current {{ $settings->general->site_name ?? 'Tradeless' }} configuration.</p>
            </div>

            @if($planGroups->isNotEmpty())
                <div class="pricing-redesign pricing-static-cards">
                    @if($planGroups->count() > 1)
                        <div class="tl-plan-switch-wrap">
                            <div class="plan-switcher pricing-switcher" aria-label="Billing period">
                                @foreach($planGroups as $group)
                                    <button type="button" class="plan-switcher-item {{ $loop->first ? 'active' : '' }}">
                                        <span class="pricing-switch-label">{{ $group['label'] }}</span>
                                        @if($group['key'] === 'yearly' && ($planSavings['badge_percentage'] ?? null))
                                            <span class="pricing-switch-save">
                                                Save {{ ($planSavings['badge_is_up_to'] ?? false) ? 'up to ' : '' }}{{ $planSavings['badge_percentage'] }}%
                                            </span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @include('partials.pricing.plan-cards', ['planGroups' => $planGroups])
                </div>
            @else
                <div class="tl-empty-state">Plans are being updated. Please check back shortly.</div>
            @endif
        </div>
    </section>

    <section id="faq" class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">FAQ</span>
                <h2>Common questions before automating.</h2>
            </div>

            @if(!empty($homepageFaqs))
                <div class="accordion tl-faq" id="faqAccordion">
                    @foreach($homepageFaqs as $index => $faq)
                        <div class="accordion-item tl-faq-item">
                            <h3 class="accordion-header" id="faqHeading{{ $index }}">
                                <button
                                    class="accordion-button {{ $index !== 0 ? 'collapsed' : '' }}"
                                    type="button"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#faqCollapse{{ $index }}"
                                    aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                                    aria-controls="faqCollapse{{ $index }}"
                                >
                                    {{ $faq['question'] }}
                                </button>
                            </h3>
                            <div
                                id="faqCollapse{{ $index }}"
                                class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}"
                                aria-labelledby="faqHeading{{ $index }}"
                                data-bs-parent="#faqAccordion"
                            >
                                <div class="accordion-body">{{ $faq['answer'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="tl-cta">
        <div class="container">
            <div class="tl-cta-box">
                <div>
                    <h2>Build the automation once.<br>Run it where you trade.</h2>
                    <p>Connect your exchange, create your bot, and start testing your {{ $settings->general->site_name ?? 'Tradeless' }} workflow.</p>
                </div>
                <a class="tl-button ldp-btn-gradient" href="{{ route('pricing') }}">Start Automating</a>
            </div>
            <p class="tl-disclaimer">Educational only, not financial advice. Trading involves risk. Past performance is not indicative of future results.</p>
        </div>
    </section>

    @if(!empty($homepageFaqs))
        <script type="application/ld+json">
        {
            "@@context": "https://schema.org",
            "@type": "FAQPage",
            "mainEntity": [
                @foreach($homepageFaqs as $index => $faq)
                {
                    "@type": "Question",
                    "name": @json($faq['question']),
                    "acceptedAnswer": {
                        "@type": "Answer",
                        "text": @json($faq['answer'])
                    }
                }{{ $index < count($homepageFaqs) - 1 ? ',' : '' }}
                @endforeach
            ]
        }
        </script>
    @endif
</div>
