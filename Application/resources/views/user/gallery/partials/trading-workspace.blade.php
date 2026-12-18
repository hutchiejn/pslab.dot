@php
    $dashboardBots = $workspace['bots'] ?? collect();
    $dashboardActivity = $workspace['activity'] ?? collect();
    $dashboardCanControl = !app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
@endphp
<section class="acx-trading-workspace">
    <article id="dashboardBotController" class="card-v border p-3 card-no-hover acx-surface acx-workspace-card">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h4 class="acx-dashboard-chart-title mb-0">Bot Controller</h4><a href="{{ route('user.bots.index') }}" class="acx-workspace-link">View All Bots <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></a></div>
        <p class="acx-dashboard-chart-copy">Your most recent bots, with active bots first. Pause closes any open position after confirmation.</p>
        <div class="acx-controller-list">
            @forelse ($dashboardBots as $bot)
                <div class="acx-controller-row">
                    <span class="acx-controller-icon" aria-hidden="true"><i class="fas {{ $bot->status ? 'fa-robot' : 'fa-pause' }}"></i></span>
                    <div class="acx-controller-info"><a href="{{ route('user.bots.show', $bot) }}">{{ $bot->name }}</a><small>{{ $bot->symbol }} · {{ $bot->executionTargets->count() > 1 ? $bot->executionTargets->count() . ' execution targets' : ($bot->exchangeApiKey?->exchange?->displayLabel() ?? 'Exchange unavailable') }}</small></div>
                    <span class="badge-soft {{ $bot->status ? 'badge-ok' : 'badge-warn' }}">{{ $bot->status ? 'Active' : 'Paused' }}</span>
                    @if ($dashboardCanControl)
                        <form id="dashboardBotStatus-{{ $bot->id }}" action="{{ $bot->status ? route('user.bots.pause', $bot) : route('user.bots.resume', $bot) }}" method="POST" class="m-0" data-ajax-submit>
                            @csrf
                            @if ($bot->status)<input type="hidden" name="pause_request_id" value="{{ $workspace['pause_ids'][$bot->id] }}">@endif
                            <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#dashboardBotStatusModal" data-dashboard-bot-status
                                data-form-id="dashboardBotStatus-{{ $bot->id }}" data-bot-name="{{ $bot->name }}" data-bot-action="{{ $bot->status ? 'pause' : 'resume' }}">{{ $bot->status ? 'Pause' : 'Resume' }}</button>
                        </form>
                    @endif
                    <a href="{{ route('user.bots.show', $bot) }}#webhook-setup" class="acx-workspace-link" aria-label="Setup guide for {{ $bot->name }}"><i class="fas fa-link" aria-hidden="true"></i></a>
                </div>
            @empty
                <p class="acx-stat-copy mb-0">No bots yet. Create your first bot to start tracking recorded performance and activity here.</p>
            @endforelse
        </div>
    </article>
    <article class="card-v border p-3 card-no-hover acx-surface acx-workspace-card">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h4 class="acx-dashboard-chart-title mb-0">Execution Stream</h4><a href="{{ route('user.operations.index') }}" class="acx-workspace-link">Operations <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></a></div>
        <div class="acx-activity-filters mb-3" role="group" aria-label="Filter execution activity">
            @foreach (['all' => 'All Logs', 'tradingview' => 'TradingView', 'manual' => 'Manual'] as $source => $label)<button type="button" class="acx-activity-filter{{ $source === 'all' ? ' is-active' : '' }}" data-dashboard-activity-filter="{{ $source }}" aria-pressed="{{ $source === 'all' ? 'true' : 'false' }}">{{ $label }}</button>@endforeach
        </div>
        <div class="acx-activity-list">
            @foreach ($dashboardActivity as $activity)
                <div class="acx-activity-row" data-dashboard-activity-source="{{ $activity['source'] }}">
                    <span class="acx-activity-icon" aria-hidden="true"><i class="fas {{ $activity['source'] === 'tradingview' ? 'fa-bolt' : 'fa-exchange-alt' }}"></i></span>
                    <div><a href="{{ $activity['bot_url'] }}">{{ $activity['name'] }}</a><small>{{ $activity['bot_name'] }} @if($activity['pnl'] !== null) · <span class="{{ $activity['pnl'] > 0 ? 'text-success' : ($activity['pnl'] < 0 ? 'text-danger' : '') }}">{{ number_format($activity['pnl'], 2) }} USDT</span>@endif</small></div>
                    <time datetime="{{ $activity['at']?->toIso8601String() }}" title="{{ app(\App\Services\UserTimezoneService::class)->formatDateForUser($activity['at'], authUser()) }}">{{ $activity['at']?->diffForHumans() }}</time>
                </div>
            @endforeach
            <p class="acx-stat-copy mb-0" data-dashboard-activity-empty @if($dashboardActivity->isNotEmpty()) hidden @endif>No recorded activity for this view yet.</p>
        </div>
        <small class="acx-activity-note">Recent recorded events. Refresh the page for new activity.</small>
    </article>
</section>
@push('modals')
    <x-modal id="dashboardBotStatusModal" theme="dark" footerAlign="end">
        <x-slot:header><h5 class="modal-title" data-dashboard-status-title>Update Bot Status?</h5></x-slot:header>
        <p class="bot-muted mb-0" data-dashboard-status-copy></p>
        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="" class="btn btn-primary btn-sm" data-dashboard-status-confirm data-processing-submit data-processing-text="Processing...">Confirm</button>
        </x-slot:footer>
    </x-modal>
@endpush
