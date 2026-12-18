@php
    $relatedTools = collect(config('crypto-tools'))->where('guide', $clusterKey);
@endphp
@if ($relatedTools->isNotEmpty())
    <section aria-labelledby="topic-tools-title" class="editorial-guide-section editorial-guide-tools">
        <div class="editorial-listing-results-heading"><h2 class="editorial-section-title mb-0" id="topic-tools-title">Put your knowledge into practice</h2><a class="editorial-action" href="{{ route('tools') }}">All tools →</a></div>
        <div class="editorial-listing-grid">
            @foreach ($relatedTools as $slug => $tool)
                <article class="editorial-listing-card">
                    <div class="editorial-listing-topic"><i class="fas fa-{{ $tool['icon'] ?? 'calculator' }}" aria-hidden="true"></i> Tool</div>
                    <h3><a href="{{ route('tools.crypto', $slug) }}">{{ $tool['name'] }}</a></h3>
                    <p>{{ $tool['description'] }}</p>
                </article>
            @endforeach
        </div>
    </section>
@endif
