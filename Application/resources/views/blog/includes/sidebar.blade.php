<div class="{{ !empty($embeddedArticleSidebar) ? 'blog-sidebar' : 'col-12 col-xl-3 blog-sidebar' }}">
    @empty($listingSidebar)
    <div class="card-v mb-4">
        <form action="{{ route('blog.index') }}" method="GET">
            <div class="form-search">
                <input type="search" name="search" aria-label="Search blog articles" placeholder="{{ lang('Search…', 'blog') }}"
                    value="{{ request('search') ?? '' }}" required>
                <button class="icon" type="submit" aria-label="Search">
                    <i class="fa fa-search"></i>
                </button>
            </div>
        </form>
    </div>
    @endempty
    {!! ads_blog_page_sidebar_top() !!}
    <div class="card-v mb-4">
        <h5 class="card-v-title mb-4">{{ lang('Categories', 'blog') }}</h5>
        <div class="categories">
            @forelse ($blogCategories as $categoryItem)
                <a href="{{ route('blog.category', $categoryItem->slug) }}" class="category link link-primary {{ (isset($blogCategory) && $blogCategory->id == $categoryItem->id) ? 'active' : '' }}">
                    <span class="category-title">{{ $categoryItem->name }}</span>
                    <i class="fa fa-angle-right"></i>
                </a>
            @empty
                <span class="text-muted">{{ lang('No categories found', 'blog') }}</span>
            @endforelse
        </div>
    </div>
    <div class="card-v">
        <h5 class="card-v-title mb-4">{{ lang('Popular Articles', 'blog') }}</h5>
        <div class="posts">
            @forelse ($popularBlogArticles as $popularBlogArticle)
                <div class="post">
                    <a href="{{ $popularBlogArticle->publicUrl() }}" class="editorial-sidebar-thumb" tabindex="-1" aria-hidden="true">
                        @include('blog.includes.cover', ['article' => $popularBlogArticle, 'compact' => true])
                    </a>
                    <div class="post-info">
                        <div class="post-title h6 card-title">
                            <a href="{{ $popularBlogArticle->publicUrl() }}"
                                class="link link-secondary">{{ $popularBlogArticle->title }}</a>
                        </div>
                        <div class="post-meta">
                            <div class="post-meta-item">
                                <i class="fa-regular fa-calendar"></i>
                                <time>{{ dateFormat($popularBlogArticle->created_at) }}</time>
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <span class="text-muted text-center">{{ lang('No articles found', 'blog') }}</span>
            @endforelse
        </div>
    </div>
</div>
