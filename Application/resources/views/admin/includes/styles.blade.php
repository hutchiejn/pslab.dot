 {{-- Vendor CSS (loaded separately to preserve asset paths) --}}
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/bootstrap/bootstrap.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/fontawesome/fontawesome.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/simplebar/simplebar.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/datatable/datatables.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/sweetalert/sweetalert2.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/counter-cards.min.css') }}">
 @stack('styles_libs')
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/toggle-master/bootstrap-toggle.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/toastr/css/vironeer-toastr.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/select2/select2.min.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/vendor/libs/select2/select2-bootstrap-5-theme.css') }}">
 {{-- Admin CSS Bundle (includes colors.css) --}}
 @vite('resources/css/admin.css')
 @stack('styles')
