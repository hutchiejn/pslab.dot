<?php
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
?>

<?php if(count($scheduleItems) === 0): ?>
    <div class="bot-list-card bot-scheduled-actions-empty <?php echo e($showHistoryTime ? 'm-3' : ''); ?>">
        <div class="bot-scheduled-actions-empty-icon"><i class="fas fa-clock"></i></div>
        <div class="bot-scheduled-actions-empty-title"><?php echo e($emptyTitle); ?></div>
        <div class="bot-muted small"><?php echo e($emptyMessage); ?></div>
    </div>
<?php else: ?>
    <?php
        $scheduledRows = [];
    ?>
    <?php $__currentLoopData = $scheduleItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $scheduledAction): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php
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
        ?>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

    <?php if($showHistoryTime): ?>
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
                    <?php $__currentLoopData = $scheduledRows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            extract($row);
                        ?>
                        <tr>
                            <td data-label="Action">
                                <strong class="bot-schedule-history-action"><?php echo e($scheduledActionLabel); ?></strong>
                                <?php if(is_array($scheduledAction->target_ids)): ?>
                            <div class="bot-muted small mt-1"><?php echo e($scheduledAction->target_scope === 'selected' ? 'Selected accounts' : 'All accounts at creation'); ?> · <?php echo e(count($scheduledAction->target_ids)); ?> target(s)</div>
                        <?php endif; ?>
                        <?php if($scheduledProtection !== ''): ?>
                                    <span class="bot-badge bot-badge-active bot-schedule-history-protection"><?php echo e($scheduledProtection); ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Trigger">
                                <span class="bot-schedule-history-trigger"><?php echo e($scheduledTriggerTitle); ?></span>
                                <small class="bot-schedule-history-trigger-meta"><?php echo e($scheduledTriggerDetail); ?></small>
                            </td>
                            <td data-label="Status">
                                <span class="bot-badge <?php echo e($scheduledStatusClass); ?>"><?php echo e(ucfirst($scheduledStatus)); ?></span>
                            </td>
                            <td data-label="Updated" class="bot-schedule-history-updated"><?php echo e($historyTimeLabel); ?></td>
                            <td data-label="Details" class="bot-schedule-history-details">
                                <button
                                    type="button"
                                    class="btn btn-bot-details btn-xs btn-details"
                                    aria-label="View details for <?php echo e(strtolower($scheduledActionLabel)); ?> scheduled action"
                                    data-title="<?php echo e($scheduledActionLabel); ?> details"
                                    data-json="<?php echo e($scheduledAction->execution_result !== null ? json_encode($scheduledAction->execution_result) : ''); ?>"
                                    data-message="<?php echo e($scheduledAction->failure_message ?? ''); ?>"
                                    data-resolved="<?php echo e(json_encode($scheduledDetails)); ?>"
                                    data-resolved-label="Schedule details"
                                    data-resolved-badge="Schedule"
                                    data-message-label="Failure reason"
                                    data-payload-label="Execution result"
                                    data-empty-payload-message="No execution result was recorded for this scheduled action.">
                                    Details
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="d-grid gap-2">
            <?php $__currentLoopData = $scheduledRows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    extract($row);
                ?>
                <div class="bot-list-card bot-scheduled-action-row d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <strong><?php echo e($scheduledActionLabel); ?></strong>
                            <span class="bot-badge <?php echo e($scheduledStatusClass); ?>"><?php echo e(ucfirst($scheduledStatus)); ?></span>
                        </div>
                        <div class="bot-muted small">
                            <?php echo e($scheduledTriggerTitle); ?>: <?php echo e($scheduledTriggerDetail); ?>

                        </div>
                        <?php if($scheduledProtection !== ''): ?>
                            <div class="small mt-1"><span class="bot-badge bot-badge-active"><?php echo e($scheduledProtection); ?></span></div>
                        <?php endif; ?>
                        <?php if($scheduledAction->failure_message): ?>
                            <div class="text-danger small mt-1"><?php echo e($scheduledAction->failure_message); ?></div>
                        <?php endif; ?>
                    </div>

                    <?php if($allowCancellation && $scheduledAction->status === \App\Models\BotScheduledAction::STATUS_PENDING): ?>
                        <form
                            id="<?php echo e($scheduledActionCancelFormId); ?>"
                            action="<?php echo e(route('user.bots.scheduled-actions.destroy', [$bot, $scheduledAction])); ?>"
                            method="POST"
                            data-ajax-submit
                            data-scheduled-action-cancel-form>
                            <?php echo csrf_field(); ?>
                            <?php echo method_field('DELETE'); ?>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#botScheduledActionCancelModal"
                                data-scheduled-action-cancel-trigger
                                data-form-id="<?php echo e($scheduledActionCancelFormId); ?>"
                                data-action-label="<?php echo e($scheduledActionCancelLabel); ?>">
                                Cancel
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\scheduled-action-list.blade.php ENDPATH**/ ?>