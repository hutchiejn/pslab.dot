<div class="editorial-listing-meta">
    @if ($article->parent_article_id)<span>Supporting guide</span>
    @elseif ($article->silo_path)<span>Core guide</span>
    @else<span>{{ lang('Article', 'blog') }}</span>@endif
    @if ($article->difficulty)<span>{{ ucfirst($article->difficulty) }}</span>@endif
    @if ($article->created_at)<time datetime="{{ $article->created_at->toDateString() }}">{{ $article->created_at->format('M j, Y') }}</time>@endif
</div>
