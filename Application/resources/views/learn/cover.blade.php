@php
    $editorialCover = $article->editorialCoverUrl();
@endphp
@php
    $coverTopic = $topics[$article->siloCluster()] ?? null;
@endphp
<div class="ratio {{ $ratio ?? 'ratio-16x9' }} rounded overflow-hidden">
    @if ($editorialCover)
        <img src="{{ $editorialCover }}" alt="" class="w-100 h-100" style="object-fit: cover;" loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async" @if ($eager ?? false) fetchpriority="high" @endif>
    @else
        <div class="d-flex flex-column align-items-center justify-content-center gap-2 p-3 border rounded text-center bg-primary bg-opacity-10">
            <i class="{{ $coverTopic['icon'] ?? 'fa-solid fa-book-open' }} text-primary display-5" aria-hidden="true"></i>
            <span class="small fw-semibold text-dark">{{ $coverTopic['label'] ?? 'Learning guide' }}</span>
        </div>
    @endif
</div>
