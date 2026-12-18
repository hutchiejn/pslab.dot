@extends('layouts.single')

@section('content')
    <main class="section-body text-muted" aria-labelledby="exchange-review-title">
        <x-guide-breadcrumbs :items="[
            ['name' => 'Home', 'item' => route('home')],
            ['name' => 'Learn', 'item' => route('learn.index')],
            ['name' => $cluster['heading'], 'item' => route($clusterKey . '.index')],
            ['name' => $guide['label'], 'item' => route($clusterKey . '.show', $slug)],
        ]" />

        <article class="card-v text-muted">
            <header class="mb-4">
                <h1 id="exchange-review-title">@yield('title')</h1>
                <p>Official sources checked on @yield('sources_checked')</p>
                @yield('intro')
            </header>

            @include('guides.supporting')

            <nav class="mb-4" aria-label="On this page">
                <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
                    <li><a class="link text-reset text-decoration-underline" href="#fees">Fees</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#markets">Markets and coins</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#transfers">Deposits and withdrawals</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#security">Security</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#availability">Availability</a></li>
                    <li><a class="link text-reset text-decoration-underline" href="#tradeless">Using Tradeless</a></li>
                </ul>
            </nav>

            @yield('review')

            <section id="tradeless" aria-labelledby="tradeless-heading">
                <h2 class="h4" id="tradeless-heading">Using this exchange with Tradeless</h2>
                <p>Check the exchange and market type included in your <a class="link text-reset text-decoration-underline" href="{{ route('pricing') }}">Tradeless plan</a>. When setting up a bot, match its exchange, market type, and symbol to your TradingView alert. Create a dedicated API key with the required trading permissions and keep withdrawals disabled on that key.</p>
                <p class="mb-0">
                    Run the connection test before sending a signal that places an order.
                    @if (data_get($settings, 'actions.blog_status'))
                        See the <a class="link text-reset text-decoration-underline" href="{{ route('blog.article', 'tradingview-integration-tutorial') }}">TradingView integration tutorial</a> for the setup steps.
                    @endif
                </p>
            </section>
        </article>
    </main>
@endsection
