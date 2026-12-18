<section class="editorial-guide-section" aria-labelledby="topic-guides-title">
    <div class="editorial-listing-results-heading">
        <h2 id="topic-guides-title" class="editorial-section-title mb-0">Core guides</h2>
        <a class="editorial-action" href="{{ route('learn.index', ['topic' => $clusterKey]) }}">Browse all published articles →</a>
    </div>
    @if ($featuredSlug !== null)
        @php
            $featuredGuide = $hubGuides[$featuredSlug];
        @endphp
        @include('guides.editorial-feature', [
            'featureHeadingId' => 'topic-featured-title', 'featureTitle' => $featuredGuide['label'],
            'featureSummary' => $featuredGuide['summary'], 'featureUrl' => $featuredGuide['url'],
            'featureTopic' => $cluster['heading'], 'featureCover' => $featuredGuide['cover_url'] ?? null,
            'featureWorkflow' => $clusterKey === 'tradingview-automation' && $featuredSlug === 'how-it-works',
            'featureDifficulty' => $featuredGuide['difficulty'] ?? null, 'featureChildren' => $featuredGuide['children'],
        ])
    @endif
    @if (count($hubGuides) > ($featuredSlug !== null ? 1 : 0))
        <div class="editorial-listing-grid">
            @foreach ($hubGuides as $slug => $item)
                @continue($slug === $featuredSlug)
                <article class="editorial-listing-card editorial-card-linked-resources" data-editorial-topic-card @empty($item['cover_url']) data-editorial-text-only @endempty>
                    @if (!empty($item['cover_url']))<div class="editorial-listing-card-cover"><img src="{{ $item['cover_url'] }}" alt="" loading="lazy" decoding="async"></div>@endif
                    <div class="editorial-listing-topic">Core guide @if (!empty($item['difficulty'])) · {{ ucfirst($item['difficulty']) }} @endif</div>
                    <h3><a href="{{ $item['url'] }}">{{ $item['label'] }}</a></h3>
                    <p>{{ $item['summary'] }}</p>
                    @include('guides.editorial-children', ['children' => $item['children'], 'parentUrl' => $item['url']])
                </article>
            @endforeach
        </div>
    @elseif ($featuredSlug === null)
        <div class="editorial-listing-empty"><h3>No core guides available</h3><a class="editorial-action" href="{{ route('learn.index') }}">Browse the learning hub →</a></div>
    @endif
</section>
