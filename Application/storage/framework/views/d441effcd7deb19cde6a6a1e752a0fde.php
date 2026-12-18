<?php
    $segments = '';
    $routeBot = request()->route('bot');
    $routeBotKey = $routeBot instanceof \App\Models\Bot ? $routeBot->getRouteKey() : null;
    $visibleSegments = collect(request()->segments())
        ->reject(fn ($segment) => $segment === getLang())
        ->reject(fn ($segment) => request()->routeIs('user.settings.subscription.success') && $segment === request()->route('checkout_id'))
        ->values();
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb mb-0" <?php if($routeBotKey): ?> style="--bs-breadcrumb-divider: '›';" <?php endif; ?>>
        <?php $__currentLoopData = $visibleSegments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $segment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php
                $segments .= '/' . $segment;
                $isLast = $index === ($visibleSegments->count() - 1);
                $isUserDashboardSegment = $index === 1
                    && $visibleSegments->get(0) === 'user'
                    && $segment === 'dashboard';
                $label = $segment === 'user' ? 'dashboard' : $segment;
                if (request()->routeIs('user.settings.subscription.success') && $segment === 'success') {
                    $label = 'Confirmation';
                }
                $usesRouteModelLabel = false;

                if ($routeBotKey && $segment === $routeBotKey) {
                    $label = $routeBot->name;
                    $usesRouteModelLabel = true;
                }

                if (!$usesRouteModelLabel) {
                    $label = ucwords(str_replace(['-', '_'], ' ', $label));
                }

                $url = match (true) {
                    $usesRouteModelLabel => route('user.bots.show', $routeBot),
                    $segment === 'user' => route('user.dashboard.index'),
                    default => url($segments),
                };
            ?>
            <?php if($isUserDashboardSegment) continue; ?>
            <li class="breadcrumb-item <?php if (! ($usesRouteModelLabel)): ?> capitalize <?php endif; ?> <?php if($isLast): ?> active <?php endif; ?>" <?php if($isLast): ?> aria-current="page" <?php endif; ?>>
                <?php if(!$isLast): ?>
                    <a href="<?php echo e($url); ?>"><?php echo e($label); ?></a>
                <?php else: ?>
                    <?php echo e($label); ?>

                <?php endif; ?>
            </li>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </ol>
</nav>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\includes\breadcrumb.blade.php ENDPATH**/ ?>