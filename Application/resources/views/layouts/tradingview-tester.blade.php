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
    @include('includes.tradingview-tester-navbar')
    @yield('content')
    @push('scripts')
        @vite('resources/js/main.js')
    @endpush
    @include('configurations.config')
    @include('global.scripts')
    @include('configurations.widgets')

</body>

</html>
