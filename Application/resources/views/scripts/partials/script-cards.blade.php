@foreach($scripts as $script)
    @include('scripts.partials.script-card', ['script' => $script])
@endforeach