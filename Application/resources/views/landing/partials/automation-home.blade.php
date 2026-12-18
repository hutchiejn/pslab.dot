<div class="tl-home">
    <header id="top" class="tl-hero">
        <div class="container tl-hero-grid">
            <div class="tl-hero-copy">
                <div class="tl-eyebrow"><span class="tl-status-dot" aria-hidden="true"></span> Automation-first trading platform</div>
                <h1>Turn TradingView alerts into <span class="tl-accent-text">automated exchange orders.</span></h1>
                <p>Connect your exchange and automate your strategy with webhook-driven bots. Share your signals privately while each trader keeps control of their own account.</p>
                <div class="tl-actions">
                    <a class="tl-button ldp-btn-gradient" href="#pricing">Start Automating</a>
                    <a class="tl-button ldp-btn-outline" href="#how">See How It Works</a>
                    @if ($marketplaceAvailable)
                        <a class="tl-button tl-text-link" href="{{ route('public-bots.index') }}">Browse Marketplace</a>
                    @endif
                </div>
                <div class="tl-proof" aria-label="Platform highlights">
                    <span>Spot &amp; futures</span><span>Private copy trading</span><span>Your exchange credentials stay private</span>
                </div>
            </div>

            <article class="tl-product-card" aria-label="Illustrative automation preview">
                <div class="tl-window">
                    <header class="tl-window-top">
                        <div class="tl-preview-title">
                            <img src="{{ asset('assets/landing/coin-logos/btc.png') }}" alt="" width="44" height="44">
                            <div>
                                <span class="tl-overline">Automation preview · example</span>
                                <strong>BTC Trend Automation</strong>
                                <small>BTCUSDT · Bybit Futures</small>
                            </div>
                        </div>
                        <span class="tl-running"><span aria-hidden="true"></span> Running</span>
                    </header>
                    <div class="tl-flow">
                        <div class="tl-preview-label"><span>Signal pipeline</span><small>Illustrative workflow</small></div>
                        <div class="tl-flow-row">
                            <div class="tl-flow-box">
                                <span class="tl-flow-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></span>
                                <strong>TradingView</strong>
                                <small>Strategy alert</small>
                            </div>
                            <span class="tl-arrow" aria-hidden="true">→</span>
                            <div class="tl-flow-box">
                                <span class="tl-flow-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                                <strong>{{ $settings->general->site_name ?? 'Tradeless' }}</strong>
                                <small>Validate &amp; route</small>
                            </div>
                            <span class="tl-arrow" aria-hidden="true">→</span>
                            <div class="tl-flow-box">
                                <span class="tl-flow-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                                <strong>Exchange</strong>
                                <small>Execute order</small>
                            </div>
                        </div>
                        <div class="tl-preview-label tl-preview-metrics"><span>Bot overview</span><small>Sample position</small></div>
                        <div class="tl-signal-grid">
                            <div class="tl-metric"><small>Exchange</small><strong>Bybit Futures</strong></div>
                            <div class="tl-metric"><small>Position</small><strong class="tl-positive">LONG</strong></div>
                            <div class="tl-metric"><small>Automation</small><strong>Webhook</strong></div>
                            <div class="tl-metric"><small>Copying</small><strong>3 accounts</strong></div>
                        </div>
                        <div class="tl-preview-activity">
                            <div class="tl-preview-label"><span>Execution activity</span><small>Example events</small></div>
                            <div class="tl-preview-event"><span><i class="fas fa-check-circle" aria-hidden="true"></i> Webhook received</span><small>Validated</small></div>
                            <div class="tl-preview-event"><span><i class="fas fa-check-circle" aria-hidden="true"></i> Exchange order submitted</span><small>Accepted</small></div>
                        </div>
                    </div>
                </div>
            </article>
        </div>
    </header>

    <section class="tl-section tl-supported">
        <div class="container">
            <div class="tl-supported-heading">
                <span class="tl-badge">Supported connections</span>
                <h2>Connect your preferred exchange.</h2>
            </div>
            <div class="tl-exchanges" aria-label="Supported exchanges">
                @foreach (['binance' => 'Binance', 'bybit' => 'Bybit', 'bitget' => 'Bitget', 'kucoin' => 'KuCoin', 'okx' => 'OKX'] as $logo => $exchange)
                    <div class="tl-exchange-tile">
                        <img class="tl-exchange-logo" src="{{ asset('assets/landing/exchange-logos/'.$logo.'.png') }}" alt="" width="42" height="42">
                        <strong>{{ $exchange }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section id="features" class="tl-section tl-section-soft">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Built for automation</span>
                <h2>Your strategy. One execution layer.</h2>
                <p>Connect signals, execution rules, monitoring and private copy trading in one workspace.</p>
            </div>

            <div class="tl-features">
                <article class="tl-feature-card tl-feature-primary">
                    <span class="tl-card-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span>
                    <h3>TradingView webhooks</h3>
                    <p>Convert TradingView alerts into automated bot actions with secure webhook tokens and payload validation.</p>
                    <div class="tl-feature-callout"><span>Signal validation</span><strong>Authenticated webhooks</strong></div>
                </article>
                <article class="tl-feature-card tl-feature-primary">
                    <span class="tl-card-icon"><i class="fas fa-copy" aria-hidden="true"></i></span>
                    <h3>Private copy trading</h3>
                    <p>Share an automation privately. Copiers execute through their own exchange credentials and capital.</p>
                    <div class="tl-feature-callout"><span>Credential isolation</span><strong>API keys never shared</strong></div>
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

    <section id="how" class="tl-section">
        <div class="container">
            <div class="tl-section-head">
                <span class="tl-badge">Setup in minutes</span>
                <h2>From alert to automated execution.</h2>
                <p>Four steps to connect the tools you already use without rebuilding your strategy.</p>
            </div>

            <div class="tl-steps">
                <article class="tl-step-card">
                    <div class="tl-step-top"><span class="tl-step-number">1</span><i class="fas fa-arrow-right" aria-hidden="true"></i></div>
                    <h3>Connect an exchange</h3>
                    <p>Add your exchange API account and verify that it is ready for trading.</p>
                </article>
                <article class="tl-step-card">
                    <div class="tl-step-top"><span class="tl-step-number">2</span><i class="fas fa-arrow-right" aria-hidden="true"></i></div>
                    <h3>Create your bot</h3>
                    <p>Select a symbol, market type, order sizing, leverage, and execution rules.</p>
                </article>
                <article class="tl-step-card">
                    <div class="tl-step-top"><span class="tl-step-number">3</span><i class="fas fa-arrow-right" aria-hidden="true"></i></div>
                    <h3>Add your webhook</h3>
                    <p>Connect your TradingView alert to the secure webhook generated for the bot.</p>
                </article>
                <article class="tl-step-card">
                    <div class="tl-step-top"><span class="tl-step-number">4</span><i class="fas fa-check-circle" aria-hidden="true"></i></div>
                    <h3>Run or share it</h3>
                    <p>Automate your own account or privately invite others to copy the same trading logic.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="copy" class="tl-section tl-section-soft">
        <div class="container tl-copy-grid">
            <div class="tl-copy-panel">
                <header class="tl-copy-header">
                    <div>
                        <span class="tl-overline">Private copy automation · example</span>
                        <h3>BTC Trend Automation</h3>
                        <p>Each copier runs on their own isolated exchange account.</p>
                    </div>
                    <span class="tl-running"><span aria-hidden="true"></span> Running</span>
                </header>

                <div class="tl-copy-row tl-copy-owner">
                    <div><small>Strategy owner</small><strong>Bybit Futures</strong></div>
                    <div><strong class="tl-positive">Signal source</strong></div>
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

    <section class="tl-trust" aria-labelledby="trust-heading">
        <div class="container">
            <div class="tl-trust-heading">
                <span class="tl-badge">Built around your account</span>
                <h2 id="trust-heading">Controls at every step.</h2>
            </div>
            <div class="tl-trust-grid">
                <div><i class="fas fa-shield-alt" aria-hidden="true"></i><strong>Webhook validation</strong><small>Token-authenticated bot alerts</small></div>
                <div><i class="fas fa-key" aria-hidden="true"></i><strong>Private credentials</strong><small>Each trader connects their own account</small></div>
                <div><i class="fas fa-users" aria-hidden="true"></i><strong>Separate copier accounts</strong><small>Independent capital and positions</small></div>
                <div><i class="fas fa-sliders-h" aria-hidden="true"></i><strong>Execution controls</strong><small>Configure sizing, SL/TP and schedules</small></div>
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

    <section id="resources" class="tl-section tl-resource-hub" aria-labelledby="resources-heading">
        <div class="container">
            <div class="tl-section-head tl-resource-intro">
                <span class="tl-badge">Learn and plan</span>
                <h2 id="resources-heading">Trade with more context.</h2>
                <p>Discover crypto guides, compare exchanges and plan your next trade using free calculators.</p>
            </div>
            <nav class="tl-coin-strip" aria-label="Explore popular cryptocurrencies">
                <div class="tl-coin-grid">
                    @foreach (['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'SOL' => 'Solana', 'XRP' => 'XRP'] as $ticker => $coin)
                        <a href="{{ route('learn.index', ['topic' => 'cryptocurrencies', 'q' => $coin]) }}">
                            <img class="tl-coin-logo" src="{{ asset('assets/landing/coin-logos/'.strtolower($ticker).'.png') }}" alt="" width="42" height="42">
                            <span><strong>{{ $coin }}</strong><small>Coin guides</small></span>
                            <span class="tl-link-arrow" aria-hidden="true">↗</span>
                        </a>
                    @endforeach
                </div>
            </nav>

            <section class="tl-discovery" aria-labelledby="explore-heading">
                <div class="tl-discovery-head"><h3 id="explore-heading">Explore cryptocurrency</h3><a href="{{ route('learn.index') }}">All learning resources →</a></div>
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
            </section>

            <div class="tl-resource-columns">
                <section class="tl-discovery" aria-labelledby="guides-heading">
                    <div class="tl-discovery-head"><h3 id="guides-heading">{{ $latestGuides->isNotEmpty() ? 'Latest crypto guides' : 'Start learning crypto' }}</h3><a href="{{ route('learn.index') }}">View all guides →</a></div>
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
                </section>
                <div class="tl-resource-side">
                    <section class="tl-discovery" aria-labelledby="exchange-heading">
                        <div class="tl-discovery-head"><h3 id="exchange-heading">Compare crypto exchanges</h3><a href="{{ route('crypto-exchanges.index') }}">All exchanges →</a></div>
                        <div class="tl-exchange-list">
                            @foreach (config('crypto-exchanges', []) as $slug => $exchange)
                                <a class="tl-exchange-row" href="{{ route('crypto-exchanges.show', $slug) }}">
                                    @if (is_file(public_path('assets/landing/exchange-logos/'.$slug.'.png')))
                                        <img class="tl-exchange-logo" src="{{ asset('assets/landing/exchange-logos/'.$slug.'.png') }}" alt="" width="42" height="42">
                                    @else
                                        <span class="tl-exchange-icon"><i class="fas fa-exchange-alt" aria-hidden="true"></i></span>
                                    @endif
                                    <span class="tl-exchange-copy"><strong>{{ $exchange['label'] }}</strong><small>{{ $exchange['summary'] }}</small></span>
                                    <span class="tl-review-button">View review <span aria-hidden="true">↗</span></span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                    <section class="tl-discovery tl-calculators" aria-labelledby="calculators-heading">
                        <div class="tl-discovery-head"><h3 id="calculators-heading">Free crypto calculators</h3><a href="{{ route('tools') }}">All tools →</a></div>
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
                    </section>
                </div>
            </div>
        </div>
    </section>

    <section class="tl-cta" aria-labelledby="closing-cta-heading">
        <div class="container">
            <div class="tl-cta-box">
                <span class="tl-cta-kicker"><i class="fas fa-bolt" aria-hidden="true"></i> Ready to automate?</span>
                <h2 id="closing-cta-heading">Build the automation once.<br><span class="tl-accent-text">Run it where you trade.</span></h2>
                <p>Connect your exchange, create your bot, and start testing your {{ $settings->general->site_name ?? 'Tradeless' }} workflow.</p>
                <div class="tl-cta-actions">
                    <a class="tl-button ldp-btn-gradient" href="#pricing">Start Automating <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    <a class="tl-button ldp-btn-outline" href="#how">See How It Works</a>
                </div>
                <div class="tl-proof"><span>Your exchange account</span><span>Your own execution rules</span></div>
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
