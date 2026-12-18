<span class="{{ $class }} tl-catalog-logo" aria-hidden="true">
    <span class="tl-catalog-fallback">{{ $fallback }}</span>
    @if ($url)
        <img src="{{ $url }}" alt="" width="{{ $size }}" height="{{ $size }}" referrerpolicy="no-referrer"
            onerror="this.hidden = true">
    @endif
</span>
