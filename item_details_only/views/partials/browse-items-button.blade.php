@if(env('MARKETPLACE_ON') == 1)
    <a href="{{ localizedRoute('items.index') }}" class="btn btn-outline-primary btn-md">
        <span>{{ translate('Browse Items') }}</span>
        <i class="fa-solid fa-arrow-right fa-rtl ms-2"></i>
    </a>
@else
    <a href="{{ localizedRoute('blog.index') }}" class="btn btn-outline-primary btn-md">
        <span>{{ translate('Browse Articles') }}</span>
        <i class="fa-solid fa-arrow-right fa-rtl ms-2"></i>
    </a>
@endif
