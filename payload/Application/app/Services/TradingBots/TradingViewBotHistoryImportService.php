<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotImportedTrade;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\ExcelFileParserService;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\MissingColumnsException;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class TradingViewBotHistoryImportService
{
    public function __construct(
        private ExcelFileParserService $parser,
        private PerformanceMetricsCalculatorService $performanceCalculator,
        private PublicBotSyntheticCopierService $syntheticCopiers
    ) {
    }

    public function import(Bot $bot, UploadedFile $file, ?int $adminId = null): array
    {
        $filePath = $file->getRealPath() ?: $file->getPathname();

        if (!$filePath || !is_file($filePath)) {
            throw $this->validationError('The uploaded TradingView workbook could not be read.');
        }

        try {
            $collection = $this->parser->parse($file);
        } catch (InvalidFileFormatException|MissingColumnsException $e) {
            throw $this->validationError($e->getMessage());
        }

        $trades = $this->normalizeTrades(
            $this->performanceCalculator->recalculateTradeBreakdown(
                $collection->getTradeBreakdown(),
                $this->initialAnalysisConfig($bot)
            )
        );

        if (empty($trades)) {
            throw $this->validationError(
                'No complete TradingView Entry/Exit trade pairs were found in the "List of trades" sheet.'
            );
        }

        $sourceSymbol = $this->extractSourceSymbol($filePath);
        $this->assertSymbolMatchesBot($bot, $sourceSymbol);
        $trades = $this->excludeLiveTimelineOverlap($bot, $trades);

        $sourceFileHash = hash_file('sha256', $filePath);

        if (!is_string($sourceFileHash) || strlen($sourceFileHash) !== 64) {
            throw $this->validationError('Unable to fingerprint the uploaded TradingView workbook.');
        }

        $sourceFileName = basename((string) $file->getClientOriginalName());
        $now = now();

        DB::transaction(function () use (
            $bot,
            $trades,
            $sourceFileHash,
            $sourceFileName,
            $sourceSymbol,
            $adminId,
            $now
        ): void {
            $bot->importedTrades()
                ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
                ->delete();

            $rows = array_map(function (array $trade) use (
                $bot,
                $sourceFileHash,
                $sourceFileName,
                $sourceSymbol,
                $adminId,
                $now
            ): array {
                return array_merge($trade, [
                    'bot_id' => $bot->id,
                    'source' => BotImportedTrade::SOURCE_TRADINGVIEW,
                    'source_file_name' => $sourceFileName,
                    'source_file_hash' => $sourceFileHash,
                    'source_symbol' => $sourceSymbol,
                    'imported_by_admin_id' => $adminId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }, $trades);

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('bot_imported_trades')->insert($chunk);
            }

            $this->syntheticCopiers->synchronizeWithImportedTrades($bot);
        });

        return $this->summary($bot);
    }

    public function clear(Bot $bot): int
    {
        return DB::transaction(function () use ($bot): int {
            $deleted = $bot->importedTrades()
                ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
                ->delete();

            $this->syntheticCopiers->clearForBot($bot);

            return $deleted;
        });
    }

    public function summary(Bot $bot): array
    {
        $query = $bot->importedTrades()
            ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW);

        $count = (clone $query)->count();

        if ($count === 0) {
            return [
                'count' => 0,
                'first_exit_at' => null,
                'last_exit_at' => null,
                'source_file_name' => null,
                'source_file_hash' => null,
                'source_symbol' => null,
                'imported_at' => null,
            ];
        }

        $first = (clone $query)->oldest('exit_at')->oldest('id')->first();
        $last = (clone $query)->latest('exit_at')->latest('id')->first();

        return [
            'count' => $count,
            'first_exit_at' => $first?->exit_at,
            'last_exit_at' => $last?->exit_at,
            'source_file_name' => $last?->source_file_name,
            'source_file_hash' => $last?->source_file_hash,
            'source_symbol' => $last?->source_symbol,
            'imported_at' => $last?->created_at,
        ];
    }

    /**
     * Admin-only verification snapshot for the imported TradingView segment.
     *
     * This intentionally excludes real PineScriptLab bot positions so an
     * administrator can verify exactly what the uploaded workbook contributed.
     *
     * @return array<string, mixed>
     */
    public function performanceSnapshot(Bot $bot, int $previewLimit = 100): array
    {
        $trades = $bot->importedTrades()
            ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
            ->oldest('exit_at')
            ->oldest('id')
            ->get();

        $totalTrades = $trades->count();

        if ($totalTrades === 0) {
            return [
                'has_data' => false,
                'total_trades' => 0,
                'wins' => 0,
                'losses' => 0,
                'breakeven' => 0,
                'win_rate' => 0.0,
                'total_pnl_usdt' => 0.0,
                'average_trade_pnl_usdt' => 0.0,
                'profit_factor' => null,
                'profit_factor_infinite' => false,
                'max_drawdown_usdt' => 0.0,
                'max_drawdown_percent' => null,
                'average_trade_duration_days' => null,
                'highest_holding_duration_days' => null,
                'best_trade_usdt' => null,
                'worst_trade_usdt' => null,
                'preview_trades' => [],
                'preview_count' => 0,
                'preview_limit' => max(1, $previewLimit),
            ];
        }

        $wins = 0;
        $losses = 0;
        $grossProfit = 0.0;
        $grossLoss = 0.0;
        $totalPnl = 0.0;
        $runningPnl = 0.0;
        $highWaterMark = 0.0;
        $maxDrawdown = 0.0;
        $durationSeconds = 0.0;
        $durationSamples = 0;
        $highestHoldingSeconds = 0.0;
        $bestTrade = null;
        $worstTrade = null;

        foreach ($trades as $trade) {
            $pnl = (float) $trade->net_pnl_usdt;

            $totalPnl += $pnl;
            $runningPnl += $pnl;

            if ($pnl > 0) {
                $wins++;
                $grossProfit += $pnl;
            } elseif ($pnl < 0) {
                $losses++;
                $grossLoss += abs($pnl);
            }

            $highWaterMark = max($highWaterMark, $runningPnl);
            $drawdown = $runningPnl - $highWaterMark;
            $maxDrawdown = min($maxDrawdown, $drawdown);

            $bestTrade = is_null($bestTrade)
                ? $pnl
                : max($bestTrade, $pnl);
            $worstTrade = is_null($worstTrade)
                ? $pnl
                : min($worstTrade, $pnl);

            if ($trade->entry_at && $trade->exit_at) {
                $seconds = max(
                    0.0,
                    (float) (int) $trade->entry_at->diffInSeconds($trade->exit_at, true)
                );

                $durationSeconds += $seconds;
                $durationSamples++;
                $highestHoldingSeconds = max($highestHoldingSeconds, $seconds);
            }
        }

        $previewLimit = max(1, min(500, $previewLimit));
        $orderSize = (float) $bot->order_size;
        $maxDrawdownMagnitude = abs($maxDrawdown);

        $previewTrades = $trades
            ->reverse()
            ->take($previewLimit)
            ->values()
            ->map(function (BotImportedTrade $trade): array {
                return [
                    'source_trade_number' => (string) $trade->source_trade_number,
                    'direction' => strtolower((string) $trade->direction),
                    'entry_at' => $trade->entry_at,
                    'exit_at' => $trade->exit_at,
                    'entry_signal' => $trade->entry_signal,
                    'exit_signal' => $trade->exit_signal,
                    'entry_price' => (float) $trade->entry_price,
                    'exit_price' => (float) $trade->exit_price,
                    'net_pnl_usdt' => (float) $trade->net_pnl_usdt,
                    'net_pnl_percent' => is_null($trade->net_pnl_percent)
                        ? null
                        : (float) $trade->net_pnl_percent,
                ];
            })
            ->all();

        return [
            'has_data' => true,
            'total_trades' => $totalTrades,
            'wins' => $wins,
            'losses' => $losses,
            'breakeven' => max(0, $totalTrades - $wins - $losses),
            'win_rate' => $totalTrades > 0
                ? ($wins / $totalTrades) * 100
                : 0.0,
            'total_pnl_usdt' => $totalPnl,
            'average_trade_pnl_usdt' => $totalTrades > 0
                ? $totalPnl / $totalTrades
                : 0.0,
            'profit_factor' => $grossLoss > 0
                ? $grossProfit / $grossLoss
                : null,
            'profit_factor_infinite' => $grossLoss <= 0 && $grossProfit > 0,
            'max_drawdown_usdt' => $maxDrawdownMagnitude,
            'max_drawdown_percent' => $orderSize > 0
                ? ($maxDrawdownMagnitude / $orderSize) * 100
                : null,
            'average_trade_duration_days' => $durationSamples > 0
                ? ($durationSeconds / $durationSamples) / 86400
                : null,
            'highest_holding_duration_days' => $durationSamples > 0
                ? $highestHoldingSeconds / 86400
                : null,
            'best_trade_usdt' => $bestTrade,
            'worst_trade_usdt' => $worstTrade,
            'preview_trades' => $previewTrades,
            'preview_count' => count($previewTrades),
            'preview_limit' => $previewLimit,
        ];
    }
    private function normalizeTrades(array $tradeBreakdown): array
    {
        $normalized = [];
        $seenTradeNumbers = [];

        foreach ($tradeBreakdown as $trade) {
            $tradeNumber = trim((string) ($trade['trade_number'] ?? ''));

            if ($tradeNumber === '') {
                throw $this->validationError('A TradingView trade is missing its Trade # value.');
            }

            if (isset($seenTradeNumbers[$tradeNumber])) {
                throw $this->validationError("TradingView Trade #{$tradeNumber} appears more than once.");
            }

            $seenTradeNumbers[$tradeNumber] = true;

            $direction = ucfirst(strtolower(trim((string) ($trade['direction'] ?? ''))));

            if (!in_array($direction, ['Long', 'Short'], true)) {
                throw $this->validationError(
                    "TradingView Trade #{$tradeNumber} does not contain a recognizable Long/Short direction."
                );
            }

            $entryAt = $this->requiredDate(
                $trade['entry']['date'] ?? null,
                "Trade #{$tradeNumber} entry date"
            );
            $exitAt = $this->requiredDate(
                $trade['exit']['date'] ?? null,
                "Trade #{$tradeNumber} exit date"
            );

            if ($exitAt->lt($entryAt)) {
                throw $this->validationError(
                    "TradingView Trade #{$tradeNumber} exits before its entry date."
                );
            }

            $normalized[] = [
                'source_trade_number' => $tradeNumber,
                'direction' => strtolower($direction),
                'entry_at' => $entryAt->toDateTimeString(),
                'exit_at' => $exitAt->toDateTimeString(),
                'entry_signal' => $this->nullableString($trade['entry']['signal'] ?? null),
                'exit_signal' => $this->nullableString($trade['exit']['signal'] ?? null),
                'entry_price' => $this->requiredNumber(
                    $trade['entry']['price'] ?? null,
                    "Trade #{$tradeNumber} entry price"
                ),
                'exit_price' => $this->requiredNumber(
                    $trade['exit']['price'] ?? null,
                    "Trade #{$tradeNumber} exit price"
                ),
                'position_size_qty' => $this->nullableNumber($trade['position_size_qty'] ?? null),
                'position_size_value' => $this->nullableNumber($trade['position_size_value'] ?? null),
                'net_pnl_usdt' => $this->requiredNumber(
                    $trade['net_pnl_usdt'] ?? null,
                    "Trade #{$tradeNumber} Net P&L USDT"
                ),
                'net_pnl_percent' => $this->nullableNumber($trade['net_pnl_percent'] ?? null),
            ];
        }

        usort($normalized, function (array $left, array $right): int {
            $exitComparison = strcmp($left['exit_at'], $right['exit_at']);

            if ($exitComparison !== 0) {
                return $exitComparison;
            }

            return strnatcasecmp(
                (string) $left['source_trade_number'],
                (string) $right['source_trade_number']
            );
        });

        return $normalized;
    }

    private function excludeLiveTimelineOverlap(Bot $bot, array $trades): array
    {
        $firstRealPositionAt = $bot->positions()
            ->oldest('created_at')
            ->oldest('id')
            ->value('created_at');

        if (!$firstRealPositionAt) {
            return $trades;
        }

        $cutoff = Carbon::parse((string) $firstRealPositionAt);

        return array_values(array_filter(
            $trades,
            static function (array $trade) use ($cutoff): bool {
                return Carbon::parse((string) $trade['entry_at'])->lt($cutoff)
                    && Carbon::parse((string) $trade['exit_at'])->lt($cutoff);
            }
        ));
    }

    private function initialAnalysisConfig(Bot $bot): AnalysisConfig
    {
        $initialLeverage = $bot->leverageHistories()
            ->oldest('created_at')
            ->oldest('id')
            ->value('leverage');

        $leverage = max(1, (int) ($initialLeverage ?? $bot->leverage));

        $initialMargin = $bot->initialMarginHistories()
            ->oldest('created_at')
            ->oldest('id')
            ->value('amount');

        if ($initialMargin === null) {
            $initialPositionSize = $bot->orderSizeHistories()
                ->oldest('created_at')
                ->oldest('id')
                ->value('amount');

            $positionSize = (float) ($initialPositionSize ?? $bot->order_size);
            $initialMargin = $positionSize / $leverage;
        }

        return new AnalysisConfig(
            orderSize: (float) $initialMargin,
            leverage: (float) $leverage
        );
    }

    private function assertSymbolMatchesBot(Bot $bot, ?string $sourceSymbol): void
    {
        if (!$sourceSymbol) {
            return;
        }

        $workbookSymbol = $this->normalizeSymbol($sourceSymbol);
        $botSymbol = $this->normalizeSymbol((string) $bot->symbol);

        if ($workbookSymbol !== '' && $botSymbol !== '' && $workbookSymbol !== $botSymbol) {
            throw $this->validationError(
                "TradingView workbook symbol {$sourceSymbol} does not match bot symbol {$bot->symbol}."
            );
        }
    }

    private function normalizeSymbol(string $value): string
    {
        $normalized = strtoupper(trim($value));

        if (str_contains($normalized, ':')) {
            $normalized = substr($normalized, strrpos($normalized, ':') + 1);
        }

        $normalized = preg_replace('/\.P$/', '', $normalized) ?? $normalized;

        return preg_replace('/[^A-Z0-9]/', '', $normalized) ?? '';
    }

    private function extractSourceSymbol(string $filePath): ?string
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getSheetByName('Properties');

            if (!$sheet) {
                $spreadsheet->disconnectWorksheets();

                return null;
            }

            $highestRow = min(100, $sheet->getHighestRow());

            for ($row = 1; $row <= $highestRow; $row++) {
                $key = strtolower(trim((string) $sheet->getCell('A' . $row)->getValue()));

                if ($key !== 'symbol') {
                    continue;
                }

                $value = trim((string) $sheet->getCell('B' . $row)->getValue());
                $spreadsheet->disconnectWorksheets();

                return $value !== '' ? $value : null;
            }

            $spreadsheet->disconnectWorksheets();

            return null;
        } catch (Throwable) {
            // The core parser already validates the workbook. Properties is optional metadata.
            return null;
        }
    }

    private function requiredDate(mixed $value, string $label): Carbon
    {
        if (!$value) {
            throw $this->validationError("{$label} is missing.");
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            throw $this->validationError("{$label} is invalid.");
        }
    }

    private function requiredNumber(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            throw $this->validationError("{$label} is missing or invalid.");
        }

        return (float) $value;
    }

    private function nullableNumber(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? mb_substr($value, 0, 160) : null;
    }

    private function validationError(string $message): ValidationException
    {
        return ValidationException::withMessages([
            'tradingview_history' => $message,
        ]);
    }
}
