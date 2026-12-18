<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Signing Out...</title>
@include('global.apple-touch-icon')
</head>
<body>
    <form id="logoutBridgeForm" method="POST" action="{{ $logoutUrl }}">
        @csrf
        @if (!empty($returnTo))
            <input type="hidden" name="return_to" value="{{ $returnTo }}">
        @endif
    </form>
    <script>
        document.getElementById('logoutBridgeForm').submit();
    </script>
    <noscript>
        <p>Continue to sign out.</p>
        <button type="submit" form="logoutBridgeForm">Sign out</button>
    </noscript>
</body>
</html>
