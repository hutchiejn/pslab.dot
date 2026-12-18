{{-- Vendor CSS (loaded separately to preserve asset paths) --}}
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/bootstrap/bootstrap.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/fontawesome/fontawesome.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/aos/aos.min.css') }}">
@stack('styles_libs')
{{-- Custom CSS Bundle --}}
@vite('resources/css/app.css')
<link rel="stylesheet" href="{{ asset('assets/extra/css/toasts.css') }}?v={{ filemtime(public_path('assets/extra/css/toasts.css')) }}">
@stack('styles')
