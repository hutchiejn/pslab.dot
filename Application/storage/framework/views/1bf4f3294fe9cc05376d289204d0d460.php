<?php
    $salesNotificationsMenuActive = request()->segment(2) == 'settings' && request()->segment(3) == 'sales-notifications';
    $salesNotificationsPopupSettingsActive = $salesNotificationsMenuActive && request()->segment(4) == 'popup-settings';
    $salesNotificationsListActive = $salesNotificationsMenuActive
        && !$salesNotificationsPopupSettingsActive;
    $settingsMenuActive = request()->segment(2) == 'settings';
    $extraFeaturesMenuActive = request()->segment(2) == 'extra';
?>

<aside class="vironeer-sidebar">
    <div class="overlay"></div>
    <div class="vironeer-sidebar-header">
        <a href="<?php echo e(route('admin.dashboard')); ?>" class="vironeer-sidebar-logo">
            <img src="<?php echo e(asset($settings->media->light_logo)); ?>" alt="<?php echo e($settings->general->site_name); ?>" />
        </a>
    </div>
    <div class="vironeer-sidebar-menu" data-simplebar>
        <div class="vironeer-sidebar-links">
            <div class="vironeer-sidebar-links-cont">
                <a href="<?php echo e(route('admin.dashboard')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'dashboard' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fa-solid fa-table-columns"></i><?php echo e(admin_lang('Dashboard')); ?></span>
                    </p>
                </a>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'scripts' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-code"></i><?php echo e(admin_lang('Scripts')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.scripts.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == '' && request()->segment(2) == 'scripts' && !request()->is('*/markets*') && !request()->is('*/categories*') ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Manage Scripts')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.scripts.categories.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->is('*/scripts/categories*') ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Script Categories')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.scripts.markets.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->is('*/scripts/markets*') ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Markets')); ?></span></p>
                        </a>
                    </div>
                </div>
                <a href="<?php echo e(route('admin.users.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'users' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fa fa-users"></i><?php echo e(admin_lang('Manage Users')); ?></span>
                        <?php if(!empty($unviewedUsersCount)): ?>
                            <span class="counter"><?php echo e($unviewedUsersCount); ?></span>
                        <?php endif; ?>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.users.impersonation.logs')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->routeIs('admin.users.impersonation.logs') ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fa fa-user-secret"></i><?php echo e(admin_lang('Impersonation Logs')); ?></span>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.images.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'images' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="far fa-images"></i><?php echo e(admin_lang('Manage Images')); ?></span>
                        <?php if(!empty($unviewedGeneratedImages)): ?>
                            <span class="counter"><?php echo e($unviewedGeneratedImages); ?></span>
                        <?php endif; ?>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.subscriptions.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'subscriptions' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="far fa-gem"></i><?php echo e(admin_lang('Subscriptions')); ?></span>
                        <?php if(!empty($unviewedSubscriptions)): ?>
                            <span class="counter"><?php echo e($unviewedSubscriptions); ?></span>
                        <?php endif; ?>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.transactions.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'transactions' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-exchange-alt"></i><?php echo e(admin_lang('Transactions')); ?></span>
                        <?php if(!empty($unviewedTransactionsCount)): ?>
                            <span class="counter"><?php echo e($unviewedTransactionsCount); ?></span>
                        <?php endif; ?>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.plans.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'plans' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-tags"></i><?php echo e(admin_lang('Pricing Plans')); ?></span>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.coupons.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'coupons' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-percent"></i><?php echo e(admin_lang('Coupon Codes')); ?></span>
                    </p>
                </a>
                <a href="<?php echo e(route('admin.contacts.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'contacts' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-envelope"></i><?php echo e(admin_lang('Contact Messages')); ?></span>
                        <?php if(isset($unreadContactsCount) && $unreadContactsCount > 0): ?>
                            <span class="counter"><?php echo e($unreadContactsCount); ?></span>
                        <?php endif; ?>
                    </p>
                </a>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'tradingview' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-chart-line"></i><?php echo e(admin_lang('Manage TradingView')); ?></span>
                        <?php if(isset($manageTradingviewCount) && $manageTradingviewCount > 0): ?>
                            <span class="counter" style="margin-right: 8px;"><?php echo e($manageTradingviewCount); ?></span>
                        <?php endif; ?>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.tradingview.pending')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'pending' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Pending')); ?></span>
                                <?php if(isset($pendingTradingviewCount) && $pendingTradingviewCount > 0): ?>
                                    <span class="counter"><?php echo e($pendingTradingviewCount); ?></span>
                                <?php endif; ?>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.tradingview.approved')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'approved' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Approved')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tradingview.partial')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'partial' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Partial')); ?></span>
                                <?php if(isset($partialTradingviewCount) && $partialTradingviewCount > 0): ?>
                                    <span class="counter"><?php echo e($partialTradingviewCount); ?></span>
                                <?php endif; ?>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.tradingview.expired')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'expired' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Expired')); ?></span>
                                <?php if(isset($expiredTradingviewCount) && $expiredTradingviewCount > 0): ?>
                                    <span class="counter"><?php echo e($expiredTradingviewCount); ?></span>
                                <?php endif; ?>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.tradingview.declined')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'declined' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Declined')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tradingview.removed')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'removed' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Removed')); ?></span></p>
                        </a>
                    </div>
                </div>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'trading-bots' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-robot"></i><?php echo e(admin_lang('Trading Bots')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.trading-bots.overview')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == '' && request()->segment(2) == 'trading-bots' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Overview')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.bots')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'bots' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Bots')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.public')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'public' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Public Marketplace')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.exchanges.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'exchanges' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Manage Exchange')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.symbols.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'symbols' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Manage Symbols')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.webhook-logs')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'webhook-logs' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Webhook Logs')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.order-logs')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'order-logs' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Order Logs')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.settings')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'settings' && request()->segment(2) == 'trading-bots' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Settings')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.trading-bots.testing-access')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'testing-access' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Testing Access')); ?></span></p>
                        </a>
                    </div>
                </div>
                <a href="<?php echo e(route('admin.advertisements.index')); ?>"
                    class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'advertisements' ? 'current' : ''); ?>">
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-ad"></i><?php echo e(admin_lang('Advertisements')); ?></span>
                    </p>
                </a>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'affiliates' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-handshake"></i><?php echo e(admin_lang('Affiliates')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.affiliates.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'affiliates' && request()->segment(3) == null ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Affiliate Users')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.affiliates.materials.index')); ?>" class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'materials' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span>Marketing Materials</span></p>
                        </a>
                        <a href="<?php echo e(route('admin.affiliates.commissions')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'commissions' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Commissions')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.affiliates.payout-requests')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'payout-requests' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Payout Requests')); ?></span></p>
                        </a>
                    </div>
                </div>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'tool-usage' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-chart-bar"></i><?php echo e(admin_lang('Tool Usage')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.tool-usage.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == '' && request()->segment(2) == 'tool-usage' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Overview')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tool-usage.logs')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'logs' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Usage Logs')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tool-usage.fingerprints')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'fingerprints' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Fingerprints')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tool-usage.daily-stats')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'daily-stats' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Daily Statistics')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.tool-usage.abuse-report')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'abuse-report' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Abuse Detection')); ?></span></p>
                        </a>
                    </div>
                </div>
            </div>
            <div class="vironeer-sidebar-links-cont">
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'navigation' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-bars"></i><?php echo e(admin_lang('Navigation')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.navbarMenu.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'navbarMenu' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Navbar Menu')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.footerMenu.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'footerMenu' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Footer Menu')); ?></span></p>
                        </a>
                    </div>
                </div>
                <?php if($settings->actions->blog_status): ?>
                    <div class="vironeer-sidebar-link  <?php echo e(request()->segment(2) == 'blog' ? 'active' : ''); ?>"
                        data-dropdown>
                        <p class="vironeer-sidebar-link-title">
                            <span><i class="fas fa-rss"></i><?php echo e(admin_lang('Blog')); ?></span>
                            <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                        </p>
                        <div class="vironeer-sidebar-link-menu">
                            <a href="<?php echo e(route('articles.index')); ?>"
                                class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'articles' ? 'current' : ''); ?>">
                                <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Articles')); ?></span></p>
                            </a>
                            <a href="<?php echo e(route('categories.index')); ?>"
                                class="vironeer-sidebar-link  <?php echo e(request()->segment(3) == 'categories' ? 'current' : ''); ?>">
                                <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Categories')); ?></span></p>
                            </a>
                            <a href="<?php echo e(route('comments.index')); ?>"
                                class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'comments' ? 'current' : ''); ?>">
                                <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Comments')); ?></span>
                                    <?php if(!empty($commentsNeedsAction)): ?>
                                        <span class="counter"><?php echo e($commentsNeedsAction); ?></span>
                                    <?php endif; ?>
                                </p>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="vironeer-sidebar-link <?php echo e($settingsMenuActive ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fa fa-cog"></i><?php echo e(admin_lang('Settings')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.settings.general')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'general' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('General')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.engines.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'engines' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Engines')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.generation')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'generation' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Image Generation')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.smtp.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'smtp' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('SMTP Settings')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.telegram.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'telegram' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Telegram Settings')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.pages.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'pages' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Manage Pages')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.oauth-providers.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'oauth-providers' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('OAuth Providers')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.storage.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'storage' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Storage Providers')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.captcha-providers.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'captcha-providers' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Captcha Providers')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.admins.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'admins' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Manage Admins')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.extensions.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'extensions' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Extensions')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.languages.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'languages' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Languages')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.mailtemplates.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'mailtemplates' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Mail Templates')); ?></span></p>
                        </a>
                        <div class="vironeer-sidebar-link <?php echo e($salesNotificationsMenuActive ? 'active' : ''); ?>"
                            data-dropdown>
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Sales Notifications')); ?></span>
                                <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                            </p>
                            <div class="vironeer-sidebar-link-menu">
                                <a href="<?php echo e(route('admin.settings.sales-notifications.index')); ?>"
                                    class="vironeer-sidebar-link <?php echo e($salesNotificationsListActive ? 'current' : ''); ?>">
                                    <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Customer Management')); ?></span></p>
                                </a>
                                <a href="<?php echo e(route('admin.settings.sales-notifications.popup-settings')); ?>"
                                    class="vironeer-sidebar-link <?php echo e($salesNotificationsPopupSettingsActive ? 'current' : ''); ?>">
                                    <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Popup Settings')); ?></span></p>
                                </a>
                            </div>
                        </div>
                        <a href="<?php echo e(route('admin.settings.seo.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'seo' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('SEO Configurations')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.gateways.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'gateways' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Payment Gateways')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.settings.taxes.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'taxes' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Taxes')); ?></span>
                            </p>
                        </a>
                    </div>
                </div>
            </div>
            <div class="vironeer-sidebar-links-cont">
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'others' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-layer-group"></i><?php echo e(admin_lang('Manage sections')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.features.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'features' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Home Features')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.faqs.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'faqs' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('FAQs')); ?></span></p>
                        </a>
                    </div>
                </div>
                <div class="vironeer-sidebar-link <?php echo e($extraFeaturesMenuActive ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="fas fa-plus-square"></i><?php echo e(admin_lang('Extra Features')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.extra.notice')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'popup-notice' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('PopUp Notice')); ?></span></p>
                        </a>
                        <a href="<?php echo e(route('admin.extra.css')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'custom-css' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title"><span><?php echo e(admin_lang('Custom CSS')); ?></span></p>
                        </a>
                    </div>
                </div>
                <div class="vironeer-sidebar-link <?php echo e(request()->segment(2) == 'system' ? 'active' : ''); ?>"
                    data-dropdown>
                    <p class="vironeer-sidebar-link-title">
                        <span><i class="far fa-question-circle"></i><?php echo e(admin_lang('System')); ?></span>
                        <span class="arrow"><i class="fas fa-chevron-right fa-sm"></i></span>
                    </p>
                    <div class="vironeer-sidebar-link-menu">
                        <a href="<?php echo e(route('admin.system.info.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'info' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Information')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.system.maintenance')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'maintenance' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Maintenance')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.system.operations.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'operations' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Operations')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.system.logs.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'logs' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Application Logs')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.system.cronjob.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'cronjob' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Cron Job')); ?></span>
                            </p>
                        </a>
                        <a href="<?php echo e(route('admin.system.editor-files.index')); ?>"
                            class="vironeer-sidebar-link <?php echo e(request()->segment(3) == 'editor-files' ? 'current' : ''); ?>">
                            <p class="vironeer-sidebar-link-title">
                                <span><?php echo e(admin_lang('Editor Files')); ?></span>
                            </p>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</aside>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\includes\sidebar.blade.php ENDPATH**/ ?>