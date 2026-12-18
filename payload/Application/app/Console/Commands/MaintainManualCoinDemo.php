<?php

namespace App\Console\Commands;

use App\Models\BotManualCoinDemoExecution;
use App\Services\TradingBots\BotManualCoinCopyExecutionService;
use App\Services\TradingBots\BotManualCoinProtectionService;
use App\Services\TradingBots\BotSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MaintainManualCoinDemo extends Command
{
    protected $signature = 'bots:maintain-manual-coin-demo';
    protected $description = 'Maintain already owner-authorized DEMO protection and settled-parent copy deliveries';

    public function handle(BotManualCoinProtectionService $protection, BotManualCoinCopyExecutionService $copies): int
    {
        $settings = app(BotSettingsService::class);
        if (!is_callable([$settings, 'manualCoinDemoSettings'])) {
            $this->error('Manual coin DEMO policy is unavailable. Maintenance did not run.');

            return self::FAILURE;
        }

        $policy = $settings->manualCoinDemoSettings();
        if ($policy['demo_enabled'] !== true || $policy['background_enabled'] !== true) {
            $this->line('Manual coin DEMO background execution is disabled.');
            return self::SUCCESS;
        }
        if (!Schema::hasTable('bot_manual_coin_copy_deliveries') || !Schema::hasTable('bot_manual_coin_protection_configs')) {
            $this->error('Manual coin lifecycle migrations are incomplete.');
            return self::FAILURE;
        }
        $failed = 0;
        $configs = DB::table('bot_manual_coin_protection_configs')->whereNotIn('status', ['closed', 'disabled'])
            ->orderBy('updated_at')->orderBy('id')->limit(100)->get(['id', 'position_id', 'operator_id']);
        foreach ($configs as $config) {
            try { $protection->sync((int) $config->position_id, (int) $config->operator_id); }
            catch (\Throwable) {
                $failed++;
                DB::table('bot_manual_coin_protection_configs')->where('id', $config->id)->update(['status' => 'evidence_pending', 'updated_at' => now()]);
            }
        }
        // Repair the crash gap between parent accounting commit and outbox insertion.
        // Only pre-existing owner grants for that exact coin qualify; no historical replay on opt-in.
        $parents = DB::table('bot_manual_coin_demo_executions as executions')
            ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.id', '=', 'executions.attempt_id')
            ->join('bot_manual_coin_trade_intents as intents', 'intents.id', '=', 'attempts.manual_coin_trade_intent_id')
            ->join('bots', 'bots.id', '=', 'intents.bot_id')
            ->join('bot_copiers as copiers', 'copiers.parent_bot_id', '=', 'bots.id')
            ->join('bot_manual_coin_copy_grants as grants', 'grants.copier_id', '=', 'copiers.id')
            ->join('bot_manual_coin_targets as targets', 'targets.id', '=', 'grants.allocation_id')
            ->leftJoin('bot_manual_coin_copy_deliveries as deliveries', function ($join) {
                $join->on('deliveries.parent_execution_id', '=', 'executions.id')->on('deliveries.copier_id', '=', 'copiers.id');
            })->whereNull('deliveries.id')->where('bots.is_child_bot', false)->where('executions.status', 'settled')
            ->where('grants.enabled', true)->whereColumn('targets.symbol', 'intents.symbol')
            ->whereColumn('grants.created_at', '<=', 'executions.submitted_at')->whereNotNull('executions.position_id')
            ->where('executions.accounted_quantity', '!=', '0.00000000')->orderBy('executions.id')->distinct()->limit(100)->pluck('executions.id');
        foreach ($parents as $id) {
            try { $copies->collect(BotManualCoinDemoExecution::query()->findOrFail($id)); }
            catch (\Throwable) { $failed++; }
        }
        $deliveries = DB::table('bot_manual_coin_copy_deliveries')->whereNotIn('status', ['settled', 'no_fill', 'canceled'])
            ->orderBy('updated_at')->orderBy('id')->limit(100)->pluck('id');
        foreach ($deliveries as $id) {
            if (($copies->process((int) $id)['status'] ?? null) === 'blocked') { $failed++; }
        }
        $this->line('DEMO maintenance: ' . $configs->count() . ' protection configs, ' . $deliveries->count() . ' deliveries, ' . $failed . ' pending/blocked.');
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
