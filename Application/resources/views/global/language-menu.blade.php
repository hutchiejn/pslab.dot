@if (data_get($settings ?? null, 'actions.language_menu_status', false) && count($languages ?? []) > 1)
    <div class="drop-down languages" data-dropdown data-dropdown-position="top">
        <button type="button" class="drop-down-btn" aria-expanded="false" aria-controls="navbar-language-menu" aria-label="{{ lang('Language') }}">
            <div class="language-img">
                <img src="{{ getLangFlag() }}" alt="{{ getLangName() }}" />
            </div>
            <span>{{ getLangName() }}</span>
            <i class="fa fa-angle-down ms-2"></i>
        </button>
        <div class="drop-down-menu" id="navbar-language-menu">
            @foreach ($languages as $language)
                <a href="{{ langURL($language->code) }}"
                    class="drop-down-item {{ getLang() == $language->code ? 'active' : '' }}" @if (getLang() == $language->code) aria-current="true" @endif>
                    <div class="language-img">
                        <img src="{{ asset($language->flag) }}" alt="{{ $language->name }}" />
                    </div>
                    <span>{{ $language->name }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif
