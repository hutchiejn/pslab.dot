<?php

namespace App\Http\Controllers;

use App\Models\BlogArticle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class LearnController extends Controller
{
    public function index(Request $request)
    {
        $clusters = config('guide-clusters', []);
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', Rule::in(array_keys($clusters))],
            'difficulty' => ['nullable', 'string', Rule::in(BlogArticle::DIFFICULTIES)],
            'tag' => ['nullable', 'string', 'max:40'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);
        abort_if($validator->fails(), 400, 'Invalid learning hub filters.');
        $filters = $validator->validated();
        $search = trim($filters['q'] ?? '');
        $topic = $filters['topic'] ?? '';
        $difficulty = $filters['difficulty'] ?? '';
        $tag = \Illuminate\Support\Str::lower(trim($filters['tag'] ?? ''));
        $page = (int) ($filters['page'] ?? 1);

        // SILO URLs are language-independent in the existing guide router.
        // Match its published visibility rules, including unpublished parents.
        $base = BlogArticle::published()->whereNotNull('silo_path')
            ->where(function ($query) use ($clusters): void {
                foreach (array_keys($clusters) as $key) {
                    $query->orWhere('silo_path', 'like', '/'.$key.'/%');
                }
                if (!$clusters) {
                    $query->whereRaw('1 = 0');
                }
            });
        $columns = ['id', 'title', 'slug', 'silo_path', 'image', 'short_description', 'parent_article_id', 'created_at', 'views', 'difficulty', 'tags', 'is_featured'];
        $topics = [];
        $icons = [
            'cryptocurrencies' => 'fa-brands fa-bitcoin',
            'crypto-exchanges' => 'fa-solid fa-right-left',
            'trading-indicators' => 'fa-solid fa-chart-line',
            'tradingview-automation' => 'fa-solid fa-robot',
        ];
        // Count all configured topics in one aggregate instead of one query per topic.
        $counts = [];
        if ($clusters) {
            $expressions = [];
            $bindings = [];
            foreach (array_keys($clusters) as $index => $key) {
                $expressions[] = 'SUM(CASE WHEN silo_path LIKE ? THEN 1 ELSE 0 END) AS topic_'.$index;
                $bindings[] = '/'.$key.'/%';
            }
            $counts = (clone $base)->toBase()->selectRaw(implode(', ', $expressions), $bindings)->first();
        }
        foreach ($clusters as $key => $cluster) {
            $position = array_search($key, array_keys($clusters), true);
            $topics[$key] = [
                'label' => $cluster['heading'],
                'icon' => $icons[$key] ?? 'fa-solid fa-book-open',
                'count' => (int) ($counts->{'topic_'.$position} ?? 0),
                'url' => route($key.'.index'),
            ];
        }

        $filtered = $search !== '' || $topic !== '' || $difficulty !== '' || $tag !== '';
        $discover = !$filtered && $page === 1;
        // Prefer explicitly featured published pillars, then views and stable ID.
        $featured = !$filtered ? (clone $base)->whereNull('parent_article_id')
            ->orderByDesc('is_featured')->orderByDesc('views')->orderBy('id')->first($columns) : null;

        $query = clone $base;
        // Reserve the featured article outside pagination on every unfiltered page.
        if ($featured) {
            $query->whereKeyNot($featured->id);
        }
        if ($topic !== '') {
            $query->where('silo_path', 'like', '/'.$topic.'/%');
        }
        if ($search !== '') {
            // Treat wildcard characters in user input literally on MySQL/SQLite.
            $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($query) use ($term): void {
                $query->whereRaw("title LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("short_description LIKE ? ESCAPE '!'", [$term]);
            });
        }
        if ($difficulty !== '') $query->where('difficulty', $difficulty);
        if ($tag !== '') $query->whereJsonContains('tags', $tag);
        $articles = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(12, $columns, 'page', $page);
        $articles->appends(array_filter(['q' => $search, 'topic' => $topic, 'difficulty' => $difficulty, 'tag' => $tag], fn ($value) => $value !== ''));
        abort_if($page > $articles->lastPage(), 404);

        $guideCount = $articles->total() + ($featured ? 1 : 0);
        $featured = $discover ? $featured : null;
        $canonical = route('learn.index', !$filtered && $page > 1 ? ['page' => $page] : []);
        $response = response()->view('learn.index', compact('topics', 'articles', 'featured', 'search', 'topic', 'discover', 'canonical', 'difficulty', 'tag', 'filtered', 'guideCount'));
        if ($filtered) {
            $response->header('X-Robots-Tag', 'noindex, follow');
        }
        return $response;
    }
}
