<div class="bot-exchange-filter mb-3">
    <label class="bot-exchange-filter-label" for="{{ $selectId }}">
        <i class="fas fa-layer-group me-1" aria-hidden="true"></i> Execution scope
    </label>
    <select id="{{ $selectId }}" class="form-select form-select-sm bot-exchange-select" data-bot-exchange-select aria-describedby="{{ $selectId }}-help">
        @foreach ($analytics['options'] as $option)
            <option value="{{ $option['key'] }}">{{ $option['label'] }}</option>
        @endforeach
    </select>
    <p class="bot-exchange-filter-hint mb-0" id="{{ $selectId }}-help">One strategy and webhook; each target has independent trading results. The selected scope applies to both sections.</p>
</div>
