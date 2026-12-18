<hr class="my-4">
<h5 class="mb-3">{{ admin_lang('Navigation presentation') }}</h5>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="menu-placement">{{ admin_lang('Placement') }}</label>
        <select id="menu-placement" name="placement" class="form-select" required aria-describedby="placement-help">
            @foreach (['auto' => 'Automatic (recommended)', 'primary' => 'Primary navigation', 'more' => 'More dropdown'] as $value => $label)
                <option value="{{ $value }}" @selected(old('placement', $navbarMenu->placement ?? 'auto') === $value)>{{ admin_lang($label) }}</option>
            @endforeach
        </select>
        <div class="form-text" id="placement-help">{{ admin_lang('Applies to individual links. Promoted links use the saved menu order, after fixed workspace links. Excess primary links and labels longer than 20 display-width units move into More.') }}</div>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="menu-audience">{{ admin_lang('Audience') }}</label>
        <select id="menu-audience" name="audience" class="form-select" required aria-describedby="audience-help">
            @foreach (['all' => 'Everyone', 'guest' => 'Guests only', 'user' => 'Signed-in users only', 'hidden' => 'Hidden'] as $value => $label)
                <option value="{{ $value }}" @selected(old('audience', $navbarMenu->audience ?? 'all') === $value)>{{ admin_lang($label) }}</option>
            @endforeach
        </select>
        <div class="form-text" id="audience-help">{{ admin_lang('A hidden or restricted group also hides its children. Visibility does not grant or revoke route permissions.') }}</div>
    </div>
</div>
<div class="note note-info mt-3 mb-0">
    {{ admin_lang('Dashboard and Trading Bots remain fixed for signed-in users. Tools and Learn catalog entries are managed separately from custom navigation links. Moving a directory link into More makes it a direct link.') }}
</div>
