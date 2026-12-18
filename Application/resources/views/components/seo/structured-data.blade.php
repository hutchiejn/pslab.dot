@props(['type', 'data'])

@php
use App\Helpers\SeoHelper;

$output = match($type) {
    'software' => SeoHelper::softwareApplicationSchema($data),
    'webpage-list' => SeoHelper::webPageWithItemListSchema($data),
    'breadcrumb' => SeoHelper::breadcrumbSchema($data),
    default => ''
};
@endphp

{!! $output !!}
