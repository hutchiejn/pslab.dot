@include('vendor.emails.default', [
    'body' => $emailBody ?? '',
    'short_codes' => [],
])
