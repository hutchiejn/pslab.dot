@php
    $toolTrail = [
        ['name' => 'Home', 'item' => route('home')],
        ['name' => 'Tools', 'item' => route('tools')],
    ];
    if ($current !== 'Tools') {
        $toolTrail[] = ['name' => $current, 'item' => url()->current()];
    }
@endphp
<x-public-breadcrumbs :items="$toolTrail" />
