@php
    $siteName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
@endphp
<footer class="dash-footer">
    <div class="container-lg">
        <div class="dash-footer-copyright text-center">
            <p class="mb-0">&copy; <span data-year></span>
                {{ $siteName }} - {{ lang('All rights reserved') }}.</p>
        </div>
    </div>
</footer>
