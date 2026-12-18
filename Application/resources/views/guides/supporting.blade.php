@php
    $supportingPages = [];
    foreach (config($clusterKey) as $childSlug => $child) {
        if (($child['parent'] ?? null) === $slug) {
            $supportingPages[route($clusterKey . '.show', $childSlug)] = $child['label'];
        }
    }
    foreach ($guide['articles'] ?? [] as $childSlug => $child) {
        $supportingPages[route($clusterKey . '.article', [$slug, $childSlug])] = $child['label'];
    }
@endphp

@if ($supportingPages)
    <nav class="mb-4" aria-labelledby="supporting-guides-title">
        <h2 class="h4" id="supporting-guides-title">Explore {{ $guide['label'] }}</h2>
        <ul class="list-unstyled d-flex flex-wrap gap-3 mb-0">
            @foreach ($supportingPages as $href => $label)
                <li><a class="link text-reset text-decoration-underline" href="{{ $href }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif
