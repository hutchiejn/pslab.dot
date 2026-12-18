<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Methods\ReCaptchaValidation;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogComment;
use App\Services\Blog\BlogArticleContentService;
use App\Services\Blog\SiloGuideCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Validator;

class BlogController extends Controller
{
    public function index(Request $request)
    {
        return $this->editorialListing($request, 'blog.index');
    }

    public function categories()
    {
        $blogCategories = BlogCategory::where('lang', getLang())->orderBy('name')->get();
        return view('blog.categories', ['blogCategories' => $blogCategories]);
    }

    public function category(Request $request, $slug)
    {
        $blogCategory = BlogCategory::where([['lang', getLang()], ['slug', $slug]])->first();
        if (!$blogCategory) {
            return redirect()->route('blog.index');
        }

        $blogCategory->increment('views');
        return $this->editorialListing($request, 'blog.category', $blogCategory);
    }

    public function articles(Request $request)
    {
        return $this->editorialListing($request, 'blog.articles');
    }

    private function editorialListing(Request $request, string $view, ?BlogCategory $blogCategory = null)
    {
        $topics = [
            'cryptocurrencies' => 'Cryptocurrency',
            'crypto-exchanges' => 'Exchanges',
            'trading-indicators' => 'Indicators',
            'tradingview-automation' => 'Automation',
        ];
        $validator = Validator::make($request->query(), [
            'topic' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys($topics))],
            'search' => ['nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);
        abort_if($validator->fails(), 400, 'Invalid blog filters.');
        $filters = $validator->validated();
        $topic = $filters['topic'] ?? '';
        $search = trim($filters['search'] ?? '');
        $page = (int) ($filters['page'] ?? 1);
        $columns = ['id', 'category_id', 'title', 'slug', 'silo_path', 'parent_article_id', 'image', 'short_description', 'created_at', 'difficulty'];
        $base = BlogArticle::published()->where('lang', getLang());
        $articles = (clone $base)->with('blogCategory:id,name,slug');
        if ($blogCategory) {
            $articles->where('category_id', $blogCategory->id);
        }
        if ($topic !== '') {
            $articles->where('silo_path', 'like', '/'.$topic.'/%');
        }
        if ($search !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $articles->where(function ($query) use ($term) {
                foreach (['title', 'slug', 'content', 'short_description'] as $column) {
                    $query->orWhereRaw($column." LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        // Select the same featured guide for every unfiltered blog page so it is
        // excluded consistently from the paginated grid (not only on page one).
        $featured = null;
        if ($view === 'blog.index' && $topic === '' && $search === '') {
            $featured = (clone $base)->whereNotNull('silo_path')->whereNull('parent_article_id')
                ->with('blogCategory:id,name,slug')
                ->orderByDesc('is_featured')
                ->orderByRaw('CASE WHEN is_featured = 0 AND silo_path = ? THEN 0 ELSE 1 END', ['/tradingview-automation/how-it-works'])
                ->orderByDesc('views')->orderBy('id')->first($columns);
            if ($featured) {
                $articles->whereKeyNot($featured->id);
            }
        }

        $blogArticles = $articles->latest('created_at')->orderByDesc('id')->paginate(9, $columns, 'page', $page)->appends(array_filter([
            'search' => $search, 'topic' => $topic,
        ], fn ($value) => $value !== ''));
        abort_if($page > $blogArticles->lastPage(), 404);
        $articleCount = $blogArticles->total() + ($featured ? 1 : 0);
        $showFeatured = $blogArticles->currentPage() === 1 ? $featured : null;
        $popular = collect();
        if ($view === 'blog.index' && $topic === '' && $search === '' && $blogArticles->currentPage() === 1) {
            $excluded = $blogArticles->pluck('id')->all();
            if ($featured) {
                $excluded[] = $featured->id;
            }
            $popular = (clone $base)->whereNotIn('id', $excluded)->where('views', '>', 0)
                ->with('blogCategory:id,name,slug')->orderByDesc('views')->orderBy('id')->limit(3)->get($columns);
        }
        $blogCategories = BlogCategory::where('lang', getLang())->orderBy('name')->get(['id', 'name', 'slug']);

        $showListingAd = $view !== 'blog.articles';

        $filtered = $search !== '' || $topic !== '';
        $canonical = $request->url().(!$filtered && $page > 1 ? '?page='.$page : '');
        $response = response()->view($view, compact('blogArticles', 'blogCategory', 'topics', 'topic', 'search', 'showFeatured', 'popular', 'blogCategories', 'showListingAd', 'articleCount', 'filtered', 'canonical'));
        if ($filtered) {
            $response->header('X-Robots-Tag', 'noindex, follow');
        }
        return $response;
    }

    public function article($slug, BlogArticleContentService $blogArticleContentService)
    {
        $lookup = BlogArticle::where(['lang' => getLang(), 'slug' => $slug]);
        $article = (clone $lookup)->published()->first();
        if ($article?->silo_path) {
            return redirect()->to($article->publicUrl(), 301);
        }
        abort_if(!$article && $lookup->exists(), 404);

        return $article
            ? $this->renderArticle($article, $blogArticleContentService)
            : redirect()->route('blog.index');
    }

    public function guideHub(string $clusterKey)
    {
        $cluster = config('guide-clusters')[$clusterKey];
        $guides = $this->clusterGuides($clusterKey);

        // Only actual published database children are promoted on the hub.
        // Keep configuration-backed pillars available before the SILO import.
        $publishedGuides = BlogArticle::published()->where('silo_path', 'like', '/'.$clusterKey.'/%')
            ->orderByDesc('views')->orderBy('id')
            ->get(['id', 'silo_path', 'title', 'short_description', 'image', 'parent_article_id', 'views', 'is_featured', 'difficulty']);
        $childrenByParent = $publishedGuides->whereNotNull('parent_article_id')->groupBy('parent_article_id');
        $pillars = $publishedGuides->whereNull('parent_article_id')->keyBy('silo_path');
        $hubGuides = [];
        foreach ($guides as $slug => $guide) {
            if (isset($guide['parent'])) {
                continue;
            }
            $article = $pillars->get('/'.$clusterKey.'/'.$slug);
            $hubGuides[$slug] = array_replace($guide, [
                'url' => $article ? $article->publicUrl() : route($clusterKey.'.show', $slug),
                'children' => $article ? $childrenByParent->get($article->id, collect()) : collect(),
                'views' => $article?->views ?? 0,
                'is_featured' => $article?->is_featured ?? false,
                'difficulty' => $article?->difficulty,
            ]);
        }
        $featuredSlug = collect($hubGuides)->sortBy([['is_featured', 'desc'], ['views', 'desc']])->keys()->first();
        $publishedCount = $publishedGuides->count();

        return view($cluster['hub_view'] ?? 'guides.index', compact(
            'clusterKey', 'cluster', 'guides', 'hubGuides', 'featuredSlug', 'publishedCount'
        ));
    }

    public function guide(string $clusterKey, string $slug, ?string $articleSlug = null)
    {
        $path = '/'.$clusterKey.'/'.$slug;
        $guidePath = $articleSlug === null ? $path : $path.'/'.$articleSlug;
        $lookup = BlogArticle::where('silo_path', $guidePath);
        if ($article = (clone $lookup)->published()->first()) {
            return $this->renderArticle($article, app(BlogArticleContentService::class));
        }
        abort_if($lookup->exists(), 404);
        $owner = DB::table('blog_guide_paths')->where('path', $guidePath)->value('article_id');
        if ($owner) {
            $target = BlogArticle::published()->findOrFail($owner);
            $query = request()->getQueryString();
            return redirect()->to($target->publicUrl().($query ? '?'.$query : ''), 301, ['Cache-Control' => 'no-store']);
        }

        $cluster = config('guide-clusters')[$clusterKey];
        $guides = config($clusterKey);
        $guide = $guides[$slug] ?? abort(404);
        if ($articleSlug !== null) {
            $parentGuide = $guide;
            $guide = $parentGuide['articles'][$articleSlug] ?? abort(404);

            return view('guides.show', compact('clusterKey', 'cluster', 'guide', 'slug', 'parentGuide', 'articleSlug'));
        }

        if (!empty($guide['related'])) {
            $guides = $this->clusterGuides($clusterKey);
        }

        return view($guide['view'] ?? 'guides.show', compact('clusterKey', 'cluster', 'guide', 'slug', 'guides'));
    }

    private function clusterGuides(string $clusterKey): array
    {
        $guides = config($clusterKey);
        foreach (DB::table('blog_guide_paths')->join('blog_articles', 'article_id', '=', 'blog_articles.id')
            ->where('path', 'like', '/'.$clusterKey.'/%')->whereColumn('path', '!=', 'silo_path')->pluck('path') as $oldPath) {
            unset($guides[Str::after($oldPath, '/'.$clusterKey.'/')]);
        }
        // Direct URLs may be legacy flat children; only published pillars belong on the hub.
        $directGuides = BlogArticle::where('silo_path', 'like', '/'.$clusterKey.'/%')
            ->where('silo_path', 'not like', '/'.$clusterKey.'/%/%')->orderBy('id')
            ->get(['silo_path', 'title', 'short_description', 'image', 'is_published', 'parent_article_id']);
        foreach ($directGuides as $pillar) {
            $slug = Str::afterLast($pillar->silo_path, '/');
            if (!$pillar->is_published || $pillar->parent_article_id) {
                unset($guides[$slug]);
                continue;
            }
            $guides[$slug] = array_replace($guides[$slug] ?? [], [
                'label' => $pillar->title,
                'summary' => $pillar->short_description,
                'cover_url' => $pillar->editorialCoverUrl(),
            ]);
            unset($guides[$slug]['parent']);
        }

        return $guides;
    }

    private function renderArticle(BlogArticle $article, BlogArticleContentService $renderer)
    {
        BlogArticle::withoutTimestamps(fn () => $article->increment('views'));
        $article->load(['parentArticle', 'blogCategory', 'admin']);
        $supportingArticles = $article->supportingArticles()->published()->orderBy('id')->get();
        $relatedArticles = $article->parentArticle
            ? $article->parentArticle->supportingArticles()->published()->whereKeyNot($article->id)->orderBy('id')->get()
            : collect();
        $breadcrumbs = [];
        $guideLinks = [];
        $relatedGuideLinks = [];
        if ($article->silo_path || $article->parentArticle || $supportingArticles->isNotEmpty()) {
            $clusterKey = $article->siloCluster();
            $cluster = config('guide-clusters')[$clusterKey] ?? null;
            $breadcrumbs[] = ['name' => 'Home', 'item' => route('home')];
            $breadcrumbs[] = $cluster
                ? ['name' => 'Learn', 'item' => route('learn.index')]
                : ['name' => 'Blog', 'item' => route('blog.index')];
            if ($cluster) {
                $breadcrumbs[] = ['name' => $cluster['heading'], 'item' => route($clusterKey.'.index')];
            } elseif ($article->blogCategory) {
                $breadcrumbs[] = ['name' => $article->blogCategory->name, 'item' => route('blog.category', $article->blogCategory->slug)];
            }
            if ($article->parentArticle) {
                $breadcrumbs[] = ['name' => $article->parentArticle->title, 'item' => $article->parentArticle->publicUrl()];
            }
            $breadcrumbs[] = ['name' => $article->title, 'item' => $article->publicUrl()];
            if ($cluster) {
                $relatedGuideLinks = $this->relatedGuideLinks($article, $supportingArticles->concat($relatedArticles)->pluck('id')->all());
                foreach ($cluster['guide_links'] ?? [] as $name => $label) {
                    if (\Illuminate\Support\Facades\Route::has($name)) {
                        $guideLinks[] = ['url' => route($name), 'label' => $label];
                    }
                }
            }
        }

        $reading = $renderer->renderForReading($article->content, in_array($article->silo_path, [
            '/crypto-exchanges/binance', '/crypto-exchanges/bybit',
        ], true));
        if (!$article->silo_path && !$article->parentArticle && $supportingArticles->isEmpty() && $relatedArticles->isEmpty()) {
            $relatedArticles = BlogArticle::published()->where('category_id', $article->category_id)
                ->where('lang', $article->lang)->whereKeyNot($article->id)->latest('id')->limit(3)->get();
        }
        $articleTools = [];
        if ($article->siloCluster() && \Illuminate\Support\Facades\Route::has('tools.crypto')) {
            foreach (collect(config('crypto-tools', []))->where('guide', $article->siloCluster())->take(3) as $slug => $tool) {
                $articleTools[] = ['label' => $tool['name'], 'description' => $tool['description'], 'url' => route('tools.crypto', $slug)];
            }
        }
        if (in_array($article->siloCluster(), ['tradingview-automation', 'trading-indicators'], true)
            && \Illuminate\Support\Facades\Route::has('tools.tradingview-strategy-tester')) {
            $articleTools[] = ['label' => 'TradingView Strategy Tester', 'description' => 'Review strategy backtest results.', 'url' => route('tools.tradingview-strategy-tester')];
        }

        return view('blog.article', [
            'blogArticle' => $article,
            'blogArticleComments' => $article->comments()->with('user')->where('status', 1)->get(),
            'renderedContent' => $reading['html'],
            'readingSections' => $reading['sections'],
            'readingMinutes' => $reading['minutes'],
            'articleTools' => $articleTools,
            'supportingArticles' => $supportingArticles,
            'relatedArticles' => $relatedArticles,
            'breadcrumbs' => $breadcrumbs,
            'guideLinks' => $guideLinks,
            'relatedGuideLinks' => $relatedGuideLinks,
        ]);
    }

    /** Keep legacy editorial links while respecting draft visibility and moved URLs. */
    private function relatedGuideLinks(BlogArticle $article, array $excludeIds): array
    {
        $paths = app(SiloGuideCatalog::class)->relatedPaths($article->silo_path);
        if (!$paths) {
            return [];
        }
        $direct = BlogArticle::whereIn('silo_path', $paths)->pluck('id', 'silo_path');
        $aliases = DB::table('blog_guide_paths')->whereIn('path', $paths)->pluck('article_id', 'path');
        $targets = BlogArticle::published()->whereIn('id', $direct->values()->merge($aliases->values())->unique()->all())->get(['id', 'title', 'slug', 'silo_path'])->keyBy('id');
        $links = [];
        $seen = array_fill_keys(array_merge([$article->id], $excludeIds), true);
        foreach ($paths as $path) {
            $id = $direct->get($path) ?? $aliases->get($path);
            if ($id) {
                if (!isset($seen[$id]) && ($target = $targets->get($id))) {
                    $links[] = ['url' => $target->publicUrl(), 'label' => $target->title];
                    $seen[$id] = true;
                }
                continue;
            }
            // Before import, still link to a valid configuration-backed guide.
            $parts = explode('/', ltrim($path, '/'));
            $guide = config($parts[0], [])[$parts[1]] ?? [];
            $guide = isset($parts[2]) ? ($guide['articles'][$parts[2]] ?? []) : $guide;
            if (isset($guide['label'])) {
                $links[] = ['url' => url($path), 'label' => $guide['label']];
            }
        }
        return $links;
    }

    public function comment(Request $request, $slug)
    {
        if (!Auth::check()) {
            toastr()->error(lang('Login is required to post comments', 'blog'));
            return back();
        }
        $blogArticle = BlogArticle::published()->where('slug', $slug)->with('admin')->firstOrFail();
        $validator = Validator::make($request->all(), [
            'comment' => ['required', 'string'],
        ] + app(ReCaptchaValidation::class)->validate());
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }
        $comment = BlogComment::create([
            'user_id' => authUser()->id,
            'article_id' => $blogArticle->id,
            'comment' => $request->comment,
        ]);
        if ($comment) {
            $title = admin_lang('New comment waiting review');
            $image = asset('images/notifications/comment.png');
            $link = route('comments.index');
            adminNotify($title, $image, $link);
            toastr()->success(lang('Your comment is under review it will be published soon', 'blog'));
            return back();
        }
    }
}
