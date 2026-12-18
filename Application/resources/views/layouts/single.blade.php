<!DOCTYPE html>
<html lang="{{ getLang() }}" class="psl-modal-stable psl-public-modal-theme @yield('html_class')" data-default-theme="@yield('default_theme')">

<head>
    @include('global.head')
    @push('styles')
        @vite('resources/css/main.css')
    @endpush
    @include('global.styles')
    {!! head_code() !!}
</head>

<body>
    @if (trim($__env->yieldContent('editorial_listing')) === '1')
        <a class="editorial-skip-link" href="#main-content">Skip to main content</a>
    @endif
    @include('includes.navbar')
    
    @unless (trim($__env->yieldContent('editorial_listing')) === '1')
    <div class="ldp-bg-grid" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-1" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-2" aria-hidden="true"></div>
    <div class="ldp-blob ldp-blob-3" aria-hidden="true"></div>
    
    @endunless

    <div class="section @if (trim($__env->yieldContent('editorial_listing')) === '1') editorial-listing-section @endif">
        <div class="container">
            <div class="section-inner" @unless (trim($__env->yieldContent('editorial_listing')) === '1') data-aos="fade-zoom-in" data-aos-duration="2000" @endunless>
                @yield('content')
            </div>
        </div>
    </div>
    
    @include('includes.footer')
    @push('scripts')
        {{-- Main bundle includes: main/app.js --}}
        @vite('resources/js/main.js')
    @endpush
    @include('configurations.config')
    @include('configurations.widgets')
    @include('global.scripts')
</body>

</html>
