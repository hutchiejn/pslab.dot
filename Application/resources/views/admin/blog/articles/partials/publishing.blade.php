<div class="mb-3">
    <label for="article-status" class="form-label">Publication status</label>
    <select id="article-status" name="is_published" class="form-select">
        <option value="0" @selected((int) old('is_published', $article?->is_published ?? false) === 0)>Draft</option>
        <option value="1" @selected((int) old('is_published', $article?->is_published ?? false) === 1)>Published</option>
    </select>
    <p class="form-text mb-0">Draft topics can start with a title, slug, language, and category. Add the article content and short description before publishing.</p>
</div>

@php($clusters = config('guide-clusters'))
@if (!$article?->silo_path)
    <div class="mb-3">
        <label for="article-cluster" class="form-label">SEO cluster</label>
        <select id="article-cluster" name="silo_cluster" class="form-select" aria-describedby="article-cluster-help">
            <option value="">None</option>
            @foreach ($clusters as $key => $cluster)
                <option value="{{ $key }}" @selected(old('silo_cluster') === $key)>{{ $cluster['heading'] }}</option>
            @endforeach
        </select>
        <p id="article-cluster-help" class="form-text mb-0" aria-live="polite">Choose a cluster for a pillar article. Supporting articles inherit their parent’s cluster.</p>
        @error('silo_cluster')
            <p class="text-danger mb-0">{{ $message }}</p>
        @enderror
    </div>
    @push('scripts')
        <script>
            (() => {
                const cluster = document.getElementById('article-cluster');
                const parent = document.getElementById('article-pillar');
                const help = document.getElementById('article-cluster-help');
                const defaultHelp = help.textContent;
                let pillarCluster = cluster.value;

                function syncCluster() {
                    const inherited = parent.selectedOptions[0]?.dataset.cluster;
                    cluster.disabled = Boolean(parent.value);
                    cluster.value = cluster.disabled ? (inherited || '') : pillarCluster;
                    help.textContent = cluster.disabled
                        ? (inherited ? 'Inherited from the parent article.' : 'The selected parent has no SEO cluster.')
                        : defaultHelp;
                }

                cluster.addEventListener('change', () => { pillarCluster = cluster.value; });
                jQuery(parent).on('change', syncCluster);
                syncCluster();
            })();
        </script>
    @endpush
@endif

<div class="mb-3">
    <label for="article-pillar" class="form-label">Parent article</label>
    <select id="article-pillar" name="parent_article_id" class="form-select select2" data-allow-clear="true" @disabled($article?->silo_path)>
        <option value="">None (standalone or pillar)</option>
        @foreach ($pillars as $pillar)
            <option value="{{ $pillar->id }}" data-cluster="{{ $pillar->siloCluster() }}"
                @selected(old('parent_article_id', $article?->parent_article_id) == $pillar->id)>
                {{ $pillar->title }} ({{ $pillar->blogCategory->name }}, {{ strtoupper($pillar->lang) }})
                @if ($pillar->silo_path)
                    · {{ $clusters[$pillar->siloCluster()]['heading'] ?? '' }}
                @endif
            </option>
        @endforeach
    </select>
    @unless ($article?->silo_path)
        <p class="form-text mb-0">Choose a pillar in the same category and language. Supporting articles are public while both articles are published.</p>
    @endunless
</div>

@if ($article?->silo_path)
    <p class="form-text mb-1">SEO cluster <strong>{{ $clusters[$article->siloCluster()]['heading'] ?? '' }}</strong></p>
    <p class="form-text mb-3">Guide URL <span class="text-break">{{ $article->publicUrl() }}</span></p>
    @if ($article->parent_article_id)
        <p class="form-text">To move this guide, edit its <a href="{{ route('articles.edit', $article->parent_article_id) }}">parent article</a>.</p>
    @else
        <details class="mb-3" @if($errors->has('move_to_cluster') || old('move_to_cluster')) open @endif>
            <summary>Move to another cluster</summary>
            <label for="move-to-cluster" class="form-label mt-2">Destination cluster</label>
            <input type="hidden" name="move_from_path" value="{{ $article->silo_path }}">
            <select id="move-to-cluster" name="move_to_cluster" class="form-select">
                <option value="">Keep current cluster</option>
                @foreach ($clusters as $key => $cluster)
                    @continue($key === $article->siloCluster())
                    <option value="{{ $key }}" data-url="{{ url($key.'/'.\Illuminate\Support\Str::afterLast($article->silo_path, '/')) }}"
                        @selected(old('move_from_path') === $article->silo_path && old('move_to_cluster') === $key)>{{ $cluster['heading'] }}</option>
                @endforeach
            </select>
            <p class="form-text mb-1">Save to move this article and all its supporting guides. Old links will redirect to their new URLs.</p>
            <output id="move-guide-preview" for="move-to-cluster" class="form-text text-break"></output>
            @error('move_to_cluster') <p class="text-danger">{{ $message }}</p> @enderror
        </details>
        @push('scripts')
            <script>
                (() => {
                    const select = document.getElementById('move-to-cluster');
                    const preview = document.getElementById('move-guide-preview');
                    function showDestination() {
                        const url = select.selectedOptions[0]?.dataset.url;
                        preview.textContent = url ? 'New guide URL: ' + url : '';
                    }
                    select.addEventListener('change', showDestination);
                    showDestination();
                })();
            </script>
        @endpush
    @endif
@endif
