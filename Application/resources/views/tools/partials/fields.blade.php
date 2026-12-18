@foreach ($fields as $key => $field)
    <div @class(['ct-wide' => !empty($field['multiline'])])>
        <label for="ct-{{ $key }}">{{ $field['label'] }}</label>
        @if ($key === 'side')
            <div class="ct-segments" role="group" aria-label="{{ $field['label'] }}">
                @foreach ($field['options'] as $choice)
                    <label><input type="radio" id="{{ $loop->first ? 'ct-side' : 'ct-side-short' }}" name="side" value="{{ $choice }}" @checked($choice === $field['value'])><span>{{ $choice }}</span></label>
                @endforeach
            </div>
        @elseif (isset($field['options']))
            <select class="form-select" id="ct-{{ $key }}" name="{{ $key }}">
                @foreach ($field['options'] as $option)
                    <option @selected($option === $field['value'])>{{ $option }}</option>
                @endforeach
            </select>
        @elseif (!empty($field['multiline']))
            <textarea class="form-control" rows="3" id="ct-{{ $key }}" name="{{ $key }}" required>{{ $field['value'] }}</textarea>
        @else
            <input class="form-control" id="ct-{{ $key }}" type="number" step="any" name="{{ $key }}" value="{{ $field['value'] }}" required>
        @endif
    </div>
@endforeach
