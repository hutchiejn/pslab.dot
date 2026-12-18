<nav class="article-reader-toc mt-2" aria-label="On this page">
    <ul class="list-unstyled mb-0">
        @foreach ($readingSections as $section)
            <li class="{{ $section['level'] > 2 ? 'article-toc-nested' : '' }}">
                <a class="article-toc-link" href="#{{ $section['id'] }}">{{ $section['label'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
