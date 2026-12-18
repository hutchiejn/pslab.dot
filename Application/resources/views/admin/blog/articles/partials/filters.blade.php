<form action="{{ route('articles.index') }}" method="GET" class="card p-3 mb-3" data-editorial-filters>
    <input type="hidden" name="lang" value="{{ $languageCode }}">
    <div class="row g-3 align-items-end">
        <div class="col-sm-6 col-lg-4">
            <label for="filter-category" class="form-label">Category</label>
            <select id="filter-category" name="category" class="form-select">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        @foreach (['visibility' => ['Published status', ['published' => 'Publicly visible', 'draft' => 'Draft', 'hidden' => 'Hidden by draft pillar']], 'kind' => ['Article type', ['pillar' => 'Core guide', 'supporting' => 'Supporting guide', 'blog' => 'Regular blog']], 'difficulty' => ['Difficulty', array_combine(\App\Models\BlogArticle::DIFFICULTIES, array_map('ucfirst', \App\Models\BlogArticle::DIFFICULTIES))], 'featured' => ['Featured', ['1' => 'Featured', '0' => 'Not featured']], 'cover' => ['Cover', ['missing' => 'Missing cover', 'present' => 'Has cover']]] as $name => [$label, $options])
            <div class="col-sm-6 col-lg-4">
                <label for="filter-{{ $name }}" class="form-label">{{ $label }}</label>
                <select id="filter-{{ $name }}" name="{{ $name }}" class="form-select">
                    <option value="">All</option>
                    @foreach ($options as $value => $text)
                        <option value="{{ $value }}" @selected((string) ($filters[$name] ?? '') === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
        <button class="btn btn-primary" type="submit">Apply filters</button>
        <a class="btn btn-secondary" href="{{ route('articles.index', ['lang' => $languageCode]) }}">Reset</a>
        <span class="small text-muted ms-auto">{{ $articles->count() }} matching articles</span>
    </div>
</form>
