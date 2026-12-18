<?php

namespace App\Console\Commands;

use App\Models\BotScheduledAction;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ReportBotScheduledActionStatus extends Command
{
    public const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE6_V2';

    protected $signature = 'bots:scheduled-actions-status
        {--stale-minutes=10 : Age in minutes before a triggered/executing action is considered stale}
        {--due-grace-minutes=2 : Grace period for a due datetime action that has not been triggered}';

    protected $description = 'Report Scheduled Actions runtime health without mutating trading state';

    public function handle(): int
    {
        if (!Schema::hasTable('bot_scheduled_actions')) {
            $this->error('bot_scheduled_actions table is missing. Run migrations before using Scheduled Actions.');

            return self::FAILURE;
        }

        $staleMinutes = max(1, (int) $this->option('stale-minutes'));
        $dueGraceMinutes = max(1, (int) $this->option('due-grace-minutes'));

        $statuses = [
            BotScheduledAction::STATUS_PENDING,
            BotScheduledAction::STATUS_EXECUTING,
            BotScheduledAction::STATUS_EXECUTED,
            BotScheduledAction::STATUS_SKIPPED,
            BotScheduledAction::STATUS_FAILED,
            BotScheduledAction::STATUS_CANCELLED,
        ];

        $this->table(
            ['Status', 'Count'],
            collect($statuses)->map(fn (string $status) => [
                $status,
                BotScheduledAction::query()->where('status', $status)->count(),
            ])->all()
        );

        $triggeredPending = BotScheduledAction::query()
            ->pending()
            ->whereNotNull('triggered_at')
            ->count();

        $cutoff = now()->subMinutes($staleMinutes);
        $staleTriggeredPending = BotScheduledAction::query()
            ->pending()
            ->whereNotNull('triggered_at')
            ->where(function ($query) use ($cutoff) {
                $query->where(function ($neverAttempted) use ($cutoff) {
                    $neverAttempted->whereNull('last_attempt_at')
                        ->where('triggered_at', '<=', $cutoff);
                })->orWhere('last_attempt_at', '<=', $cutoff);
            })
            ->count();

        $dueUntriggeredDatetime = BotScheduledAction::query()
            ->pending()
            ->where('trigger_type', BotScheduledAction::TRIGGER_DATETIME)
            ->whereNull('triggered_at')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now()->subMinutes($dueGraceMinutes))
            ->count();

        $staleExecuting = BotScheduledAction::query()
            ->where('status', BotScheduledAction::STATUS_EXECUTING)
            ->where(function ($query) use ($staleMinutes) {
                $query->whereNull('last_attempt_at')
                    ->orWhere('last_attempt_at', '<=', now()->subMinutes($staleMinutes));
            })
            ->count();

        $legacyQueuedMarkers = BotScheduledAction::query()
            ->pending()
            ->whereNotNull('queued_at')
            ->count();

        $invalidPendingTimezones = $this->invalidPendingTimezoneCount();

        $this->newLine();
        $this->line("Triggered pending (direct scheduler execution candidates): {$triggeredPending}");
        $this->line("Triggered pending older than {$staleMinutes} minute(s): {$staleTriggeredPending}");
        $this->line("Due datetime actions untriggered beyond {$dueGraceMinutes} minute(s): {$dueUntriggeredDatetime}");
        $this->line("Executing older than {$staleMinutes} minute(s): {$staleExecuting}");
        $this->line("Pending rows with legacy queued_at markers: {$legacyQueuedMarkers}");
        $this->line("Pending datetime rows with invalid IANA timezone: {$invalidPendingTimezones}");

        if ($legacyQueuedMarkers > 0) {
            $this->warn('Legacy queued_at markers are present. Phase 4.1 direct scheduler execution ignores these markers, so they do not require a queue worker.');
        }

        if ($staleExecuting > 0) {
            $this->error('Stale executing actions require manual review. Automatic recovery is intentionally disabled to avoid duplicate exchange orders.');
        }

        if ($staleTriggeredPending > 0) {
            $this->error('Triggered actions have remained pending too long. Verify php artisan schedule:work / schedule:run and inspect exchange execution logs.');
        }

        if ($dueUntriggeredDatetime > 0) {
            $this->error('Past-due datetime actions were not triggered within the scheduler grace window.');
        }

        if ($invalidPendingTimezones > 0) {
            $this->error('Pending datetime schedules contain invalid stored IANA timezone identifiers. Cancel and recreate those schedules.');
        }

        $healthy = $staleExecuting === 0
            && $staleTriggeredPending === 0
            && $dueUntriggeredDatetime === 0
            && $invalidPendingTimezones === 0;

        if ($healthy) {
            $this->info('Scheduled Actions runtime status: PASS');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    private function invalidPendingTimezoneCount(): int
    {
        $valid = array_fill_keys(DateTimeZone::listIdentifiers(), true);
        $valid['UTC'] = true;

        return BotScheduledAction::query()
            ->pending()
            ->where('trigger_type', BotScheduledAction::TRIGGER_DATETIME)
            ->get(['user_timezone'])
            ->filter(function (BotScheduledAction $action) use ($valid) {
                $timezone = trim((string) $action->user_timezone);

                return $timezone === '' || !isset($valid[$timezone]);
            })
            ->count();
    }
}
