@props([
    'id' => null,
    'title' => '',
    'size' => 'default', // default, lg, xl
    'backdrop' => 'static',
    'keyboard' => false,
    'headerBg' => true, // Whether to use the background on header/footer
    'footerAlign' => 'end', // start, center, end
    'showCloseButton' => true,
    'theme' => 'light', // light, dark
    'bodyClass' => null, // Override body padding, e.g. "" for no padding, "p-0"
])

@php
    $modalId = $id ?? 'modal_' . uniqid();
    $sizeClass = match($size) {
        'lg' => 'modal-lg',
        'xl' => 'modal-xl',
        default => '',
    };
    
    // Determine theme classes
    $themeClasses = $theme === 'dark' ? 'bot-ui' : '';
    $contentClasses = $theme === 'dark' ? 'bot-panel shadow-lg border-0' : 'shadow-lg border-0';
    $headerFooterBg = $headerBg ? 'style="background: rgba(0,0,0,0.2);"' : '';
    $borderClass = $theme === 'dark' ? 'border-secondary' : 'border-light';
    $titleClass = $theme === 'dark' ? 'text-white' : 'text-dark';

@endphp

<div class="modal fade {{ $themeClasses }}" 
     id="{{ $modalId }}" 
     tabindex="-1" 
     aria-labelledby="{{ $modalId }}Label"
     aria-hidden="true" 
     data-bs-backdrop="{{ $backdrop }}" 
     data-bs-keyboard="{{ $keyboard ? 'true' : 'false' }}">
    <div class="modal-dialog modal-dialog-centered {{ $sizeClass }}">
        <div class="modal-content {{ $contentClasses }}">
            {{-- Header --}}
            @if($title || $showCloseButton || isset($header))
            <div class="modal-header {{ $borderClass }} p-3" {!! $headerFooterBg !!}>
                @if(isset($header))
                    {{ $header }}
                @else
                    <h5 class="modal-title {{ $titleClass }}" id="{{ $modalId }}Label">{{ $title }}</h5>
                @endif
                
                @if($showCloseButton)
                    <button type="button" 
                            class="btn-close {{ $theme === 'dark' ? 'btn-close-white' : '' }}" 
                            data-bs-dismiss="modal" 
                            aria-label="Close"></button>
                @endif
            </div>
            @endif

            {{-- Body --}}
            <div class="modal-body {{ $theme === 'dark' ? 'bot-panel-body' : '' }} {{ $bodyClass ?? 'p-4' }}">
                {{ $slot }}
            </div>

            {{-- Footer --}}
            @if(isset($footer))
            <div class="modal-footer {{ $borderClass }} p-3 d-flex justify-content-{{ $footerAlign }} gap-2" {!! $headerFooterBg !!}>
                {{ $footer }}
            </div>
            @endif
        </div>
    </div>
</div>
