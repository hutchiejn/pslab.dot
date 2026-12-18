@php
    $brandName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
    $lightThemeLogo = asset(data_get($settings ?? null, 'media.dark_logo', 'images/logo-dark.png'));
    $darkThemeLogo = asset(data_get($settings ?? null, 'media.light_logo', 'images/logo-light.png'));
@endphp
<img class="logo-dark"
     src="{{ $lightThemeLogo }}"
     alt="{{ $brandName }}">
<img class="logo-light d-none"
     src="{{ $darkThemeLogo }}"
     alt="{{ $brandName }}">
