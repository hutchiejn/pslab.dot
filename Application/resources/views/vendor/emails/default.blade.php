@php
    $renderedBody = \App\Support\MailTemplateRenderer::render($body, $short_codes ?? []);
@endphp

{!! $renderedBody !!}
