<?php
    $authenticatedIdentity = $authenticatedIdentity ?? null;
    $hasAuthenticatedIdentity = is_array($authenticatedIdentity) && !empty($authenticatedIdentity['name']);
    $profileName = $authenticatedIdentity['name'] ?? '';
    $profileAvatar = $authenticatedIdentity['avatar_url'] ?? asset($settings->media->dark_logo);
    $dashboardUrl = $authenticatedIdentity['dashboard_url'] ?? '#';
    $settingsUrl = $authenticatedIdentity['settings_url'] ?? '';
    $logoutUrl = $authenticatedIdentity['logout_url'] ?? '';
    $logoutMethod = strtoupper($authenticatedIdentity['logout_method'] ?? 'POST');
?>

<div id="testerNavbarProfileMenu"
    class="drop-down user-menu ms-3 <?php echo e($hasAuthenticatedIdentity ? '' : 'd-none'); ?>"
    data-dropdown=""
    data-dropdown-position="top">
    <div class="drop-down-btn">
        <img id="testerNavbarProfileAvatar" src="<?php echo e($profileAvatar); ?>" alt="<?php echo e($profileName); ?>" class="user-img">
        <span id="testerNavbarProfileName" class="user-name"><?php echo e($profileName); ?></span>
        <i class="fa fa-angle-down ms-2"></i>
    </div>
    <div class="drop-down-menu">
        <a id="testerNavbarProfileDashboardLink" href="<?php echo e($dashboardUrl); ?>" class="drop-down-item">
            <i class="fa-regular fa-images"></i>
            <span><?php echo e(lang('Dashboard', 'dashboard')); ?></span>
        </a>
        <a id="testerNavbarProfileSettingsLink"
            href="<?php echo e($settingsUrl ?: '#'); ?>"
            class="drop-down-item <?php echo e($settingsUrl ? '' : 'd-none'); ?>">
            <i class="fa fa-cog"></i>
            <span><?php echo e(lang('Settings', 'account')); ?></span>
        </a>
        <a href="<?php echo e($logoutUrl ?: '#'); ?>"
            id="testerNavbarProfileLogoutLink"
            data-logout-method="<?php echo e($logoutMethod); ?>"
            onclick="event.preventDefault(); const method = (this.dataset.logoutMethod || 'POST').toUpperCase(); if (method === 'GET') { window.location.assign(this.getAttribute('href')); return; } document.getElementById('testerNavbarLogoutForm').submit();"
            class="drop-down-item text-danger">
            <i class="fa fa-power-off"></i>
            <span><?php echo e(lang('Logout', 'auth')); ?></span>
        </a>
    </div>
</div>
<form id="testerNavbarLogoutForm"
    class="d-inline"
    action="<?php echo e($logoutUrl); ?>"
    method="<?php echo e($logoutMethod === 'GET' ? 'GET' : 'POST'); ?>">
    <input type="hidden"
        id="testerNavbarLogoutToken"
        name="_token"
        value="<?php echo e(csrf_token()); ?>"
        <?php echo e($logoutMethod === 'GET' ? 'disabled' : ''); ?>>
</form>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\tradingview-tester-user-menu.blade.php ENDPATH**/ ?>