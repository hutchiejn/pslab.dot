@extends('admin.layouts.application')

@section('title', admin_lang('Daily Statistics'))

@section('content')
<div class="container-fluid">
    <div class="card custom-card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-1">{{ admin_lang('Tool Usage Analytics') }}</h5>
                    <p class="text-muted mb-0">{{ admin_lang('Page views and completed actions across the tool catalog.') }}</p>
                </div>
                <span class="text-muted">{{ $dates[0] }} – {{ end($dates) }}</span>
            </div>
            <form method="GET" action="{{ route('admin.tool-usage.daily-stats') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="analytics-days">{{ admin_lang('Time Range') }}</label>
                    <select id="analytics-days" name="days" class="form-select">
                        @foreach(collect([1, 7, 14, 30, 60, 90, 365, $days])->unique()->sort() as $range)
                            <option value="{{ $range }}" @selected($days === $range)>{{ $range === 1 ? admin_lang('Today') : admin_lang('Last').' '.$range.' '.admin_lang('days') }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="analytics-tool">{{ admin_lang('Tool') }}</label>
                    <select id="analytics-tool" name="tool" class="form-select">
                        <option value="">{{ admin_lang('All tools') }}</option>
                        @foreach($catalog as $slug => $name)
                            <option value="{{ $slug }}" @selected($filter === $slug)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-auto"><button type="submit" class="btn btn-primary"><i class="fas fa-sync me-2"></i>{{ admin_lang('Update') }}</button></div>
            </form>
        </div>
    </div>

    @unless($available)
        <div class="alert alert-warning" role="status">{{ admin_lang('Analytics storage is not installed. Apply the tool analytics migration before collecting new data.') }}</div>
    @endunless

    <div class="row g-3 mb-3">
        @foreach([
            ['Page views', $available ? number_format($views) : '—', 'fa-eye'],
            ['Completed actions', $available ? number_format($actions) : '—', 'fa-chart-line'],
            ['Tools with activity', $available ? $activeTools.' / '.count($byTool) : '—', 'fa-wrench'],
            ['Metered requests', $legacyRequests === null ? '—' : number_format($legacyRequests), 'fa-list'],
        ] as [$label, $value, $icon])
            <div class="col-sm-6 col-xl-3">
                <div class="card custom-card h-100"><div class="card-body d-flex align-items-center justify-content-between gap-2">
                    <div><div class="text-muted mb-1">{{ admin_lang($label) }}</div><h3 class="mb-0">{{ $value }}</h3></div>
                    <div class="avatar avatar-lg bg-primary-transparent"><i class="fas {{ $icon }} text-primary"></i></div>
                </div></div>
            </div>
        @endforeach
    </div>
    <p class="text-muted small mb-3">{{ admin_lang('Metered requests are existing usage-limit logs and may overlap completed actions. They are not added to the new analytics totals. Historical page views and browser actions cannot be reconstructed.') }}</p>

    @if($available && ($views + $actions > 0))
        <div class="row g-3 mb-3">
            <div class="col-lg-6"><div class="card custom-card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-chart-line me-2"></i>{{ admin_lang('Daily activity') }}</h5></div>
                <div class="card-body"><canvas id="usageTrendChart" role="img" aria-label="Daily page views and completed actions"></canvas></div>
            </div></div>
            <div class="col-lg-6"><div class="card custom-card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-chart-bar me-2"></i>{{ admin_lang('Most active tools') }}</h5></div>
                <div class="card-body"><canvas id="toolComparisonChart" role="img" aria-label="Most active tools, by completed actions then views"></canvas></div>
            </div></div>
        </div>
    @elseif($available)
        <div class="card custom-card mb-3"><div class="card-body text-center py-5">
            <i class="fas fa-chart-line fa-2x text-muted mb-3" aria-hidden="true"></i>
            <h5>{{ admin_lang('No activity recorded for this period') }}</h5>
            <p class="text-muted mb-0">{{ admin_lang('Visit a tool and complete a calculation or data request, then refresh this report.') }}</p>
        </div></div>
    @endif

    <div class="card custom-card mb-3">
        <div class="card-header"><h5 class="card-title mb-0">{{ admin_lang('Usage by tool') }}</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th scope="col">{{ admin_lang('Tool') }}</th><th scope="col" class="text-end">{{ admin_lang('Page views') }}</th><th scope="col" class="text-end">{{ admin_lang('Completed actions') }}</th></tr></thead>
                <tbody>
                    @foreach($byTool as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="text-end">{{ $available ? number_format($row['views']) : '—' }}</td><td class="text-end">{{ $available ? number_format($row['actions']) : '—' }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-bold"><td>{{ admin_lang('Total') }}</td><td class="text-end">{{ $available ? number_format($views) : '—' }}</td><td class="text-end">{{ $available ? number_format($actions) : '—' }}</td></tr></tfoot>
            </table>
        </div>
    </div>
    <div class="card custom-card">
        <div class="card-header"><h5 class="card-title mb-0">{{ admin_lang('Daily breakdown') }}</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-hover">
                <thead><tr><th scope="col">{{ admin_lang('Date') }}</th><th scope="col" class="text-end">{{ admin_lang('Page views') }}</th><th scope="col" class="text-end">{{ admin_lang('Completed actions') }}</th></tr></thead>
                <tbody>
                    @foreach(array_reverse($daily, true) as $date => $row)
                        <tr><td>{{ $date }}</td><td class="text-end">{{ $available ? number_format($row['views']) : '—' }}</td><td class="text-end">{{ $available ? number_format($row['actions']) : '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($available && ($views + $actions > 0))
    @push('scripts_libs')
        <script src="{{ asset('assets/vendor/libs/chartjs/chart.min.js') }}"></script>
    @endpush
    @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;
            const daily = {{ \Illuminate\Support\Js::from($daily) }};
            const tools = Object.values({{ \Illuminate\Support\Js::from($byTool) }})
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
    @endpush
@endif
@endsection
