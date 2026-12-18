@if ($children->isNotEmpty())
    <div class="editorial-guide-children">
        <p>Supporting guides ({{ $children->count() }})</p>
        <ul>
            @foreach ($children->take(3) as $child)
                <li><a href="{{ $child->publicUrl() }}">{{ $child->title }}</a></li>
            @endforeach
        </ul>
        @if ($children->count() > 3)<a class="editorial-action" href="{{ $parentUrl }}">View all supporting guides</a>@endif
    </div>
@endif
