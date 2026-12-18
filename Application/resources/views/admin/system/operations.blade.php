@extends('admin.layouts.application')
@section('title', admin_lang('System Operations'))
@section('container', 'container-max-xxl')
@section('content')
    @php
        $schedulerBadges = [
            'healthy' => 'bg-success',
            'running' => 'bg-info',
            'failed' => 'bg-danger',
            'missed' => 'bg-danger',
            'skipped' => 'bg-warning text-dark',
            'never' => 'bg-secondary',
            'invalid' => 'bg-danger',
        ];
        $queueBadges = [
            'idle' => 'bg-secondary',
            'processing' => 'bg-info',
            'waiting' => 'bg-warning text-dark',
            'delayed' => 'bg-danger',
        ];
        $runBadges = [
            'success' => 'bg-success',
            'running' => 'bg-info',
            'retrying' => 'bg-warning text-dark',
            'skipped' => 'bg-warning text-dark',
            'failed' => 'bg-danger',
        ];
        $schedulerLabels = [
            'healthy' => admin_lang('Healthy'),
            'running' => admin_lang('Running'),
            'failed' => admin_lang('Failed'),
            'missed' => admin_lang('Missed'),
            'skipped' => admin_lang('Skipped'),
            'never' => admin_lang('Not observed'),
            'invalid' => admin_lang('Invalid schedule'),
        ];
        // ponytail: presentation-only grouping; recovery eligibility remains service-owned.
        $rerunnableAttentionTasks = $attentionTasks->filter(fn ($task) => (bool) $task->can_rerun)->values();
        $reviewOnlyAttentionTasks = $attentionTasks->reject(fn ($task) => (bool) $task->can_rerun)->values();
    @endphp

    @unless ($monitorReady)
        <div class="alert alert-warning p-4 mb-4">
            <div class="d-flex align-items-start gap-3">
                <i class="fa-solid fa-triangle-exclamation fa-2x"></i>
                <div>
                    <h5 class="mb-1">{{ admin_lang('Operations monitoring is not initialized') }}</h5>
                    <p class="mb-0">
                        {{ admin_lang('Run the pending database migrations, then allow the scheduler to complete one tick.') }}
                    </p>
                </div>
            </div>
        </div>
    @endunless

    <div class="card mb-3">
        <div class="card-body p-3 p-lg-4">
            <div class="row align-items-center g-3">
                <div class="col">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-primary">{{ admin_lang('System') }}</span>
                        <span class="text-muted small">
                            <i class="fa-regular fa-clock me-1"></i>{{ admin_lang('Updated') }} {{ $refreshedAt->diffForHumans() }}
                        </span>
                    </div>
                    <h5 class="mb-1">{{ admin_lang('Scheduler and Queue Operations') }}</h5>
                    <p class="text-muted mb-0">
                        {{ admin_lang('Monitor scheduled commands, queue health, recent execution history, and recover approved tasks.') }}
                    </p>
                </div>
                <div class="col-12 col-lg-auto">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('admin.system.cronjob.index') }}" class="btn btn-outline-secondary">
                            <i class="fa-regular fa-clock me-2"></i>{{ admin_lang('Cron Job') }}
                        </a>
                        <a href="{{ route('admin.system.operations.index') }}" class="btn btn-primary">
                            <i class="fa-solid fa-rotate me-2"></i>{{ admin_lang('Refresh') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1">{{ admin_lang('Monitored Tasks') }}</p>
                            <strong class="fs-3">{{ number_format($summary['scheduled_total']) }}</strong>
                        </div>
                        <span class="text-primary fs-4"><i class="fa-regular fa-calendar-check"></i></span>
                    </div>
                    <div class="small text-muted mt-2">{{ admin_lang('Configured scheduler entries') }}</div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1">{{ admin_lang('Needs Attention') }}</p>
                            <strong class="fs-3">{{ number_format($summary['scheduled_attention']) }}</strong>
                        </div>
                        <span class="{{ $summary['scheduled_attention'] > 0 ? 'text-danger' : 'text-success' }} fs-4">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2">
                        {{ number_format($summary['scheduled_rerunnable']) }} {{ admin_lang('can run now') }} · {{ number_format(max(0, $summary['scheduled_attention'] - $summary['scheduled_rerunnable'])) }} {{ admin_lang('review only') }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1">{{ admin_lang('Queue Activity') }}</p>
                            <strong class="fs-3">{{ number_format($summary['queue_waiting']) }}</strong>
                        </div>
                        <span class="{{ $summary['queue_delayed'] > 0 ? 'text-danger' : 'text-info' }} fs-4">
                            <i class="fa-solid fa-layer-group"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2">
                        {{ number_format($summary['queue_processing']) }} {{ admin_lang('processing') }}
                        · {{ number_format($summary['queue_delayed']) }} {{ admin_lang('delayed') }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <p class="text-muted mb-1">{{ admin_lang('Recent Failures') }}</p>
                            <strong class="fs-3">{{ number_format($summary['queue_failed_24h']) }}</strong>
                        </div>
                        <span class="{{ $summary['queue_failed_24h'] > 0 ? 'text-danger' : 'text-success' }} fs-4">
                            <i class="fa-solid fa-circle-exclamation"></i>
                        </span>
                    </div>
                    <div class="small text-muted mt-2">{{ admin_lang('Failed queue records in the last 24 hours') }}</div>
                </div>
            </div>
        </div>
    </div>

    @if ($attentionTasks->isNotEmpty())
        <div class="card border-danger mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <i class="fa-solid fa-triangle-exclamation text-danger"></i>
                        <span class="fw-semibold">{{ admin_lang('Attention Required') }}</span>
                        <span class="badge bg-danger">{{ number_format($attentionTasks->count()) }}</span>
                    </div>
                    <small class="text-muted">
                        {{ admin_lang('Recover browser-safe tasks first. Review-only items stay available in the Scheduler section below.') }}
                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge bg-primary">
                        {{ number_format($rerunnableAttentionTasks->count()) }} {{ admin_lang('can run now') }}
                    </span>
                    <span class="badge bg-light text-dark border">
                        {{ number_format($reviewOnlyAttentionTasks->count()) }} {{ admin_lang('review only') }}
                    </span>
                </div>
            </div>

            @if ($rerunnableAttentionTasks->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>{{ admin_lang('Task') }}</th>
                                <th>{{ admin_lang('Status') }}</th>
                                <th>{{ admin_lang('Last Observed') }}</th>
                                <th>{{ admin_lang('Issue') }}</th>
                                <th class="text-end">{{ admin_lang('Safe Recovery') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rerunnableAttentionTasks as $task)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $task->name }}</div>
                                        <small class="text-muted"><code>{{ $task->expression }}</code></small>
                                    </td>
                                    <td>
                                        <span class="badge {{ $schedulerBadges[$task->health] ?? 'bg-secondary' }}">
                                            {{ $schedulerLabels[$task->health] ?? strtoupper($task->health) }}
                                        </span>
                                    </td>
                                    <td>
                                        {{ $task->last_started_at ? \Carbon\Carbon::parse($task->last_started_at)->diffForHumans() : admin_lang('Never') }}
                                    </td>
                                    <td style="min-width: 240px;">
                                        @if ($task->last_error_summary)
                                            <span class="text-danger">{{ $task->last_error_summary }}</span>
                                        @elseif ($task->health === 'missed')
                                            <span class="text-muted">{{ admin_lang('No monitored execution was observed after its expected run time.') }}</span>
                                        @else
                                            <span class="text-muted">{{ admin_lang('This approved task can be safely requested from the admin console.') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <form method="POST"
                                            action="{{ route('admin.system.operations.run', $task->task_key) }}"
                                            class="d-inline-block">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm action-confirm"
                                                title="{{ admin_lang('Run this approved recovery command now') }}">
                                                <i class="fa-solid fa-play me-1"></i>{{ admin_lang('Run now') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="card-body py-4 text-center">
                    <i class="fa-solid fa-shield-halved text-muted fs-3 d-block mb-2"></i>
                    <div class="fw-semibold mb-1">{{ admin_lang('No browser-safe recovery is available') }}</div>
                    <div class="text-muted small">
                        {{ admin_lang('The remaining items require manual review rather than a one-click rerun.') }}
                    </div>
                </div>
            @endif

            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 text-muted small">
                <span>
                    <i class="fa-solid fa-shield-halved me-1"></i>
                    {{ admin_lang('Failed queue jobs and destructive or arbitrary commands remain review-only to prevent duplicate side effects.') }}
                </span>
                @if ($reviewOnlyAttentionTasks->isNotEmpty())
                    <a href="#operations-scheduler" class="text-decoration-none">
                        {{ admin_lang('Review') }} {{ number_format($reviewOnlyAttentionTasks->count()) }} {{ admin_lang('in Scheduler') }}
                        <i class="fa-solid fa-arrow-down ms-1"></i>
                    </a>
                @endif
            </div>
        </div>
    @endif

    <div class="card mb-4" id="operations-scheduler">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-semibold"><i class="fa-regular fa-clock me-2"></i>{{ admin_lang('Scheduler') }}</div>
                <small class="text-muted">{{ admin_lang('All configured tasks, including review-only attention items.') }}</small>
            </div>
            <small class="text-muted">{{ admin_lang('Missed means no monitored run was observed within 90 seconds after a due time.') }}</small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ admin_lang('Task') }}</th>
                        <th>{{ admin_lang('Schedule') }}</th>
                        <th>{{ admin_lang('Status') }}</th>
                        <th>{{ admin_lang('Last Started') }}</th>
                        <th>{{ admin_lang('Last Finished') }}</th>
                        <th>{{ admin_lang('Next Due') }}</th>
                        <th>{{ admin_lang('Duration') }}</th>
                        <th class="text-end">{{ admin_lang('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($scheduledTasks as $task)
                        <tr>
                            <td style="min-width: 220px;">
                                <div class="fw-semibold">{{ $task->name }}</div>
                                @if ($task->last_error_summary)
                                    <small class="text-danger d-block mt-1">{{ $task->last_error_summary }}</small>
                                @endif
                            </td>
                            <td><code>{{ $task->expression }}</code></td>
                            <td>
                                <span class="badge {{ $schedulerBadges[$task->health] ?? 'bg-secondary' }}">
                                    {{ $schedulerLabels[$task->health] ?? strtoupper($task->health) }}
                                </span>
                            </td>
                            <td>{{ $task->last_started_at ? \Carbon\Carbon::parse($task->last_started_at)->diffForHumans() : admin_lang('Never') }}</td>
                            <td>{{ $task->last_finished_at ? \Carbon\Carbon::parse($task->last_finished_at)->diffForHumans() : '—' }}</td>
                            <td>{{ $task->next_due_at ? $task->next_due_at->diffForHumans() : '—' }}</td>
                            <td>{{ $task->last_duration_ms !== null ? number_format($task->last_duration_ms) . ' ms' : '—' }}</td>
                            <td class="text-end">
                                @if ($task->can_rerun)
                                    <form method="POST"
                                        action="{{ route('admin.system.operations.run', $task->task_key) }}"
                                        class="d-inline-block">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-primary btn-sm action-confirm">
                                            <i class="fa-solid fa-play me-1"></i>{{ admin_lang('Run now') }}
                                        </button>
                                    </form>
                                @elseif (in_array($task->health, ['failed', 'missed', 'invalid'], true))
                                    <span class="text-muted small">{{ admin_lang('Manual review') }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                <i class="fa-regular fa-clock d-block fs-3 mb-2"></i>
                                {{ admin_lang('No scheduler observations yet. The next scheduler tick will register configured tasks.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><i class="fa-solid fa-layer-group me-2"></i>{{ admin_lang('Queue Health') }}</div>
            <small class="text-muted">{{ admin_lang('Delayed = a waiting job is older than two minutes.') }}</small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ admin_lang('Queue') }}</th>
                        <th>{{ admin_lang('Status') }}</th>
                        <th>{{ admin_lang('Waiting') }}</th>
                        <th>{{ admin_lang('Processing') }}</th>
                        <th>{{ admin_lang('Failed 24h') }}</th>
                        <th>{{ admin_lang('Oldest Waiting') }}</th>
                        <th>{{ admin_lang('Last Completed Signal') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($queues as $queue)
                        <tr>
                            <td><code>{{ $queue->queue }}</code></td>
                            <td>
                                <span class="badge {{ $queueBadges[$queue->health] ?? 'bg-secondary' }}">
                                    {{ strtoupper($queue->health) }}
                                </span>
                            </td>
                            <td>{{ number_format($queue->waiting) }}</td>
                            <td>{{ number_format($queue->processing) }}</td>
                            <td>
                                <span class="{{ $queue->failed_24h > 0 ? 'text-danger fw-semibold' : '' }}">
                                    {{ number_format($queue->failed_24h) }}
                                </span>
                            </td>
                            <td>{{ $queue->oldest_waiting_at ? $queue->oldest_waiting_at->diffForHumans() : '—' }}</td>
                            <td>
                                @if ($queue->last_job_finished_at)
                                    <span>{{ $queue->last_job_finished_at->diffForHumans() }}</span>
                                    @if ($queue->last_job_status)
                                        <small class="text-muted">({{ $queue->last_job_status }})</small>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer text-muted small">
            {{ admin_lang('An idle queue does not prove a worker is alive. If waiting work becomes delayed, check the managed worker process.') }}
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-7">
            <div class="card h-100">
                <div class="card-header">
                    <i class="fa-solid fa-clock-rotate-left me-2"></i>{{ admin_lang('Recent Scheduler Runs') }}
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>{{ admin_lang('Task') }}</th>
                                <th>{{ admin_lang('Status') }}</th>
                                <th>{{ admin_lang('Finished') }}</th>
                                <th>{{ admin_lang('Duration') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentSchedulerRuns as $run)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $run->name }}</div>
                                        @if ($run->context_label)
                                            <span class="badge bg-light text-dark border mt-1">{{ $run->context_label }}</span>
                                        @endif
                                        @if ($run->error_summary)
                                            <small class="text-danger d-block mt-1">{{ $run->error_summary }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $runBadges[$run->status] ?? 'bg-secondary' }}">
                                            {{ strtoupper($run->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $run->finished_at ? $run->finished_at->diffForHumans() : ($run->started_at ? $run->started_at->diffForHumans() : '—') }}</td>
                                    <td>{{ $run->duration_ms !== null ? number_format($run->duration_ms) . ' ms' : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-5">
                                        {{ admin_lang('No scheduler execution history has been observed yet.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card h-100">
                <div class="card-header">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ admin_lang('Recent Failed Jobs') }}
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>{{ admin_lang('Job') }}</th>
                                <th>{{ admin_lang('Queue') }}</th>
                                <th>{{ admin_lang('Failed') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentFailures as $failure)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $failure->name }}</div>
                                        @if ($failure->error_summary)
                                            <small class="text-danger d-block mt-1">{{ $failure->error_summary }}</small>
                                        @endif
                                    </td>
                                    <td><code>{{ $failure->queue }}</code></td>
                                    <td>{{ $failure->failed_at ? $failure->failed_at->diffForHumans() : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-5">
                                        <i class="fa-regular fa-circle-check text-success d-block fs-3 mb-2"></i>
                                        {{ admin_lang('No failed jobs found.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer text-muted small">
                    <i class="fa-solid fa-shield-halved me-1"></i>
                    {{ admin_lang('Failed queue jobs are review-only here because retrying an exchange mutation can duplicate side effects.') }}
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><i class="fa-solid fa-list-check me-2"></i>{{ admin_lang('Recent Queue Executions') }}</div>
            <small class="text-muted">{{ admin_lang('Sanitized execution metadata only') }}</small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ admin_lang('Job') }}</th>
                        <th>{{ admin_lang('Queue') }}</th>
                        <th>{{ admin_lang('Status') }}</th>
                        <th>{{ admin_lang('Attempt') }}</th>
                        <th>{{ admin_lang('Finished') }}</th>
                        <th>{{ admin_lang('Duration') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentRuns as $run)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $run->name }}</div>
                                @if ($run->context_label)
                                    <small class="text-muted d-block">{{ $run->context_label }}</small>
                                @endif
                                @if ($run->error_summary)
                                    <small class="text-danger d-block mt-1">{{ $run->error_summary }}</small>
                                @endif
                            </td>
                            <td><code>{{ $run->queue ?: 'default' }}</code></td>
                            <td>
                                <span class="badge {{ $runBadges[$run->status] ?? 'bg-secondary' }}">
                                    {{ strtoupper($run->status) }}
                                </span>
                            </td>
                            <td>{{ number_format($run->attempt) }}</td>
                            <td>{{ $run->finished_at ? $run->finished_at->diffForHumans() : ($run->started_at ? $run->started_at->diffForHumans() : '—') }}</td>
                            <td>{{ $run->duration_ms !== null ? number_format($run->duration_ms) . ' ms' : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                {{ admin_lang('No queue execution history has been observed yet.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
