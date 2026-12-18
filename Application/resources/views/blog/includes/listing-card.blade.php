@php
    $editorialCover = $article->editorialCoverUrl();
@endphp
<article class="editorial-listing-card{{ ($showTags ?? false) && $article->tags ? ' editorial-card-linked-resources' : '' }}" data-editorial-card @unless ($editorialCover) data-editorial-text-only @endunless>
    @if ($editorialCover)
        <div class="editorial-listing-card-cover"><img src="{{ $editorialCover }}" alt="" loading="lazy" decoding="async"></div>
    @endif
    <div class="editorial-listing-topic">{{ $topicLabel ?? $topics[$article->siloCluster()] ?? $article->blogCategory?->name ?? lang('Blog', 'blog') }}</div>
    <h3><a href="{{ $article->publicUrl() }}">{{ $article->title }}</a></h3>
    <p>{{ $article->short_description }}</p>
    @if (($showTags ?? false) && $article->tags)
        <div class="editorial-guide-tags" aria-label="Guide tags">
            @foreach ($article->tags as $itemTag)
                <a href="{{ route('learn.index', ['tag' => $itemTag]) }}">#{{ $itemTag }}</a>
            @endforeach
        </div>
    @endif
    <div class="editorial-listing-card-footer">
        @include('blog.includes.listing-meta', ['article' => $article])
        <span aria-hidden="true" class="editorial-listing-arrow">→</span>
    </div>
</article>
