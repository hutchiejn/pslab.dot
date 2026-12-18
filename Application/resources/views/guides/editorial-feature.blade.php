@php
    $featureVisual = !empty($featureCover) || ($featureWorkflow ?? false);
@endphp
<article class="editorial-listing-feature {{ $featureVisual ? '' : 'editorial-listing-feature-text' }}" data-editorial-feature>
    @if ($featureVisual)
        <div class="editorial-listing-art">
            @if (!empty($featureCover))
                <img src="{{ $featureCover }}" alt="" loading="eager" fetchpriority="high" decoding="async">
            @else
                @include('blog.includes.workflow-art')
            @endif
        </div>
    @endif
    <div class="editorial-listing-feature-copy">
        <p class="editorial-kicker">Featured guide / {{ $featureTopic }}</p>
        <h2 id="{{ $featureHeadingId }}"><a href="{{ $featureUrl }}">{{ $featureTitle }}</a></h2>
        <p>{{ $featureSummary }}</p>
        @if (isset($featureArticle))
            @include('blog.includes.listing-meta', ['article' => $featureArticle])
            @if ($featureArticle->tags)
                <div class="editorial-guide-tags mt-2" aria-label="Guide tags">
                    @foreach ($featureArticle->tags as $itemTag)
                        <a href="{{ route('learn.index', ['tag' => $itemTag]) }}">#{{ $itemTag }}</a>
                    @endforeach
                </div>
            @endif
        @elseif (!empty($featureDifficulty))
            <div class="editorial-listing-meta"><span>{{ ucfirst($featureDifficulty) }}</span></div>
        @endif
        @if (isset($featureChildren))
            @include('guides.editorial-children', ['children' => $featureChildren, 'parentUrl' => $featureUrl])
        @endif
        <a class="editorial-action" href="{{ $featureUrl }}">Read guide <span aria-hidden="true" class="editorial-listing-arrow">→</span></a>
    </div>
</article>
