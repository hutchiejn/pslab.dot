<?php

namespace App\Console\Commands;

use App\Services\TradingBots\BotScheduledCloseRecoveryService;
use Illuminate\Console\Command;
use Throwable;

class RecoverScheduledClose extends Command
{
    protected $signature = 'bots:recover-scheduled-close
        {schedule_id : Original failed scheduled action ID}
        {order_execution_id : Original submitted CLOSE execution ID}
        {--apply : Apply audited recovery after exchange verification}
        {--allow-live : Explicitly authorize repair of LIVE account accounting}';

    protected $description = 'Verify and recover a filled original scheduled CLOSE, never submitting a new order.';

    public function handle(BotScheduledCloseRecoveryService $service): int
    {
        try {
            $schedule = filter_var($this->argument('schedule_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $execution = filter_var($this->argument('order_execution_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$schedule || !$execution) {
                $this->error('Schedule and order execution IDs must be positive integers.');
                return self::FAILURE;
            }
            $preview = $service->recover((int) $schedule, (int) $execution);
            $this->line(json_encode($preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if (!$this->option('apply')) {
                $this->info('READ ONLY: use --apply only after reviewing the exchange proof and backing up your database.');
                return self::SUCCESS;
            }
            if ($preview['environment'] === 'LIVE' && !$this->option('allow-live')) {
                $this->error('LIVE recovery needs the explicit --allow-live flag. Nothing changed.');
                return self::FAILURE;
            }
            $result = $service->recover((int) $schedule, (int) $execution, true);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->info('Original submitted CLOSE recovered. No new CLOSE order was sent.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Recovery stopped safely: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
