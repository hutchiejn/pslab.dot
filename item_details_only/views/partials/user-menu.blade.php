<div class="drop-down user-menu {{ $menu_class ?? '' }}" data-dropdown data-dropdown-position="top">
    <div class="drop-down-btn">
        <img src="{{ authUser()->user_avatar }}" alt="{{ authUser()->name }}" class="user-img">
        <span class="user-name">{{ authUser()->name }}</span>
        <i class="fa fa-angle-down ms-2"></i>
    </div>
    <div class="drop-down-menu">
        @if (authUser()->isDataCompleted())
            <a href="{{ authUser()->profile_link }}" class="drop-down-item">
                <i class="fa-solid fa-user"></i>
                {{ translate('Profile') }}
            </a>
            @if (authUser()->isAuthor())
                <a href="{{ localizedRoute('workspace.dashboard') }}" class="drop-down-item">
                    <i class="fa-solid fa-table-columns"></i>
                    {{ translate('Dashboard') }}
                </a>
            @endif
            <a href="{{ localizedRoute('workspace.balance.index') }}" class="drop-down-item">
                <i class="fa-solid fa-wallet"></i>
                {{ translate('My Balance') }}
            </a>
            <a href="{{ localizedRoute('favorites') }}" class="drop-down-item">
                <i class="fa-solid fa-heart"></i>
                {{ translate('Favorites') }}
            </a>
            <a href="{{ localizedRoute('workspace.purchases.index') }}" class="drop-down-item">
                <i class="fa-solid fa-basket-shopping"></i>
                {{ translate('Purchases') }}
            </a>
            <a href="{{ localizedRoute('workspace.transactions.index') }}" class="drop-down-item">
                <i class="fa-solid fa-receipt"></i>
                {{ translate('Transactions') }}
            </a>
            <a href="{{ localizedRoute('workspace.settings.index') }}" class="drop-down-item">
                <i class="fa fa-cog"></i>
                {{ translate('Settings') }}
            </a>
            <div class="drop-down-divider"></div>
            @if (authUser()->isAuthor())
                @if (env('MARKETPLACE_ON') == 1)
                    <a href="{{ localizedRoute('workspace.items.index') }}" class="drop-down-item">
                        <i class="fa-solid fa-box-open"></i>
                        {{ translate('My Items') }}
                    </a>
                @endif
                <a href="{{ localizedRoute('workspace.referrals') }}" class="drop-down-item">
                    <i class="fa-solid fa-user-group"></i>
                    {{ translate('Referrals') }}
                </a>
                <a href="{{ localizedRoute('workspace.withdrawals.index') }}" class="drop-down-item">
                    <i class="fa-solid fa-paper-plane"></i>
                    {{ translate('Withdrawals') }}
                </a>
                <div class="drop-down-divider"></div>
            @elseif(($settings->actions ?? null) && ($settings->actions->become_an_author ?? false))
                <a href="{{ localizedRoute('workspace.become-an-author') }}" class="drop-down-item">
                    <i class="fa-solid fa-store"></i>
                    {{ translate('Start Selling') }}
                </a>
                <div class="drop-down-divider"></div>
            @endif
        @endif
        <a href="#" class="drop-down-item text-danger"
            onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <i class="fa fa-power-off"></i>
            {{ translate('Logout') }}
        </a>
    </div>
    <form id="logout-form" action="{{ localizedRoute('logout') }}" method="POST">@csrf</form>
</div>
