<?php $__env->startSection('title', admin_lang('Daily Statistics')); ?>

<?php $__env->startSection('content'); ?>
<div class="container-fluid">
    <div class="card custom-card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-1"><?php echo e(admin_lang('Tool Usage Analytics')); ?></h5>
                    <p class="text-muted mb-0"><?php echo e(admin_lang('Page views and completed actions across the tool catalog.')); ?></p>
                </div>
                <span class="text-muted"><?php echo e($dates[0]); ?> – <?php echo e(end($dates)); ?></span>
            </div>
            <form method="GET" action="<?php echo e(route('admin.tool-usage.daily-stats')); ?>" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="analytics-days"><?php echo e(admin_lang('Time Range')); ?></label>
                    <select id="analytics-days" name="days" class="form-select">
                        <?php $__currentLoopData = collect([1, 7, 14, 30, 60, 90, 365, $days])->unique()->sort(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $range): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($range); ?>" <?php if($days === $range): echo 'selected'; endif; ?>><?php echo e($range === 1 ? admin_lang('Today') : admin_lang('Last').' '.$range.' '.admin_lang('days')); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="analytics-tool"><?php echo e(admin_lang('Tool')); ?></label>
                    <select id="analytics-tool" name="tool" class="form-select">
                        <option value=""><?php echo e(admin_lang('All tools')); ?></option>
                        <?php $__currentLoopData = $catalog; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $slug => $name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($slug); ?>" <?php if($filter === $slug): echo 'selected'; endif; ?>><?php echo e($name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="col-md-auto"><button type="submit" class="btn btn-primary"><i class="fas fa-sync me-2"></i><?php echo e(admin_lang('Update')); ?></button></div>
            </form>
        </div>
    </div>

    <?php if (! ($available)): ?>
        <div class="alert alert-warning" role="status"><?php echo e(admin_lang('Analytics storage is not installed. Apply the tool analytics migration before collecting new data.')); ?></div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
        <?php $__currentLoopData = [
            ['Page views', $available ? number_format($views) : '—', 'fa-eye'],
            ['Completed actions', $available ? number_format($actions) : '—', 'fa-chart-line'],
            ['Tools with activity', $available ? $activeTools.' / '.count($byTool) : '—', 'fa-wrench'],
            ['Metered requests', $legacyRequests === null ? '—' : number_format($legacyRequests), 'fa-list'],
        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$label, $value, $icon]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="col-sm-6 col-xl-3">
                <div class="card custom-card h-100"><div class="card-body d-flex align-items-center justify-content-between gap-2">
                    <div><div class="text-muted mb-1"><?php echo e(admin_lang($label)); ?></div><h3 class="mb-0"><?php echo e($value); ?></h3></div>
                    <div class="avatar avatar-lg bg-primary-transparent"><i class="fas <?php echo e($icon); ?> text-primary"></i></div>
                </div></div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
    <p class="text-muted small mb-3"><?php echo e(admin_lang('Metered requests are existing usage-limit logs and may overlap completed actions. They are not added to the new analytics totals. Historical page views and browser actions cannot be reconstructed.')); ?></p>

    <?php if($available && ($views + $actions > 0)): ?>
        <div class="row g-3 mb-3">
            <div class="col-lg-6"><div class="card custom-card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-chart-line me-2"></i><?php echo e(admin_lang('Daily activity')); ?></h5></div>
                <div class="card-body"><canvas id="usageTrendChart" role="img" aria-label="Daily page views and completed actions"></canvas></div>
            </div></div>
            <div class="col-lg-6"><div class="card custom-card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-chart-bar me-2"></i><?php echo e(admin_lang('Most active tools')); ?></h5></div>
                <div class="card-body"><canvas id="toolComparisonChart" role="img" aria-label="Most active tools, by completed actions then views"></canvas></div>
            </div></div>
        </div>
    <?php elseif($available): ?>
        <div class="card custom-card mb-3"><div class="card-body text-center py-5">
            <i class="fas fa-chart-line fa-2x text-muted mb-3" aria-hidden="true"></i>
            <h5><?php echo e(admin_lang('No activity recorded for this period')); ?></h5>
            <p class="text-muted mb-0"><?php echo e(admin_lang('Visit a tool and complete a calculation or data request, then refresh this report.')); ?></p>
        </div></div>
    <?php endif; ?>

    <div class="card custom-card mb-3">
        <div class="card-header"><h5 class="card-title mb-0"><?php echo e(admin_lang('Usage by tool')); ?></h5></div>
        <div class="card-body table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th scope="col"><?php echo e(admin_lang('Tool')); ?></th><th scope="col" class="text-end"><?php echo e(admin_lang('Page views')); ?></th><th scope="col" class="text-end"><?php echo e(admin_lang('Completed actions')); ?></th></tr></thead>
                <tbody>
                    <?php $__currentLoopData = $byTool; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr><td><?php echo e($row['name']); ?></td><td class="text-end"><?php echo e($available ? number_format($row['views']) : '—'); ?></td><td class="text-end"><?php echo e($available ? number_format($row['actions']) : '—'); ?></td></tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
                <tfoot><tr class="fw-bold"><td><?php echo e(admin_lang('Total')); ?></td><td class="text-end"><?php echo e($available ? number_format($views) : '—'); ?></td><td class="text-end"><?php echo e($available ? number_format($actions) : '—'); ?></td></tr></tfoot>
            </table>
        </div>
    </div>
    <div class="card custom-card">
        <div class="card-header"><h5 class="card-title mb-0"><?php echo e(admin_lang('Daily breakdown')); ?></h5></div>
        <div class="card-body table-responsive">
            <table class="table table-hover">
                <thead><tr><th scope="col"><?php echo e(admin_lang('Date')); ?></th><th scope="col" class="text-end"><?php echo e(admin_lang('Page views')); ?></th><th scope="col" class="text-end"><?php echo e(admin_lang('Completed actions')); ?></th></tr></thead>
                <tbody>
                    <?php $__currentLoopData = array_reverse($daily, true); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $date => $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr><td><?php echo e($date); ?></td><td class="text-end"><?php echo e($available ? number_format($row['views']) : '—'); ?></td><td class="text-end"><?php echo e($available ? number_format($row['actions']) : '—'); ?></td></tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if($available && ($views + $actions > 0)): ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/chartjs/chart.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;
            const daily = <?php echo e(\Illuminate\Support\Js::from($daily)); ?>;
            const tools = Object.values(<?php echo e(\Illuminate\Support\Js::from($byTool)); ?>)
                .filter(row => row.views + row.actions > 0).slice(0, 6);
            const datasets = rows => [
                { label: 'Page views', data: rows.map(row => row.views), borderColor: '#8b5cf6', backgroundColor: '#8b5cf6', tension: 0.2 },
                { label: 'Completed actions', data: rows.map(row => row.actions), borderColor: '#0d9488', backgroundColor: '#0d9488', tension: 0.2 }
            ];
            new Chart(document.getElementById('usageTrendChart'), {
                type: 'line', data: { labels: Object.keys(daily), datasets: datasets(Object.values(daily)) },
                options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
            new Chart(document.getElementById('toolComparisonChart'), {
                type: 'bar', data: { labels: tools.map(row => row.name), datasets: datasets(tools) },
                options: { indexAxis: 'y', responsive: true, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
        });
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\tool-usage\daily-stats.blade.php ENDPATH**/ ?>