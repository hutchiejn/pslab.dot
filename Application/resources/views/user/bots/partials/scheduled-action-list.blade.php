@php
    $scheduleItems = $scheduleItems ?? collect();
    $allowCancellation = (bool) ($allowCancellation ?? false);
    $showHistoryTime = (bool) ($showHistoryTime ?? false);
    $emptyTitle = $emptyTitle ?? 'No scheduled actions';
    $emptyMessage = $emptyMessage ?? 'Scheduled actions will appear here.';
    $formatScheduledNumber = static function ($value, int $precision = 8): string {
        if ($value === null) {
            return '--';
        }

        return rtrim(rtrim(number_format((float) $value, $precision, '.', ','), '0'), '.');
    };
@endphp

@if (count($scheduleItems) === 0)
    <div class="bot-list-card bot-scheduled-actions-empty {{ $showHistoryTime ? 'm-3' : '' }}">
        <div class="bot-scheduled-actions-empty-icon"><i class="fas fa-clock"></i></div>
        <div class="bot-scheduled-actions-empty-title">{{ $emptyTitle }}</div>
        <div class="bot-muted small">{{ $emptyMessage }}</div>
    </div>
@else
    @php
        $scheduledRows = [];
    @endphp
    @foreach ($scheduleItems as $scheduledAction)
        @php
            $scheduledStatus = strtolower((string) $scheduledAction->status);
            $scheduledStatusClass = match ($scheduledStatus) {
                'executed' => 'bot-badge-active',
                'failed', 'cancelled' => 'bot-badge-error',
                'executing' => 'bot-badge-paused',
                default => 'bot-badge-draft',
            };
            $scheduledActionLabel = strtoupper((string) $scheduledAction->action);
            if (!$isSpotBot && $scheduledAction->position_type) {
                $scheduledActionLabel .= ' ' . strtoupper((string) $scheduledAction->position_type);
            }

            $scheduledPercentage = $formatScheduledNumber($scheduledAction->percentage, 4);
            $scheduledReferencePrice = $formatScheduledNumber($scheduledAction->reference_price);
            $scheduledTargetPrice = $formatScheduledNumber($scheduledAction->target_price);
            $scheduledAt = $botTimezoneService->formatDateForTimezone(
                $scheduledAction->scheduled_at,
                $scheduledAction->user_timezone
            ) ?? '--';

            if ($scheduledAction->trigger_type === \App\Models\BotScheduledAction::TRIGGER_DATETIME) {
                $scheduledTriggerTitle = 'Date and time';
                $scheduledTriggerDetail = $scheduledAt . ($scheduledAction->user_timezone ? ' (' . $scheduledAction->user_timezone . ')' : '');
            } elseif ($scheduledAction->trigger_type === \App\Models\BotScheduledAction::TRIGGER_PRICE_INCREASE_PERCENTAGE) {
                $scheduledTriggerTitle = 'Price increases ' . $scheduledPercentage . '%';
                $scheduledTriggerDetail = $bot->symbol . ': ' . $scheduledReferencePrice . ' to ' . $scheduledTargetPrice;
            } elseif ($scheduledAction->trigger_type === \App\Models\BotScheduledAction::TRIGGER_PRICE_DECREASE_PERCENTAGE) {
                $scheduledTriggerTitle = 'Price decreases ' . $scheduledPercentage . '%';
                $scheduledTriggerDetail = $bot->symbol . ': ' . $scheduledReferencePrice . ' to ' . $scheduledTargetPrice;
            } else {
                $scheduledTriggerTitle = 'Target price';
                $scheduledTriggerDetail = $bot->symbol . ' ' . ($scheduledAction->price_condition === 'lte' ? 'at or below ' : 'at or above ') . $scheduledTargetPrice;
            }

            $scheduledStopLoss = data_get($scheduledAction->sl_tp_config, 'stop_loss.value');
            $scheduledTakeProfit = data_get($scheduledAction->sl_tp_config, 'take_profit.value');
            $scheduledProtection = collect([
                $scheduledStopLoss !== null ? 'SL ' . $formatScheduledNumber($scheduledStopLoss, 4) . '%' : null,
                $scheduledTakeProfit !== null ? 'TP ' . $formatScheduledNumber($scheduledTakeProfit, 4) . '%' : null,
            ])->filter()->implode(' · ');
            $historyTime = match ($scheduledStatus) {
                'executed' => $scheduledAction->executed_at,
                'cancelled' => $scheduledAction->cancelled_at,
                default => $scheduledAction->last_attempt_at ?: $scheduledAction->updated_at,
            };
            $historyTimeLabel = $historyTime ? $formatBotDate($historyTime) : '--';
            $scheduledDetails = array_filter([
                'Status' => ucfirst($scheduledStatus),
                'Action' => ucfirst((string) $scheduledAction->action),
                'Direction' => !$isSpotBot && $scheduledAction->position_type ? ucfirst((string) $scheduledAction->position_type) : null,
                'Trigger' => $scheduledTriggerTitle,
                'Reference price' => $scheduledAction->reference_price !== null ? $scheduledReferencePrice : null,
                'Target price' => $scheduledAction->target_price !== null ? $scheduledTargetPrice : null,
                'Scheduled for' => $scheduledAction->trigger_type === \App\Models\BotScheduledAction::TRIGGER_DATETIME ? $scheduledAt : null,
                'Timezone' => $scheduledAction->user_timezone ?: null,
                'Protection' => $scheduledAction->action === \App\Models\BotScheduledAction::ACTION_OPEN ? ($scheduledProtection ?: 'Not configured') : null,
                'Execution accounts' => is_array($scheduledAction->target_ids)
                    ? (($scheduledAction->target_scope === 'selected' ? 'Selected' : 'All enabled at creation') . ' · ' . count($scheduledAction->target_ids) . ' target(s)')
                    : 'Legacy single-account schedule',
                'Attempts' => (string) $scheduledAction->attempt_count,
                'Status updated' => $historyTimeLabel,
            ], static fn ($value) => $value !== null);
            $scheduledActionCancelLabel = ucfirst(strtolower($scheduledActionLabel));
            $scheduledActionCancelFormId = 'botScheduledActionCancelForm' . $scheduledAction->getKey();
            $scheduledRows[] = compact(
                'scheduledAction',
                'scheduledStatus',
                'scheduledStatusClass',
                'scheduledActionLabel',
                'scheduledTriggerTitle',
                'scheduledTriggerDetail',
                'scheduledProtection',
                'historyTimeLabel',
                'scheduledDetails',
                'scheduledActionCancelLabel',
                'scheduledActionCancelFormId'
            );
        @endphp
    @endforeach

    @if ($showHistoryTime)
        <div class="bot-schedule-history-table-wrap">
            <table class="table bot-table bot-schedule-history-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Action</th>
                        <th scope="col">Trigger</th>
                        <th scope="col">Status</th>
                        <th scope="col">Updated</th>
                        <th scope="col">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($scheduledRows as $row)
                        @php
                            extract($row);
                        @endphp
                        <tr>
                            <td data-label="Action">
                                <strong class="bot-schedule-history-action">{{ $scheduledActionLabel }}</strong>
                                @if (is_array($scheduledAction->target_ids))
                            <div class="bot-muted small mt-1">{{ $scheduledAction->target_scope === 'selected' ? 'Selected accounts' : 'All accounts at creation' }} · {{ count($scheduledAction->target_ids) }} target(s)</div>
                        @endif
                        @if ($scheduledProtection !== '')
                                    <span class="bot-badge bot-badge-active bot-schedule-history-protection">{{ $scheduledProtection }}</span>
                                @endif
                            </td>
                            <td data-label="Trigger">
                                <span class="bot-schedule-history-trigger">{{ $scheduledTriggerTitle }}</span>
                                <small class="bot-schedule-history-trigger-meta">{{ $scheduledTriggerDetail }}</small>
                            </td>
                            <td data-label="Status">
                                <span class="bot-badge {{ $scheduledStatusClass }}">{{ ucfirst($scheduledStatus) }}</span>
                            </td>
                            <td data-label="Updated" class="bot-schedule-history-updated">{{ $historyTimeLabel }}</td>
                            <td data-label="Details" class="bot-schedule-history-details">
                                <button
                                    type="button"
                                    class="btn btn-bot-details btn-xs btn-details"
                                    aria-label="View details for {{ strtolower($scheduledActionLabel) }} scheduled action"
                                    data-title="{{ $scheduledActionLabel }} details"
                                    data-json="{{ $scheduledAction->execution_result !== null ? json_encode($scheduledAction->execution_result) : '' }}"
                                    data-message="{{ $scheduledAction->failure_message ?? '' }}"
                                    data-resolved="{{ json_encode($scheduledDetails) }}"
                                    data-resolved-label="Schedule details"
                                    data-resolved-badge="Schedule"
                                    data-message-label="Failure reason"
                                    data-payload-label="Execution result"
                                    data-empty-payload-message="No execution result was recorded for this scheduled action.">
                                    Details
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="d-grid gap-2">
            @foreach ($scheduledRows as $row)
                @php
                    extract($row);
                @endphp
                <div class="bot-list-card bot-scheduled-action-row d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <strong>{{ $scheduledActionLabel }}</strong>
                            <span class="bot-badge {{ $scheduledStatusClass }}">{{ ucfirst($scheduledStatus) }}</span>
                        </div>
                        <div class="bot-muted small">
                            {{ $scheduledTriggerTitle }}: {{ $scheduledTriggerDetail }}
                        </div>
                        @if ($scheduledProtection !== '')
                            <div class="small mt-1"><span class="bot-badge bot-badge-active">{{ $scheduledProtection }}</span></div>
                        @endif
                        @if ($scheduledAction->failure_message)
                            <div class="text-danger small mt-1">{{ $scheduledAction->failure_message }}</div>
                        @endif
                    </div>

                    @if ($allowCancellation && $scheduledAction->status === \App\Models\BotScheduledAction::STATUS_PENDING)
                        <form
                            id="{{ $scheduledActionCancelFormId }}"
                            action="{{ route('user.bots.scheduled-actions.destroy', [$bot, $scheduledAction]) }}"
                            method="POST"
                            data-ajax-submit
                            data-scheduled-action-cancel-form>
                            @csrf
                            @method('DELETE')
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#botScheduledActionCancelModal"
                                data-scheduled-action-cancel-trigger
                                data-form-id="{{ $scheduledActionCancelFormId }}"
                                data-action-label="{{ $scheduledActionCancelLabel }}">
                                Cancel
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
@endif
