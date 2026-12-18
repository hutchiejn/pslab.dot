<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\Language;
use App\Services\Blog\BlogArticlePublishingService;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Validator;

class ArticleController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->has('lang')) {
            $language = Language::where('code', $request->lang)->firstOrFail();
            $filters = $request->validate([
                'category' => ['nullable', 'integer', 'exists:blog_categories,id'],
                'visibility' => ['nullable', Rule::in(['published', 'draft', 'hidden'])],
                'kind' => ['nullable', Rule::in(['pillar', 'supporting', 'blog'])],
                'difficulty' => ['nullable', Rule::in(BlogArticle::DIFFICULTIES)],
                'featured' => ['nullable', Rule::in(['1', '0'])],
                'cover' => ['nullable', Rule::in(['missing', 'present'])],
            ]);
            $query = BlogArticle::where('lang', $language->code)->with(['blogCategory', 'admin', 'language', 'parentArticle'])->withCount('comments');
            if (!empty($filters['category'])) $query->where('category_id', $filters['category']);
            if (($filters['visibility'] ?? null) === 'published') $query->published();
            if (($filters['visibility'] ?? null) === 'draft') $query->where('is_published', false);
            if (($filters['visibility'] ?? null) === 'hidden') $query->where('is_published', true)->whereHas('parentArticle', fn ($parent) => $parent->where('is_published', false));
            if (($filters['kind'] ?? null) === 'pillar') $query->whereNull('parent_article_id')->where(fn ($q) => $q->whereNotNull('silo_path')->orWhereHas('supportingArticles'));
            if (($filters['kind'] ?? null) === 'supporting') $query->whereNotNull('parent_article_id');
            if (($filters['kind'] ?? null) === 'blog') $query->whereNull('silo_path')->whereNull('parent_article_id')->whereDoesntHave('supportingArticles');
            if (!empty($filters['difficulty'])) $query->where('difficulty', $filters['difficulty']);
            if (isset($filters['featured'])) $query->where('is_featured', (string) $filters['featured'] === '1');
            if (($filters['cover'] ?? null) === 'missing') $query->where(fn ($q) => $q->whereNull('image')->orWhere('image', ''));
            if (($filters['cover'] ?? null) === 'present') $query->whereNotNull('image')->where('image', '!=', '');
            $articles = $query->orderByDesc('id')->get();
            $categories = BlogCategory::where('lang', $language->code)->orderBy('name')->get();
            return view('admin.blog.articles.index', ['articles' => $articles, 'active' => $language->name, 'languageCode' => $language->code, 'categories' => $categories, 'filters' => $filters]);
        } else {
            return redirect(url()->current() . '?lang=' . env('DEFAULT_LANGUAGE'));
        }
    }

    /**
     * Create a blog article slug using ajax request
     *
     * @return \Illuminate\Http\Response
     */
    public function slug(Request $request)
    {

        $slug = null;
        if ($request->content != null) {
            $slug = SlugService::createSlug(BlogArticle::class, 'slug', $request->content);
        }
        return response()->json(['slug' => $slug]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $categories = BlogCategory::orderbyDesc('id')->get();
        return view('admin.blog.articles.create', ['categories' => $categories, 'pillars' => $this->pillars()]);
    }

    /**
     * Get categories by lang
     *
     * @return \Illuminate\Http\Response as JSON
     */
    public function getCategories($lang)
    {
        $categories = BlogCategory::where('lang', $lang)->pluck("name", "id");
        if ($categories->count() > 0) {
            return response()->json($categories);
        } else {
            return response()->json(['info' => admin_lang('No categories on this language')]);
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        return $this->save($request);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\BlogArticle  $article
     * @return \Illuminate\Http\Response
     */
    public function show(BlogArticle $article)
    {
        return abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\BlogArticle  $article
     * @return \Illuminate\Http\Response
     */
    public function edit(BlogArticle $article)
    {
        $categories = BlogCategory::where('lang', $article->lang)->orderbyDesc('id')->get();
        return view('admin.blog.articles.edit', ['article' => $article, 'categories' => $categories, 'pillars' => $this->pillars($article)]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\BlogArticle  $article
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, BlogArticle $article)
    {
        return $this->save($request, $article);
    }

    private function save(Request $request, ?BlogArticle $article = null)
    {
        $published = $request->boolean('is_published', $article?->is_published ?? true);
        $slugRule = Rule::unique('blog_articles', 'slug');
        if ($article) {
            $slugRule->ignore($article->id);
        }
        $validator = Validator::make($request->all(), [
            'lang' => ['required', 'string', 'max:3', 'exists:languages,code'],
            'title' => ['required', 'string', 'max:255', 'min:2'],
            'slug' => ['required', 'alpha_dash', 'max:255', $slugRule],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'category' => ['required', 'integer', 'exists:blog_categories,id'],
            'content' => [$published ? 'required' : 'nullable', 'string'],
            'short_description' => [$published ? 'required' : 'nullable', 'string', 'max:200', 'min:2'],
            'is_published' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'difficulty' => ['nullable', 'string', Rule::in(BlogArticle::DIFFICULTIES)],
            'tags_input' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                $tags = BlogArticle::normalizeTags($value);
                if (count($tags) > 10 || collect($tags)->contains(fn ($tag) => \Illuminate\Support\Str::length($tag) > 40)) {
                    $fail('Use at most 10 tags, each no longer than 40 characters.');
                }
            }],
            'parent_article_id' => ['nullable', 'integer', 'exists:blog_articles,id'],
            'silo_cluster' => ['nullable', 'string', Rule::in(array_keys(config('guide-clusters')))],
            'move_to_cluster' => ['nullable', 'string', Rule::in(array_keys(config('guide-clusters')))],
            'move_from_path' => ['required_with:move_to_cluster', 'nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        $data = $validator->validated();
        if (array_key_exists('tags_input', $data)) {
            $data['tags'] = BlogArticle::normalizeTags($data['tags_input']);
        }
        try {
            $saved = app(BlogArticlePublishingService::class)
                ->save($data, $published, $article, authAdmin()->id, $request->file('image'));
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withErrors($exception->validator)->withInput();
        }
        toastr()->success(admin_lang($article ? 'Updated Successfully' : 'Created Successfully'));
        return $article ? back() : redirect(route('articles.index', ['lang' => $saved->lang]));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\BlogArticle  $article
     * @return \Illuminate\Http\Response
     */
    public function destroy(BlogArticle $article)
    {
        if ($article->silo_path || $article->supportingArticles()->exists()) {
            toastr()->error('Save this guide as a draft to remove it from public view. Reassign supporting articles before deleting a pillar.');
            return back();
        }
        $uploadedCover = $article->uploadedCover();
        $article->delete();
        if ($uploadedCover !== null) {
            removeFile($uploadedCover);
        }
        toastr()->success(admin_lang('Deleted Successfully'));
        return back();
    }

    private function pillars(?BlogArticle $article = null)
    {
        return BlogArticle::query()->whereNull('parent_article_id')
            ->when($article, fn ($query) => $query->where('id', '!=', $article->id))
            ->with('blogCategory')->orderBy('title')->get();
    }
}
