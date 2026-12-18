@props([
    'type' => 'button', // button, submit, reset
    'variant' => 'primary', // primary, secondary, success, danger, warning, info, bot-details
    'size' => 'sm', // sm, md, lg
    'form' => null,
    'processingText' => null,
    'dismiss' => false,
    'disabled' => false,
])

@php
    $btnClass = match($variant) {
        'primary' => 'btn-primary',
        'secondary' => 'btn-secondary',
        'success' => 'btn-success',
        'danger' => 'btn-danger',
        'warning' => 'btn-warning',
        'info' => 'btn-info',
        'bot-details' => 'btn-bot-details',
        default => 'btn-primary',
    };
    
    $sizeClass = match($size) {
        'sm' => 'btn-sm',
        'lg' => 'btn-lg',
        default => '',
    };
    
    $extraAttrs = [];
    
    if ($form) {
        $extraAttrs['form'] = $form;
    }
    
    if ($dismiss) {
        $extraAttrs['data-bs-dismiss'] = 'modal';
    }
    
    if ($processingText) {
        $extraAttrs['data-processing-submit'] = true;
        $extraAttrs['data-processing-text'] = $processingText;
    }
    
    if ($disabled) {
        $extraAttrs['disabled'] = true;
    }
@endphp

<button 
    type="{{ $type }}" 
    class="btn {{ $btnClass }} {{ $sizeClass }} px-4 {{ $attributes->get('class') }}"
    @foreach($extraAttrs as $key => $value)
        @if(is_bool($value))
            {{ $key }}
        @else
            {{ $key }}="{{ $value }}"
        @endif
    @endforeach
    {{ $attributes->except(['class']) }}>
    {{ $slot }}
</button>
