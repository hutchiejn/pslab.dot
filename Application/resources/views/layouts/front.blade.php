<!DOCTYPE html>
<html lang="{{ getLang() }}" class="psl-modal-stable psl-public-modal-theme">

<head>
    @include('global.head')
    @push('styles')
        @vite('resources/css/main.css')
    @endpush
    @include('global.styles')
    {!! head_code() !!}
</head>

<body>
    @include('includes.navbar')

    @yield('content')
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
