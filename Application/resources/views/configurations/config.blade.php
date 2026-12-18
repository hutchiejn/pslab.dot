@php
   
    $sharedSettings = $settings ?? null;
    $primaryColor = data_get($sharedSettings, 'colors.secondary_color', data_get(settings('colors'), 'secondary_color', '#8b5cf6'));
    $secondaryColor = data_get($sharedSettings, 'colors.primary_color', data_get(settings('colors'), 'primary_color', '#6f42c1'));
    $themeMode = data_get($sharedSettings, 'theme.mode_default', data_get(settings('theme'), 'mode_default', 'dark'));
    $pageDefaultTheme = trim($__env->yieldContent('default_theme'));
@endphp
<script>
    "use strict";
    const config = {
        lang: "{{ getLang() }}",
        baseURL: "{{ url('/') }}",
        countryCode: "{{ ipInfo()->location->country_code == 'Other' ? 'US' : ipInfo()->location->country_code }}",
        primaryColor: "{{ $primaryColor }}",
        secondaryColor: "{{ $secondaryColor }}",
        themeMode: @if($pageDefaultTheme) document.documentElement.dataset.theme || @json($pageDefaultTheme) @else @json($themeMode) @endif,
        copiedToClipboardSuccess: "{{ lang('Copied to clipboard') }}",
        actionConfirm: "{{ lang('Are you sure?') }}",
        generatorPromptError: "{{ lang('Enter what do you want to generate', 'home page') }}",
        generatorSamplesError: "{{ lang('Please choose how many samples you want to generate', 'home page') }}",
        generatorSizeError: "{{ lang('Image size cannot be empty', 'home page') }}",
        translates: {
            viewImage: "{{ lang('View Image') }}",
        }
    };
</script>
@stack('config')
<script>
    "use strict";
    let configObjects = JSON.stringify(config),
        getConfig = JSON.parse(configObjects);
</script>
