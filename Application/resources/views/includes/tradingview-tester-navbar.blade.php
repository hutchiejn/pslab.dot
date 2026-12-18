@include('includes.navbar', [
    'navbarScrolling' => true,
    'toolOnlyNavbar' => true,
    'mainHomeUrl' => $mainHomeUrl ?? route('home'),
    'mainLoginUrl' => $mainLoginUrl ?? route('login'),
    'mainRegisterUrl' => $mainRegisterUrl ?? route('register'),
])
