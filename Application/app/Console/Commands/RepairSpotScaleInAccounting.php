<?php

namespace App\Console\Commands;

use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\SpotOrderAccountingService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class RepairSpotScaleInAccounting extends Command
{
    protected $signature = 'bots:repair-spot-scale-in-accounting
        {--bot= : Limit to one bot ID}
        {--position= : Limit to one bot position ID}
        {--apply : Apply the calculated repair. Default is dry-run.}';

    protected $description = 'Dry-run or repair fee-adjusted accounting for open Spot positions with filled Scale-In executions.';

    public function __construct(
        private ExchangeManager $exchangeManager,
        private SpotOrderAccountingService $spotAccounting
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $botId = $this->positiveIntegerOption('bot');
        $positionId = $this->positiveIntegerOption('position');
        if ($botId === false || $positionId === false) {
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $query = BotPosition::query()
            ->with([
                'bot.exchangeApiKey.exchange',
                'scaleInExecutions' => fn ($query) => $query
                    ->where('status', BotScaleInExecution::STATUS_FILLED)
                    ->orderBy('id'),
            ])
            ->whereNull('price_exit')
            ->whereNull('close_source')
            ->whereHas('scaleInExecutions', fn (Builder $query) => $query
                ->where('status', BotScaleInExecution::STATUS_FILLED))
            ->whereHas('bot.exchangeApiKey.exchange', fn (Builder $query) => $query
                ->where('market_type', 'spot'));

        if ($botId) {
            $query->where('bot_id', $botId);
        }
        if ($positionId) {
            $query->whereKey($positionId);
        }

        $positions = $query->orderBy('id')->get();
        if ($positions->isEmpty()) {
            $this->info('No matching open Spot positions with filled Scale-In executions were found.');

            return self::SUCCESS;
        }

        $this->line($apply ? 'Mode: APPLY' : 'Mode: DRY-RUN (default; no database writes)');
        $this->warn('Baseline note: the first Scale-In contracts_before/entry_price_before are treated as the opening baseline; this command does not invent or reconstruct an earlier opening fill.');

        $failed = 0;
        $changed = 0;

        foreach ($positions as $position) {
            try {
                $plan = $this->buildRepairPlan($position);
            } catch (Throwable $exception) {
                $failed++;
                $this->error(sprintf(
                    'Position %d (bot %d): unable to build a safe repair plan: %s',
                    $position->id,
                    $position->bot_id,
                    $exception->getMessage()
                ));
                continue;
            }

            $this->table(
                ['Position', 'Bot', 'Metric', 'Before', 'After'],
                $this->planRows($position, $plan)
            );

            if (!$plan['changed']) {
                $this->info("Position {$position->id}: already matches fee-adjusted Scale-In accounting.");
                continue;
            }

            $changed++;

            if (!$apply) {
                continue;
            }

            try {
                $this->applyRepairPlan($position, $plan);
                $this->info("Position {$position->id}: repair applied.");
            } catch (Throwable $exception) {
                $failed++;
                $this->error("Position {$position->id}: repair was not applied: {$exception->getMessage()}");
            }
        }

        if (!$apply && $changed > 0) {
            $this->newLine();
            $this->info("Dry-run found {$changed} position(s) that would change. Re-run with --apply after reviewing the output.");
        }

        if ($failed > 0) {
            $this->warn("{$failed} position(s) could not be safely processed. No exchange mutations were attempted.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function buildRepairPlan(BotPosition $position): array
    {
        $position->loadMissing('bot.exchangeApiKey.exchange', 'scaleInExecutions');
        $bot = $position->bot;
        if (!$bot || !$bot->exchangeApiKey || !$bot->exchangeApiKey->exchange?->isSpotMarket()) {
            throw new \RuntimeException('Position is not attached to a registered Spot exchange account.');
        }

        $executions = $position->scaleInExecutions
            ->where('status', BotScaleInExecution::STATUS_FILLED)
            ->sortBy('id')
            ->values();
        if ($executions->isEmpty()) {
            throw new \RuntimeException('No filled Scale-In executions are available.');
        }

        $first = $executions->first();
        $runningQuantity = (float) $first->contracts_before;
        $runningEntry = (float) $first->entry_price_before;
        if ($runningQuantity <= 0 || $runningEntry <= 0) {
            throw new \RuntimeException('The first Scale-In does not contain a usable pre-Scale-In quantity/entry baseline.');
        }

        $adapter = $this->exchangeManager->forAccount($bot->exchangeApiKey);
        $updates = [];
        $scaleInInvestmentTotal = 0.0;

        foreach ($executions as $execution) {
            $beforeQuantity = $runningQuantity;
            $beforeEntry = $runningEntry;
            $payload = is_array($execution->response_payload) ? $execution->response_payload : [];
            $submission = is_array($payload['submission'] ?? null) ? $payload['submission'] : $payload;
            $lookup = is_array($payload['order_lookup'] ?? null) ? $payload['order_lookup'] : [];
            $fillLookup = is_array($payload['fill_lookup'] ?? null) ? $payload['fill_lookup'] : [];

            if (!$this->spotAccounting->hasAuthoritativeFeeEvidence($submission, $lookup, $fillLookup)) {
                $fillLookup = $adapter->closeOrderDetails(
                    $bot->exchangeApiKey,
                    $bot->symbol,
                    $execution->client_order_id,
                    $execution->exchange_order_id
                );
            }

            if (!$this->spotAccounting->hasAuthoritativeFeeEvidence($submission, $lookup, $fillLookup)) {
                throw new \RuntimeException(
                    "Execution {$execution->id} does not have fee-complete read-only fill evidence; leaving the position unchanged."
                );
            }

            $orderData = $this->spotAccounting->mergedOrderData($submission, $lookup, $fillLookup);
            $accounting = $this->spotAccounting->buyAccounting($bot->symbol, $orderData);
            $netQuantity = (float) ($accounting['net_base_quantity'] ?? 0);
            $quoteCost = (float) ($accounting['total_quote_cost'] ?? 0);
            $grossQuantity = (float) ($accounting['gross_filled_quantity'] ?? 0);

            if ($grossQuantity <= 0 || $netQuantity <= 0 || $quoteCost <= 0) {
                throw new \RuntimeException("Execution {$execution->id} is missing usable filled quantity or quote cost.");
            }

            $runningQuantity = $beforeQuantity + $netQuantity;
            $runningEntry = (($beforeQuantity * $beforeEntry) + $quoteCost) / $runningQuantity;
            $scaleInInvestmentTotal += $quoteCost;

            $updates[] = [
                'id' => $execution->id,
                'execution_key' => $execution->execution_key,
                'contracts_before' => $beforeQuantity,
                'entry_price_before' => $beforeEntry,
                'gross_filled_quantity' => $grossQuantity,
                'fill_price' => (float) ($accounting['average_fill_price'] ?? $execution->fill_price),
                'contracts_after' => $runningQuantity,
                'entry_price_after' => $runningEntry,
                'applied_amount' => $quoteCost,
                'spot_accounting' => $accounting,
            ];
        }

        $marketPrice = null;
        try {
            $marketPrice = (float) $adapter->latestPrice($bot->symbol, $bot->is_live ? 'live' : 'testnet');
            if ($marketPrice <= 0) {
                $marketPrice = null;
            }
        } catch (Throwable) {
            $marketPrice = null;
        }

        $beforeQuantity = (float) $position->contracts;
        $beforeEntry = (float) $position->price_entry;
        $beforeCost = $beforeQuantity * $beforeEntry;
        $afterCost = $runningQuantity * $runningEntry;
        $beforePnl = $marketPrice !== null ? ($marketPrice - $beforeEntry) * $beforeQuantity : null;
        $afterPnl = $marketPrice !== null ? ($marketPrice - $runningEntry) * $runningQuantity : null;
        $changed = abs($beforeQuantity - $runningQuantity) > 0.000000000001
            || abs($beforeEntry - $runningEntry) > 0.00000001;

        return [
            'expected_position_updated_at' => optional($position->updated_at)->format('Y-m-d H:i:s.u'),
            'execution_ids' => $updates ? array_column($updates, 'id') : [],
            'before_quantity' => $beforeQuantity,
            'before_entry' => $beforeEntry,
            'before_cost_basis' => $beforeCost,
            'before_unrealized_pnl' => $beforePnl,
            'after_quantity' => $runningQuantity,
            'after_entry' => $runningEntry,
            'after_cost_basis' => $afterCost,
            'after_unrealized_pnl' => $afterPnl,
            'market_price' => $marketPrice,
            'scale_in_investment_total' => $scaleInInvestmentTotal,
            'updates' => $updates,
            'changed' => $changed,
        ];
    }

    private function applyRepairPlan(BotPosition $position, array $plan): void
    {
        DB::transaction(function () use ($position, $plan): void {
            $lockedPosition = BotPosition::query()->lockForUpdate()->findOrFail($position->id);
            if ($lockedPosition->price_exit !== null || $lockedPosition->close_source !== null) {
                throw new \RuntimeException('Position is no longer open.');
            }

            if (abs((float) $lockedPosition->contracts - (float) $plan['before_quantity']) > 0.000000000001
                || abs((float) $lockedPosition->price_entry - (float) $plan['before_entry']) > 0.00000001
            ) {
                throw new \RuntimeException('Position changed after the dry-run plan was calculated; retry from a fresh dry-run.');
            }

            $lockedExecutions = BotScaleInExecution::query()
                ->where('bot_position_id', $lockedPosition->id)
                ->where('status', BotScaleInExecution::STATUS_FILLED)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($lockedExecutions->pluck('id')->all() !== $plan['execution_ids']) {
                throw new \RuntimeException('Scale-In execution history changed while preparing the repair.');
            }

            $openingData = is_array($lockedPosition->opening_data) ? $lockedPosition->opening_data : [];
            $scaleIns = isset($openingData['scale_ins']) && is_array($openingData['scale_ins'])
                ? array_values($openingData['scale_ins'])
                : [];
            $rowsByKey = [];
            foreach ($scaleIns as $index => $row) {
                if (is_array($row) && isset($row['execution_key'])) {
                    $rowsByKey[(string) $row['execution_key']] = $index;
                }
            }

            foreach ($plan['updates'] as $update) {
                $execution = $lockedExecutions->firstWhere('id', $update['id']);
                if (!$execution) {
                    throw new \RuntimeException("Execution {$update['id']} disappeared during repair.");
                }

                $request = is_array($execution->request_payload) ? $execution->request_payload : [];
                $request['applied_amount'] = round((float) $update['applied_amount'], 8);
                $request['applied_margin'] = round((float) $update['applied_amount'], 8);
                $request['spot_accounting'] = $update['spot_accounting'];

                $execution->forceFill([
                    'contracts_before' => $update['contracts_before'],
                    'entry_price_before' => $update['entry_price_before'],
                    'filled_quantity' => $update['gross_filled_quantity'],
                    'fill_price' => $update['fill_price'],
                    'contracts_after' => $update['contracts_after'],
                    'entry_price_after' => $update['entry_price_after'],
                    'request_payload' => $request,
                ])->save();

                $accounting = $update['spot_accounting'];
                $replacement = [
                    'execution_key' => $update['execution_key'],
                    'amount' => round((float) $update['applied_amount'], 8),
                    'margin' => round((float) $update['applied_amount'], 8),
                    'contracts_added' => round((float) ($accounting['net_base_quantity'] ?? 0), 8),
                    'gross_filled_quantity' => round((float) $update['gross_filled_quantity'], 8),
                    'base_fee' => round((float) ($accounting['base_fee'] ?? 0), 12),
                    'quote_fee' => round((float) ($accounting['quote_fee'] ?? 0), 8),
                    'net_base_quantity' => round((float) ($accounting['net_base_quantity'] ?? 0), 12),
                    'fees' => $accounting['fees'] ?? [],
                    'fill_price' => round((float) $update['fill_price'], 8),
                    'position_contracts_after' => round((float) $update['contracts_after'], 8),
                    'position_entry_after' => round((float) $update['entry_price_after'], 8),
                ];

                if (array_key_exists($update['execution_key'], $rowsByKey)) {
                    $index = $rowsByKey[$update['execution_key']];
                    $scaleIns[$index] = array_merge($scaleIns[$index], $replacement);
                } else {
                    $scaleIns[] = array_merge([
                        'number' => count($scaleIns) + 1,
                        'created_at' => optional($execution->filled_at ?: $execution->created_at)->toIso8601String(),
                    ], $replacement);
                    $rowsByKey[$update['execution_key']] = array_key_last($scaleIns);
                }
            }

            $openingData['scale_ins'] = $scaleIns;
            $openingData['scale_in_investment_total'] = round((float) $plan['scale_in_investment_total'], 8);
            $openingData['scale_in_amount_total'] = round((float) $plan['scale_in_investment_total'], 8);

            $lockedPosition->forceFill([
                'contracts' => $plan['after_quantity'],
                'price_entry' => $plan['after_entry'],
                'opening_data' => $openingData,
            ])->save();
        });
    }

    private function planRows(BotPosition $position, array $plan): array
    {
        $format = static fn ($value, int $precision = 8): string => $value === null
            ? 'n/a'
            : number_format((float) $value, $precision, '.', '');

        return [
            [$position->id, $position->bot_id, 'Contracts', $format($plan['before_quantity'], 12), $format($plan['after_quantity'], 12)],
            [$position->id, $position->bot_id, 'Cost basis', $format($plan['before_cost_basis']), $format($plan['after_cost_basis'])],
            [$position->id, $position->bot_id, 'Weighted entry', $format($plan['before_entry']), $format($plan['after_entry'])],
            [$position->id, $position->bot_id, 'Unrealized P&L', $format($plan['before_unrealized_pnl']), $format($plan['after_unrealized_pnl'])],
            [$position->id, $position->bot_id, 'Market price used', $format($plan['market_price']), $format($plan['market_price'])],
        ];
    }

    private function positiveIntegerOption(string $name): int|false|null
    {
        $value = $this->option($name);
        if ($value === null || $value === '') {
            return null;
        }

        if (!ctype_digit((string) $value) || (int) $value <= 0) {
            $this->error("--{$name} must be a positive integer.");

            return false;
        }

        return (int) $value;
    }
}
