<header class="vironeer-page-header">
    @php
        $impersonationService = app(\App\Services\Impersonation\ImpersonationService::class);
        $isImpersonatingSession = $impersonationService->isImpersonating(request());
        $impersonatedUser = $isImpersonatingSession ? $impersonationService->impersonatedUser(request()) : null;
    @endphp
    <div class="vironeer-sibebar-icon me-auto">
        <i class="fa fa-bars fa-lg"></i>
    </div>
    <div class="row row-cols-auto g-3">
        @if ($isImpersonatingSession)
            <div class="col">
                <span class="btn btn-outline-warning rounded-3 pe-none">
                    <i class="fas fa-user-secret me-2"></i>
                    Impersonating: {{ $impersonatedUser?->email ?? 'User #' . session('impersonation_target_user_id') }}
                </span>
            </div>
            <div class="col">
                <form action="{{ route('admin.users.impersonation.leave') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-warning rounded-3">
                        <i class="fas fa-sign-out-alt me-2"></i>{{ admin_lang('End Impersonation') }}
                    </button>
                </form>
            </div>
        @endif
        <div class="col">
            <a href="{{ route('admin.system.info.cache') }}"
                class="btn btn-outline-danger vironeer-link-confirm rounded-3"><i
                    class="fa-solid fa-broom me-2"></i>{{ admin_lang('Clear Cache') }}</a>
        </div>
        <div class="col">
            <a href="{{ url('/') }}" target="_blank" class="btn btn-outline-dark rounded-3"><i
                    class="fa fa-eye me-2"></i>{{ admin_lang('Preview') }}</a>
        </div>
    </div>
    <div class="vironeer-notifications ms-2" data-dropdown-v2>
        <div class="vironeer-notifications-title">
            <i class="far fa-bell"></i>
            <div class="counter">{{ $unreadAdminNotifications ?? 0 }}</div>
        </div>

        <div class="vironeer-notifications-menu">
            <div class="vironeer-notifications-header">
                <p class="vironeer-notifications-header-title mb-0">
                    {{ admin_lang('Notifications') }} ({{ $unreadAdminNotificationsAll ?? 0 }})</p>
                @if (!empty($unreadAdminNotifications))
                    <a href="{{ route('admin.notifications.readall') }}"
                        class="ms-auto vironeer-link-confirm">{{ admin_lang('Mark All as Read') }}</a>
                @else
                    <span class="ms-auto text-muted">{{ admin_lang('Mark All as Read') }}</span>
                @endif
            </div>
            <div class="vironeer-notifications-body">
                    @forelse (($adminNotifications ?? collect()) as $adminNotification)
                    @if ($adminNotification->link)
                        <a class="vironeer-notification"
                            href="{{ route('admin.notifications.view', hashid($adminNotification->id)) }}">
                            <div class="vironeer-notification-image">
                                <img src="{{ $adminNotification->image }}" alt="{{ $adminNotification->title }}">
                            </div>
                            <div class="vironeer-notification-info">
                                <p
                                    class="vironeer-notification-title mb-0 d-flex justify-content-between align-items-center">
                                    <span>{{ shortertext($adminNotification->title, 30) }}</span>
                                    @if (!$adminNotification->status)
                                        <span class="unread flashit"><i class="fas fa-circle"></i></span>
                                    @endif
                                </p>
                                <p class="vironeer-notification-text mb-0">
                                    {{ $adminNotification->created_at->diffforhumans() }}
                                </p>
                            </div>
                        </a>
                    @else
                        <div class="vironeer-notification">
                            <div class="vironeer-notification-image">
                                <img src="{{ $adminNotification->image }}" alt="{{ $adminNotification->title }}">
                            </div>
                            <div class="vironeer-notification-info">
                                <p
                                    class="vironeer-notification-title mb-0 d-flex justify-content-between align-items-center">
                                    <span>{{ shortertext($adminNotification->title, 30) }}</span>
                                    @if (!$adminNotification->status)
                                        <span class="unread flashit"><i class="fas fa-circle"></i></span>
                                    @endif
                                </p>
                                <p class="vironeer-notification-text mb-0">
                                    {{ $adminNotification->created_at->diffforhumans() }}
                                </p>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="empty">
                        <small class="text-muted mb-0">{{ admin_lang('No notifications found') }}</small>
                    </div>
                @endforelse
            </div>
            <a class="vironeer-notifications-footer" href="{{ route('admin.notifications.index') }}">
                {{ admin_lang('View All') }}
            </a>
        </div>
    </div>

    <div class="vironeer-user-menu">
        <div class="vironeer-user" id="dropdownMenuButton" data-bs-toggle="dropdown">
            <div class="vironeer-user-avatar">
                <img src="{{ asset(authAdmin()->avatar) }}" alt="{{ authAdmin()->name }}" />
            </div>
            <div class="vironeer-user-info d-none d-md-block">
                <p class="vironeer-user-title mb-0">{{ authAdmin()->name }}</p>
                <p class="vironeer-user-text mb-0">{{ authAdmin()->email }}</p>
            </div>
        </div>
        <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton">
            <li>
                <a class="dropdown-item" href="{{ route('admin.account.index') }}"><i
                        class="fa fa-cog me-2"></i>{{ admin_lang('Settings') }}</a>
            </li>
            <li>
                <form action="{{ route('admin.logout') }}" method="POST">
                    @csrf
                    <button class="dropdown-item text-danger"><i
                            class="fas fa-sign-out-alt me-2"></i>{{ admin_lang('Logout') }}</button>
                </form>
            </li>
        </ul>
    </div>
</header>
