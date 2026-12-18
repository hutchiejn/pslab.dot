@php
    $primaryItems = \App\Services\Navigation\PrimaryNavigation::resolve(
        $navbarMenuLinks,
        $marketplaceAvailable,
        $includePublicExtras,
        route('public-bots.index'),
        route('copy-trading'),
        route('affiliates'),
        lang('Marketplace'),
        lang('Copy Trading'),
        lang('Affiliate'),
        auth()->check()
    );
    $navigationCurrentUrl = request()->url();
    $navigationTopics = [];
    foreach (config('guide-clusters', []) as $key => $cluster) {
        if (\Illuminate\Support\Facades\Route::has($key . '.index')) {
            $navigationTopics[] = ['label' => $cluster['heading'], 'url' => route($key . '.index'), 'children' => []];
        }
    }
    $navigationLinks = [
        'copy' => route('copy-trading'), 'marketplace' => route('public-bots.index'),
        'tools' => route('tools'), 'learn' => route('learn.index'), 'pricing' => route('pricing'),
        'blog' => route('blog.index'), 'affiliate' => route('affiliates'),
        'dashboard' => route('user.dashboard.index'), 'bots' => route('user.bots.index'),
    ];
    $navigationTools = app(\App\Services\ToolsDirectoryService::class)->catalog()->all();
    $primaryItems = \App\Services\Navigation\NavigationPresentation::organize(
        $primaryItems, auth()->check(), $navigationLinks, $navigationTools, $navigationTopics,
        ['dashboard' => lang('Dashboard', 'dashboard'), 'bots' => lang('Trading Bots'),
         'learn' => lang('Learn'), 'more' => lang('More'), 'allTools' => lang('Explore all tools'),
         'learning' => lang('Learning resources'), 'product' => lang('Product and community'),
         'additional' => lang('Additional links')],
        \App\Services\Navigation\PrimaryNavigation::hasDestination($navbarMenuLinks, $navigationLinks['learn'])
    );
@endphp
@foreach ($primaryItems as $item)
    @if ($loop->first)
        <div class="nav-mobile-section-label">{{ auth()->check() ? lang('Workspace') : lang('Explore') }}</div>
    @elseif (auth()->check() && $loop->index === 2)
        <div class="nav-mobile-section-label nav-mobile-discover">{{ lang('Discover') }}</div>
    @endif
    @if (isset($item['groups']))
        @php
            $groupActive = false;
            foreach ($item['groups'] as $group) {
                foreach ($group['items'] as $child) {
                    $groupActive = $groupActive || \App\Services\Navigation\NavigationPresentation::active($child['url'], $navigationCurrentUrl);
                }
            }
            if (isset($item['footer'])) {
                $groupActive = $groupActive || \App\Services\Navigation\NavigationPresentation::active($item['footer']['url'], $navigationCurrentUrl);
            }
        @endphp
        <div class="drop-down nav-section-dropdown nav-section-{{ $item['kind'] }}" data-dropdown data-dropdown-position="top" data-nav-section="{{ $item['kind'] }}">
            <button type="button" class="drop-down-btn{{ $groupActive ? ' nav-current' : '' }}" aria-expanded="false" title="{{ $item['label'] }}" aria-controls="navbar-dropdown-{{ $loop->index }}">
                <i class="fa-solid fa-{{ ['tools' => 'calculator', 'learn' => 'book-open', 'more' => 'ellipsis'][$item['kind']] ?? 'link' }} nav-mobile-icon" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
                <i class="fa fa-angle-down" aria-hidden="true"></i>
            </button>
            <div class="drop-down-menu nav-section-panel" id="navbar-dropdown-{{ $loop->index }}">
                <div class="nav-section-groups">
                    @foreach ($item['groups'] as $group)
                        <div class="nav-section-group">
                            <div class="nav-section-label">{{ $group['label'] }}</div>
                            @foreach ($group['items'] as $child)
                                @php
                                    $childActive = \App\Services\Navigation\PrimaryNavigation::isCurrent($child['url'], $navigationCurrentUrl);
                                @endphp
                                <a href="{{ $child['url'] }}" class="drop-down-item{{ $childActive ? ' nav-current' : '' }}" @if ($childActive) aria-current="page" @endif>
                                    @if (!empty($child['icon']))<i class="fas fa-{{ $child['icon'] }}" aria-hidden="true"></i>@endif
                                    <span>{{ $child['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                @if (isset($item['footer']))
                    <a href="{{ $item['footer']['url'] }}" class="drop-down-item nav-section-footer" @if (\App\Services\Navigation\PrimaryNavigation::isCurrent($item['footer']['url'], $navigationCurrentUrl)) aria-current="page" @endif>
                        <span>{{ $item['footer']['label'] }}</span><i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        </div>
    @else
        @php
            $itemActive = \App\Services\Navigation\NavigationPresentation::active($item['url'], $navigationCurrentUrl);
            $itemCurrent = \App\Services\Navigation\PrimaryNavigation::isCurrent($item['url'], $navigationCurrentUrl);
        @endphp
        <a href="{{ $item['url'] }}" title="{{ $item['label'] }}" class="link{{ $itemActive ? ' nav-current' : '' }}" @if ($itemCurrent) aria-current="page" @endif>
            <div class="link-title"><i class="fa-solid fa-{{ [route('user.dashboard.index') => 'gauge', route('user.bots.index') => 'robot', route('public-bots.index') => 'store', route('copy-trading') => 'copy', route('pricing') => 'credit-card'][$item['url']] ?? 'link' }} nav-mobile-icon" aria-hidden="true"></i><span>{{ $item['label'] }}</span></div>
        </a>
    @endif
@endforeach
