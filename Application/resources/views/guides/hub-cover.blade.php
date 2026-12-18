<div class="ratio ratio-16x9 rounded overflow-hidden">
    @if (!empty($item['cover_url']))
        <img src="{{ $item['cover_url'] }}" alt="" class="w-100 h-100" loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async" @if ($eager ?? false) fetchpriority="high" @endif style="object-fit: cover;">
    @else
        <div class="border rounded bg-primary bg-opacity-10 d-flex flex-column align-items-center justify-content-center gap-2 p-3 text-center">
            <i class="{{ $topicIcon }} display-5 text-primary" aria-hidden="true"></i>
            <span class="small fw-semibold text-dark">{{ $cluster['heading'] }}</span>
        </div>
    @endif
</div>
