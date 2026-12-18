@extends('user.layouts.app')

@section('title', 'Operations')

@section('content')
    @php
        $healthClass = function ($health) {
            return match ($health) {
                'healthy', 'idle' => 'bot-badge-active',
                'processing', 'running', 'waiting' => 'bot-badge-draft',
                'failed', 'missed', 'invalid', 'delayed', 'attention' => 'bot-badge-error',
                default => 'bot-badge-neutral',
            };
        };
        $healthLabel = function ($health) {
            return match ($health) {
                'healthy' => 'Healthy',
                'idle' => 'Available',
                'processing' => 'Processing',
                'running' => 'Running',
                'waiting' => 'Waiting',
                'failed' => 'Failed',
                'missed' => 'Missed',
                'invalid' => 'Needs attention',
                'delayed' => 'Delayed',
                'attention' => 'Needs attention',
                'never' => 'Not observed yet',
                default => ucfirst((string) $health),
            };
        };
        $overallHealthy = $summary['attention'] === 0 && $summary['system_attention'] === 0;
    @endphp

    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-wave-square"></i> Bot Operations</span>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h5 class="mb-0">Operations status</h5>
                    <span class="bot-badge {{ $overallHealthy ? 'bot-badge-active' : 'bot-badge-error' }}">
                        <i class="fas {{ $overallHealthy ? 'fa-check-circle' : 'fa-exclamation-circle' }}"></i>
                        {{ $overallHealthy ? 'All clear' : 'Attention needed' }}
                    </span>
                    <span class="bot-badge bot-badge-neutral">
                        <i class="far fa-clock"></i> Updated {{ $refreshedAt->diffForHumans() }}
                    </span>
                </div>
                <p class="mb-0">
                    Track bot-related background activity and shared automation checks for your account.
                    This page is read-only and never exposes other users, API credentials, raw queue payloads, or stack traces.
                </p>
            </div>
            <div class="bot-card-actions">
                <a href="{{ route('user.operations.index', $selectedBot ? ['bot' => $selectedBot->hash] : []) }}" class="btn btn-light btn-md">
                    <i class="fas fa-sync-alt me-2"></i>Refresh
                </a>
                <a href="{{ route('user.bots.index') }}" class="btn btn-primary btn-md">
                    <i class="fas fa-robot me-2"></i>View Bots
                </a>
            </div>
        </div>

        @if (!$monitorReady)
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-triangle-exclamation mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Operations monitoring is not fully ready</strong>
                    <span>Some history may be unavailable until monitoring migrations are applied and workers process new jobs.</span>
                </div>
            </div>
        @elseif (!$overallHealthy)
            <div class="bot-callout bot-callout-warning mb-3">
                <i class="fas fa-circle-info mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Some activity needs attention</strong>
                    <span>Review highlighted bot activity or shared automation health below. This does not automatically mean your bot failed.</span>
                </div>
            </div>
        @endif

        <div class="bot-panel bot-panel-with-filter mb-3">
            <div class="bot-panel-header align-items-center">
                <div class="d-flex align-items-start gap-3">
                    <span class="bot-tab-icon"><i class="fas fa-filter"></i></span>
                    <div>
                        <h6 class="bot-panel-title mb-1">View scope</h6>
                        <p class="bot-panel-subtitle mb-0">
                            {{ $selectedBot ? 'Showing activity for the selected bot.' : 'Showing activity across all of your bots.' }}
                        </p>
                    </div>
                </div>
                <form method="GET" action="{{ route('user.operations.index') }}" class="bot-filter-bar align-items-end">
                    <div>
                        <label for="operationsBotFilter" class="form-label bot-label mb-2">Bot</label>
                        <select id="operationsBotFilter" name="bot" class="form-select">
                            <option value="">All my bots</option>
                            @foreach ($bots as $bot)
                                <option value="{{ $bot->hash }}" @selected($selectedBot && $selectedBot->id === $bot->id)>
                                    {{ $bot->name }} · {{ $bot->symbol }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-light">Apply</button>
                </form>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-robot me-1"></i>Bots in Scope</span>
                    <div class="bot-metric-value fs-4">{{ $summary['bots'] }}</div>
                    <div class="bot-muted small mt-1">{{ $selectedBot ? 'Selected bot' : 'Included in this view' }}</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-spinner me-1"></i>In Progress</span>
                    <div class="bot-metric-value fs-4">{{ $summary['processing'] }}</div>
                    <div class="bot-muted small mt-1">Bot actions currently running</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-triangle-exclamation me-1"></i>Needs Attention</span>
                    <div class="bot-metric-value fs-4">{{ $summary['attention'] }}</div>
                    <div class="bot-muted small mt-1">Issues affecting your bots</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="bot-metric h-100">
                    <span class="bot-metric-label"><i class="fas fa-server me-1"></i>System Checks</span>
                    <div class="bot-metric-value fs-4">{{ $summary['system_attention'] }}</div>
                    <div class="bot-muted small mt-1">Shared automation checks needing review</div>
                </div>
            </div>
        </div>

        <div class="bot-panel mb-3">
            <div class="bot-panel-header">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h6 class="bot-panel-title mb-0">Your Bot Operations</h6>
                        <span class="bot-badge bot-badge-neutral">{{ $operations->count() }} shown</span>
                    </div>
                    <p class="bot-panel-subtitle mb-0">
                        Scale-In, protection, scheduled action, webhook, and close synchronization activity for your bots.
                    </p>
                </div>
            </div>
            <div class="bot-panel-body">
                @forelse ($operations as $operation)
                    @if ($loop->first)
                        <div class="table-responsive">
                            <table class="table bot-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Bot</th>
                                        <th>Operation</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th>What this means</th>
                                    </tr>
                                </thead>
                                <tbody>
                    @endif
                                    <tr>
                                        <td>
                                            <a href="{{ route('user.bots.show', $operation->bot->hash) }}" class="text-decoration-none fw-semibold">
                                                {{ $operation->bot->display_name }}
                                            </a>
                                            <div class="bot-muted small">
                                                {{ $operation->bot->exchange_label }} · {{ $operation->bot->symbol }}
                                            </div>
                                        </td>
                                        <td>{{ $operation->label }}</td>
                                        <td>
                                            <span class="bot-badge {{ $healthClass($operation->health) }}">
                                                {{ $operation->status }}
                                            </span>
                                        </td>
                                        <td>{{ $operation->occurred_at?->diffForHumans() ?? 'Unknown' }}</td>
                                        <td class="bot-muted">
                                            {{ $operation->message ?: ($operation->health === 'processing' ? 'The system is working on this operation.' : 'No action required.') }}
                                        </td>
                                    </tr>
                    @if ($loop->last)
                                </tbody>
                            </table>
                        </div>
                    @endif
                @empty
                    <div class="text-center py-4">
                        <span class="bot-empty-icon"><i class="fas fa-check-circle"></i></span>
                        <h6 class="bot-card-title mb-2">No bot operations need attention</h6>
                        <p class="bot-muted mb-0">Pending, failed, or recently completed bot activity will appear here when relevant.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7">
                <div class="bot-panel h-100">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">System Checks</h6>
                            <p class="bot-panel-subtitle mb-0">
                                Shared scheduler checks that support bot automation. Technical command text and server details stay hidden.
                            </p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        @forelse ($systemChecks as $check)
                            @if ($loop->first)
                                <div class="table-responsive">
                                    <table class="table bot-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Service</th>
                                                <th>Status</th>
                                                <th>Last completed</th>
                                                <th>Next expected</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                            @endif
                                            <tr>
                                                <td><strong>{{ $check->label }}</strong></td>
                                                <td>
                                                    <span class="bot-badge {{ $healthClass($check->health) }}">
                                                        {{ $healthLabel($check->health) }}
                                                    </span>
                                                </td>
                                                <td>{{ $check->last_finished_at?->diffForHumans() ?? 'Not observed yet' }}</td>
                                                <td>{{ $check->next_due_at?->diffForHumans() ?? 'Unknown' }}</td>
                                            </tr>
                            @if ($loop->last)
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @empty
                            <div class="text-center py-4">
                                <span class="bot-empty-icon"><i class="fas fa-clock"></i></span>
                                <h6 class="bot-card-title mb-2">No scheduler history yet</h6>
                                <p class="bot-muted mb-0">History appears after the scheduler runs with Operations monitoring enabled.</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="bot-panel h-100">
                    <div class="bot-panel-header">
                        <div>
                            <h6 class="bot-panel-title mb-1">Background Services</h6>
                            <p class="bot-panel-subtitle mb-0">
                                Safe aggregate worker and queue status. Queue counts and other users' jobs stay private.
                            </p>
                        </div>
                    </div>
                    <div class="bot-panel-body">
                        <div class="d-grid gap-3">
                            @forelse ($queueServices as $service)
                                <div class="bot-list-card">
                                    <div class="d-flex align-items-center justify-content-between gap-3">
                                        <div>
                                            <strong>{{ $service->label }}</strong>
                                            <div class="bot-muted small mt-1">
                                                Last observed {{ $service->last_job_finished_at?->diffForHumans() ?? 'when a job is processed' }}
                                            </div>
                                        </div>
                                        <span class="bot-badge {{ $healthClass($service->health) }}">
                                            {{ $healthLabel($service->health) }}
                                        </span>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center py-4">
                                    <span class="bot-empty-icon"><i class="fas fa-layer-group"></i></span>
                                    <h6 class="bot-card-title mb-2">No background service history yet</h6>
                                    <p class="bot-muted mb-0">Service status appears after queue workers process monitored jobs.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Recent Activity</h6>
                    <p class="bot-panel-subtitle mb-0">
                        Recent bot-related background processing for your account. This remains diagnostic history, not a command console.
                    </p>
                </div>
            </div>
            <div class="bot-panel-body">
                @forelse ($recentRuns as $run)
                    @if ($loop->first)
                        <div class="table-responsive">
                            <table class="table bot-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Bot</th>
                                        <th>Job</th>
                                        <th>Service</th>
                                        <th>Status</th>
                                        <th>Duration</th>
                                        <th>Finished</th>
                                    </tr>
                                </thead>
                                <tbody>
                    @endif
                                    <tr>
                                        <td>
                                            @if ($run->bot)
                                                <a href="{{ route('user.bots.show', $run->bot->hash) }}" class="text-decoration-none fw-semibold">
                                                    {{ $run->bot->display_name }}
                                                </a>
                                            @else
                                                <span class="bot-muted">Account task</span>
                                            @endif
                                        </td>
                                        <td>
                                            {{ $run->label }}
                                            @if ($run->message)
                                                <div class="bot-muted small mt-1">{{ $run->message }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $run->queue_label }}</td>
                                        <td>
                                            <span class="bot-badge {{ $healthClass($run->health) }}">{{ ucfirst($run->status) }}</span>
                                        </td>
                                        <td>{{ !is_null($run->duration_ms) ? number_format($run->duration_ms) . ' ms' : '—' }}</td>
                                        <td>{{ $run->finished_at?->diffForHumans() ?? $run->started_at?->diffForHumans() ?? 'Queued' }}</td>
                                    </tr>
                    @if ($loop->last)
                                </tbody>
                            </table>
                        </div>
                    @endif
                @empty
                    <div class="text-center py-4">
                        <span class="bot-empty-icon"><i class="fas fa-stream"></i></span>
                        <h6 class="bot-card-title mb-2">No tagged queue history yet</h6>
                        <p class="bot-muted mb-0">New bot jobs appear here after workers process them with Operations monitoring enabled.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
@endsection

@include('user.bots.partials.ui-styles')
