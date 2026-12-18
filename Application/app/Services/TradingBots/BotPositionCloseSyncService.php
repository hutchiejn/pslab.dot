<?php

namespace App\Services\TradingBots;

use App\Events\BotActivityCreated;
use App\Events\BotPositionCloseFinalized;
use App\Models\Bot;
use App\Models\BotCumulativePnl;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Support\Facades\DB;
use Throwable;

class BotPositionCloseSyncService
{
    private SpotOrderAccountingService $spotAccounting;

    public function __construct(
        private ExchangeManager $exchangeManager,
        private ?BotSensitiveDataRedactor $redactor = null,
        ?SpotOrderAccountingService $spotAccounting = null
    ) {
        $this->redactor = $this->redactor ?? new BotSensitiveDataRedactor();
        $this->spotAccounting = $spotAccounting ?? app(SpotOrderAccountingService::class);
    }

    /**
     * A durable execution is supplied only by the authenticated isolated SL/TP
     * continuation. Ordinary close synchronization retains its legacy behavior.
     */
    public function sync(
        BotPosition $position,
        bool $forceFallback = false,
        ?BotOrderExecution $isolatedExecution = null
    ): string
    {
        if ($position->isManualCoinPosition()) {
            return 'skipped';
        }

        $position->loadMissing(
            'bot.exchangeApiKey.exchange',
            'bot.symbolRecord.exchange',
            'executionTarget.exchangeApiKey.exchange'
        );

        $bot = $position->executionTarget && $position->bot
            ? $position->bot->forExecutionTarget($position->executionTarget)
            : $position->bot;

        if (!$bot || !$this->canFinalizeClose($position)) {
            return 'skipped';
        }

        // A shared/default-queue sync must not bypass an isolated close's
        // authenticated continuation by invoking the legacy fallback path.
        if ($isolatedExecution === null
            && $position->close_source === BotPosition::CLOSE_SOURCE_BOT_SIGNAL
            && BotOrderExecution::query()
                ->where('bot_position_id', $position->getKey())
                ->whereNotNull('request_payload->sl_tp_execution_isolation_binding')
                ->exists()
        ) {
            return 'pending';
        }

        $summary = $isolatedExecution !== null
            ? $this->resolveIsolatedCloseSummary($bot, $position, $isolatedExecution)
            : $this->resolveCloseSummary($bot, $position);

        // Validate every summary, including the stored-response early return.
        if (($summary['status'] ?? null) === 'success'
            && !$this->hasClosePrice((array) ($summary['data'] ?? []))) {
            $summary = [
                'status' => 'retry',
                'message' => 'Close details did not include a valid exit price.',
            ];
        }

        // An isolated SL/TP close must never compound estimated pre-close PnL,
        // even when an ordinary caller explicitly requests fallback.
        $forceFallback = $isolatedExecution === null && ($forceFallback || (
            ($summary['status'] ?? null) === 'retry'
            && (
                data_get($position->closing_data, 'local_close_estimate.price_exit') !== null
                || data_get($position->closing_data, 'local_close_estimate.net_pnl') !== null
            )
        ));
        // For a durable scheduled CLOSE, never fabricate final realized PnL
        // from an estimate while the exact submitted exchange order exists.
        if ($position->close_source === BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION
            && BotOrderExecution::query()->where('bot_position_id', $position->getKey())
                ->where('source', BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION)
                ->whereNotNull('submitted_at')->exists()) {
            $forceFallback = false;
        }

        if ($summary['status'] === 'pending' && !$forceFallback) {
            $position->forceFill([
                'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
                'close_sync_error' => $summary['message'],
            ])->save();

            return 'pending';
        }

        if ($summary['status'] === 'retry' && !$forceFallback) {
            $message = $summary['message'] ?? 'Unable to query the finalized exchange close details.';

            $position->forceFill([
                'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
                'close_sync_error' => $message,
            ])->save();
            $this->recordProfitSyncFailureHistory($bot, $position, $message);

            return 'retry';
        }

        if (($summary['status'] !== 'success' || !is_array($summary['data'] ?? null)) && !$forceFallback) {
            $message = $summary['message'] ?? 'Unable to finalize close from exchange data.';

            $position->forceFill([
                'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
                'close_sync_error' => $message,
            ])->save();
            $this->recordProfitSyncFailureHistory($bot, $position, $message);

            return 'failed';
        }

        if (($summary['status'] !== 'success' || !is_array($summary['data'] ?? null)) && $forceFallback) {
            $fallbackData = $this->buildFallbackCloseData($bot, $position);

            if ($fallbackData === null || !$this->hasClosePrice($fallbackData)) {
                $message = $summary['message'] ?? 'Unable to finalize close from exchange data.';
                $position->forceFill([
                    'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
                    'close_sync_error' => $message,
                ])->save();
                $this->recordProfitSyncFailureHistory($bot, $position, $message);

                return 'failed';
            }

            $fallbackData['fallback_applied'] = true;
            $fallbackData['fallback_reason'] = $summary['message'] ?? 'Exchange trade details stayed unavailable after retry window.';

            $data = $this->normalizeFundingForPositionWindow($position, $fallbackData);
            $data = $this->enrichSpotCloseAccounting($position, $data);
            $priceExit = $this->toNullableFloat($data['price_exit'] ?? null);
            $grossPnl = $this->resolveGrossPnl($position, $priceExit, $data);
            $closedPnl = $this->resolveClosedPnl($data, $grossPnl);
            $netPnl = $this->resolveNetPnl($position, $data, $grossPnl);

            $finalized = $this->finalizePositionClose(
                $bot,
                $position,
                $data,
                $priceExit,
                $grossPnl,
                $closedPnl,
                $netPnl
            );

            return $finalized ? 'synced_fallback' : 'skipped';
        }

        $data = $this->normalizeFundingForPositionWindow($position, $summary['data']);
        $data = $this->enrichSpotCloseAccounting($position, $data);
        $priceExit = $this->toNullableFloat($data['price_exit'] ?? null);
        $grossPnl = $this->resolveGrossPnl($position, $priceExit, $data);
        $closedPnl = $this->resolveClosedPnl($data, $grossPnl);
        $netPnl = $this->resolveNetPnl($position, $data, $grossPnl);

        $finalized = $this->finalizePositionClose(
            $bot,
            $position,
            $data,
            $priceExit,
            $grossPnl,
            $closedPnl,
            $netPnl,
            $isolatedExecution
        );

        return $finalized ? 'synced' : 'skipped';
    }

    /**
     * Preview the position-scoped accounting derived from the same exchange
     * response and filtering logic used by sync(). This is read-only and is
     * intentionally used by historical scheduled CLOSE recovery: exchange
     * adapters may return account-wide funding/open-fee rows from a wider
     * history window, whereas finalized position PnL is limited to the actual
     * lifetime of this position.
     *
     * Identity and full-fill validation MUST be performed by BotCloseFillProof
     * before calling this method. Never accept a raw exchange PnL figure in
     * place of the position-scoped net figure without this derivation.
     *
     * @param array<string, mixed> $exchangeData Verified closeOrderDetails data.
     * @return array<string, float>|null
     */
    public function previewPositionScopedCloseAccounting(BotPosition $position, array $exchangeData): ?array
    {
        if (!$this->hasClosePrice($exchangeData)
            || !is_numeric($exchangeData['net_pnl'] ?? null)
            || !is_finite((float) $exchangeData['net_pnl'])) {
            return null;
        }

        $data = $this->normalizeFundingForPositionWindow($position, $exchangeData);
        $data = $this->enrichSpotCloseAccounting($position, $data);
        $price = $this->toNullableFloat($data['price_exit'] ?? null);
        if ($price === null || $price <= 0 || !is_finite($price)) {
            return null;
        }
        $gross = $this->resolveGrossPnl($position, $price, $data);
        $net = $this->resolveNetPnl($position, $data, $gross);
        if (!is_finite($net)) {
            return null;
        }

        return [
            'price_exit' => round($price, 8),
            'exchange_window_net_pnl' => round((float) $exchangeData['net_pnl'], 8),
            'position_net_pnl' => round($net, 8),
        ];
    }

    protected function finalizePositionClose(
        Bot $bot,
        BotPosition $position,
        array $data,
        ?float $priceExit,
        ?float $grossPnl,
        ?float $closedPnl,
        float $netPnl,
        ?BotOrderExecution $isolatedExecution = null
    ): bool {
        if (!$this->hasClosePrice(['price_exit' => $priceExit])) {
            return false;
        }

        $finalized = DB::transaction(function () use (
            $bot,
            $position,
            $data,
            $priceExit,
            $grossPnl,
            $closedPnl,
            $netPnl,
            $isolatedExecution
        ) {
            $lockedPosition = BotPosition::query()->lockForUpdate()->find($position->id);

            if (!$lockedPosition || !$this->canFinalizeClose($lockedPosition)) {
                return false;
            }

            if ($isolatedExecution !== null) {
                $lockedExecution = BotOrderExecution::query()
                    ->lockForUpdate()->find($isolatedExecution->getKey());
                if (!$lockedExecution
                    || !$this->matchesIsolatedCloseIdentity($lockedPosition, $lockedExecution)
                    || !$this->hasVerifiedIsolatedFill($data, $lockedPosition, $lockedExecution)
                ) {
                    return false;
                }
            }

            $lockedBot = Bot::query()->lockForUpdate()->find($bot->id);

            if (!$lockedBot) {
                return false;
            }

            $lockedPosition->forceFill([
                'price_exit' => $priceExit,
                'pnl' => $netPnl,
                'gross_pnl' => $grossPnl,
                'closed_pnl' => $closedPnl,
                'closing_data' => $this->mergedClosingData($lockedPosition, $data),
                'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
                'close_exchange_order_id' => $data['exchange_order_id'] ?? $lockedPosition->close_exchange_order_id,
                'close_client_order_id' => $data['client_order_id'] ?? $lockedPosition->close_client_order_id,
                'close_synced_at' => now(),
                'close_sync_error' => null,
                'close_fee_amount' => $this->toNullableFloat($data['fee_total'] ?? null),
                'close_fee_asset' => $data['fee_asset'] ?? null,
            ])->save();

            $this->updateTradeCloseHistoryPnl($lockedBot, $lockedPosition, $netPnl);
            $this->markProfitSyncFailuresRecovered($lockedBot, $lockedPosition);
            BotHistory::query()->where('bot_id', $lockedBot->id)
                ->where('bot_position_id', $lockedPosition->id)
                ->where('name', 'position_reconciliation_warning')
                ->update([
                    'name' => 'position_reconciliation_recovered',
                    'description' => 'Original exchange-flat accounting warning resolved by authoritative close-order reconciliation.',
                ]);
            $this->applyFinalBotTotals($lockedBot, $lockedPosition, $netPnl);
            event(new BotPositionCloseFinalized($lockedPosition->id));

            return true;
        });

        if ($finalized) {
            $position->refresh();
        }

        return $finalized;
    }

    protected function canFinalizeClose(BotPosition $position): bool
    {
        if (in_array((string) $position->close_status, [
            BotPosition::CLOSE_STATUS_PENDING_SYNC,
            BotPosition::CLOSE_STATUS_SYNC_FAILED,
        ], true)) {
            return true;
        }

        return (string) $position->close_status === BotPosition::CLOSE_STATUS_SYNCED
            && $position->price_exit === null
            && (float) $position->pnl === 0.0
            && data_get($position->closing_data, 'local_close_estimate.price_exit') !== null;
    }

    /**
     * Do not trust a stored close response or local estimate for isolated SL/TP.
     * Fetch the original close order's authoritative details and bind them to
     * the exact durable execution before allowing any PnL finalization.
     *
     * @return array<string, mixed>
     */
    protected function resolveIsolatedCloseSummary(
        Bot $bot,
        BotPosition $position,
        BotOrderExecution $execution
    ): array {
        $pending = static fn (string $message): array => [
            'status' => 'pending',
            'message' => $message,
        ];

        if (!$this->matchesIsolatedCloseIdentity($position, $execution)
            || !$bot->exchangeApiKey
            || (int) $bot->exchangeApiKey->getKey() !== (int) $position->executionTarget?->exchange_api_key_id
        ) {
            return $pending('The isolated close execution no longer matches the exact position or account.');
        }

        $details = $this->adapterForBot($bot)->closeOrderDetails(
            $bot->exchangeApiKey,
            $bot->symbol,
            (string) $execution->client_order_id,
            $execution->exchange_order_id ?: $position->close_exchange_order_id
        );

        if (($details['ok'] ?? false) !== true
            || ($details['status'] ?? null) !== 'success'
            || !is_array($details['data'] ?? null)
        ) {
            return $pending('Authoritative exchange close details are not yet available.');
        }

        $data = $this->redactor->redact($details['data']);
        if (!is_array($data) || !$this->hasVerifiedIsolatedFill($data, $position, $execution)) {
            return $pending('The exchange response does not prove the exact isolated close was fully filled.');
        }

        return ['status' => 'success', 'data' => $data];
    }

    protected function matchesIsolatedCloseIdentity(
        BotPosition $position,
        BotOrderExecution $execution
    ): bool {
        $clientId = trim((string) $execution->client_order_id);
        $positionClientId = trim((string) $position->close_client_order_id);
        $exchangeId = trim((string) $execution->exchange_order_id);
        $positionExchangeId = trim((string) $position->close_exchange_order_id);

        return $execution->status === BotOrderExecution::STATUS_COMPLETED
            && (int) $execution->bot_id === (int) $position->bot_id
            && (int) $execution->bot_position_id === (int) $position->getKey()
            && (int) $execution->bot_execution_target_id > 0
            && (int) $execution->bot_execution_target_id === (int) $position->bot_execution_target_id
            && $clientId !== ''
            && hash_equals($clientId, $positionClientId)
            && $exchangeId !== ''
            && $positionExchangeId !== ''
            && hash_equals($exchangeId, $positionExchangeId)
            && is_numeric($execution->requested_quantity)
            && (float) $execution->requested_quantity > 0
            && $this->sameCloseQuantity(
                (float) $execution->requested_quantity,
                (float) $position->contracts
            );
    }

    /** @param array<string, mixed> $data */
    protected function hasVerifiedIsolatedFill(
        array $data,
        BotPosition $position,
        BotOrderExecution $execution
    ): bool {
        $clientId = $data['client_order_id'] ?? null;
        $exchangeId = $data['exchange_order_id'] ?? null;
        $filled = $data['executed_qty'] ?? null;
        $netPnl = $data['net_pnl'] ?? null;

        return is_string($clientId)
            && $clientId !== ''
            && hash_equals((string) $execution->client_order_id, $clientId)
            && is_string($exchangeId)
            && $exchangeId !== ''
            && hash_equals((string) $execution->exchange_order_id, $exchangeId)
            && hash_equals((string) $position->close_exchange_order_id, $exchangeId)
            && ($data['order_status'] ?? null) === 'FILLED'
            && is_numeric($filled)
            && is_finite((float) $filled)
            && (float) $filled > 0
            && $this->sameCloseQuantity((float) $filled, (float) $execution->requested_quantity)
            && is_numeric($netPnl)
            && is_finite((float) $netPnl)
            && $this->hasClosePrice($data);
    }

    protected function sameCloseQuantity(float $expected, float $actual): bool
    {
        // The durable requested quantity is persisted at decimal scale 12.
        // Never accept a short fill at that stored precision.
        return $expected > 0 && $actual > 0
            && is_finite($expected) && is_finite($actual)
            && number_format($expected, 12, '.', '') === number_format($actual, 12, '.', '');
    }

    protected function resolveCloseSummary(Bot $bot, BotPosition $position): array
    {
        $storedSummary = $this->buildStoredResponseSummary($bot, (array) ($position->closing_data ?? []), $position);

        if ($storedSummary && ($storedSummary['status'] ?? null) === 'success' && !$this->shouldPreferExchangeCloseSummary($storedSummary, $position)) {
            return $storedSummary;
        }

        $clientOrderId = $position->close_client_order_id ?: data_get($storedSummary, 'data.client_order_id');
        $exchangeOrderId = $position->close_exchange_order_id ?: data_get($storedSummary, 'data.exchange_order_id');

        if (!$bot->exchangeApiKey || (!$clientOrderId && !$exchangeOrderId)) {
            return $storedSummary ?? [
                'status' => 'failed',
                'message' => 'Missing exchange close order reference.',
            ];
        }

        $adapterSummary = $this->adapterForBot($bot)->closeOrderDetails(
            $bot->exchangeApiKey,
            $bot->symbol,
            $clientOrderId,
            $exchangeOrderId
        );

        if (($adapterSummary['ok'] ?? false) === true && ($adapterSummary['status'] ?? null) === 'success') {
            $data = $this->redactor->redact($adapterSummary['data']);

            return [
                'status' => 'success',
                'data' => $data,
            ];
        }

        if (($adapterSummary['status'] ?? null) === 'pending') {
            return [
                'status' => 'pending',
                'message' => $adapterSummary['message'] ?? 'Close order is still pending on the exchange.',
            ];
        }

        if ($storedSummary && ($storedSummary['status'] ?? null) === 'success' && !$this->shouldPreferExchangeCloseSummary($storedSummary, $position)) {
            return $storedSummary;
        }

        return [
            'status' => 'retry',
            'message' => $adapterSummary['message'] ?? 'Unable to query the finalized exchange close details.',
        ];
    }

    protected function hasClosePrice(array $data): bool
    {
        $price = $data['price_exit'] ?? null;

        return is_numeric($price) && is_finite((float) $price) && (float) $price > 0;
    }

    protected function shouldPreferExchangeCloseSummary(array $storedSummary, BotPosition $position): bool
    {
        if (!$this->hasClosePrice((array) ($storedSummary['data'] ?? []))) {
            return true;
        }

        if (!$this->isFuturesPosition($position)) {
            return false;
        }

        return data_get($storedSummary, 'data.net_pnl') === null;
    }

    protected function buildStoredResponseSummary(Bot $bot, array $closingData, BotPosition $position): ?array
    {
        $responseData = $closingData['data'] ?? $closingData;

        if (!is_array($responseData)) {
            return null;
        }

        $executedQty = $this->resolveExecutedQuantity($responseData);
        $priceExit = $this->resolveAverageFillPrice($responseData);

        if ($executedQty <= 0 && !$priceExit) {
            return null;
        }

        $feeAsset = $this->resolveSingleFeeAsset($responseData);
        $normalizedOrder = $this->normalizedOrderData($responseData);

        return [
            'status' => 'success',
            'data' => [
                'order' => $responseData,
                'trades' => is_array($responseData['trades'] ?? null) ? $responseData['trades'] : ($responseData['fills'] ?? []),
                'exchange_order_id' => $normalizedOrder['exchange_order_id'] ?? $position->close_exchange_order_id,
                'client_order_id' => $normalizedOrder['client_order_id'] ?? $position->close_client_order_id,
                'order_status' => strtoupper((string) ($normalizedOrder['status'] ?? 'FILLED')),
                'price_exit' => $priceExit,
                'executed_qty' => $executedQty > 0 ? $executedQty : (float) $position->contracts,
                'quote_qty' => $this->resolveExecutedQuoteQuantity($responseData),
                'net_pnl' => null,
                'fee_total' => $this->commissionTotal($responseData),
                'fee_asset' => $feeAsset,
            ],
        ];
    }

    protected function resolveGrossPnl(BotPosition $position, ?float $priceExit, array $data = []): ?float
    {
        if (!$position->price_entry || !$position->contracts) {
            return null;
        }

        $entryPrice = (float) $position->price_entry;
        $contracts = (float) $position->contracts;

        if (!$this->isFuturesPosition($position)) {
            $executedQuantity = $this->toNullableFloat($data['executed_qty'] ?? null);
            if ($executedQuantity !== null && $executedQuantity > 0) {
                $closedQuantity = min($contracts, $executedQuantity);
                $quoteProceeds = $this->toNullableFloat($data['quote_qty'] ?? null);

                if ($quoteProceeds !== null && $quoteProceeds > 0) {
                    return round($quoteProceeds - ($entryPrice * $closedQuantity), 8);
                }

                if ($priceExit) {
                    return round(($priceExit - $entryPrice) * $closedQuantity, 8);
                }
            }
        }

        if (!$priceExit) {
            return null;
        }

        $gross = strtolower((string) $position->side) === 'buy'
            ? ($priceExit - $entryPrice) * $contracts
            : ($entryPrice - $priceExit) * $contracts;

        return round($gross, 8);
    }

    protected function resolveClosedPnl(array $data, ?float $grossPnl): ?float
    {
        if (array_key_exists('closing_pnl', $data) && $data['closing_pnl'] !== null) {
            return round((float) $data['closing_pnl'], 8);
        }

        return $grossPnl;
    }

    protected function resolveNetPnl(BotPosition $position, array $data, ?float $grossPnl): float
    {
        if ($this->isFuturesPosition($position)
            && array_key_exists('net_pnl', $data)
            && $data['net_pnl'] !== null
        ) {
            return round((float) $data['net_pnl'], 8);
        }

        if ($grossPnl === null) {
            return 0.0;
        }

        if (!$this->isFuturesPosition($position)) {
            $quoteFee = $this->toNullableFloat($data['quote_fee'] ?? null) ?? 0.0;

            return round($grossPnl - $quoteFee, 8);
        }

        $feeTotal = $this->toNullableFloat($data['fee_total'] ?? null);
        $net = $grossPnl;

        if ($feeTotal === null) {
            $fundingTotal = $this->toNullableFloat($data['funding_fee_total'] ?? null);

            if ($fundingTotal !== null) {
                $net += $fundingTotal;
            }

            return round($net, 8);
        }

        $feeAsset = strtoupper((string) ($data['fee_asset'] ?? ''));
        $quoteAsset = $this->quoteAsset($position->bot?->symbol ?? '');

        if ($feeAsset !== '' && $quoteAsset !== '' && $feeAsset !== $quoteAsset) {
            $fundingTotal = $this->toNullableFloat($data['funding_fee_total'] ?? null);

            if ($fundingTotal !== null) {
                $net += $fundingTotal;
            }

            return round($net, 8);
        }

        $net -= $feeTotal;
        $fundingTotal = $this->toNullableFloat($data['funding_fee_total'] ?? null);

        if ($fundingTotal !== null) {
            $net += $fundingTotal;
        }

        return round($net, 8);
    }

    protected function mergedClosingData(BotPosition $position, array $data): array
    {
        $existing = is_array($position->closing_data) ? $position->closing_data : [];
        $closeSource = trim((string) $position->close_source);

        if ($closeSource !== '') {
            $existing['close_source'] = $closeSource;
        }

        $knownCloseReasons = BotOrderExecutionService::closeReasonPrefixes();
        $closeReason = $existing['close_reason'] ?? null;

        if (!is_string($closeReason) || !isset($knownCloseReasons[$closeReason])) {
            $description = BotHistory::query()
                ->where('bot_id', $position->bot_id)
                ->where('bot_position_id', $position->id)
                ->where('type', 'trade')
                ->where('name', 'close_success')
                ->latest('id')
                ->value('description');

            foreach ($knownCloseReasons as $reason => $prefix) {
                if (is_string($description) && str_starts_with($description, $prefix)) {
                    $closeReason = $reason;
                    break;
                }
            }
        }

        if (is_string($closeReason) && isset($knownCloseReasons[$closeReason])) {
            $existing['close_reason'] = $closeReason;
            $existing['close_reason_message'] = rtrim($knownCloseReasons[$closeReason]);
        }

        $existing['final_sync'] = [
            'synced_at' => now()->toIso8601String(),
            'data' => $this->redactor->redact($data),
        ];

        return $existing;
    }

    protected function enrichSpotCloseAccounting(BotPosition $position, array $data): array
    {
        if ($this->isFuturesPosition($position)) {
            return $data;
        }

        $fillLookup = [
            'ok' => true,
            'status' => 'success',
            'data' => $data,
        ];
        $orderData = $this->spotAccounting->orderFromFillLookup($fillLookup);

        if ((float) ($orderData['filled_quantity'] ?? 0) <= 0) {
            $order = is_array($data['order'] ?? null) ? $data['order'] : $data;
            $orderData = NormalizedExchangeData::orderFromResponse(['ok' => true, 'data' => $order]);
        }

        $accounting = $this->spotAccounting->sellAccounting($position->bot?->symbol ?? '', $orderData);
        $executedQuantity = (float) ($accounting['gross_filled_quantity'] ?? 0);

        if ($executedQuantity <= 0) {
            return $data;
        }

        $quoteFee = (float) ($accounting['quote_fee'] ?? 0);
        $quoteAsset = (string) ($accounting['quote_asset'] ?? '');
        $localContracts = max(0.0, (float) $position->contracts);
        $closedQuantity = min($localContracts, $executedQuantity);

        $data['executed_qty'] = $executedQuantity;
        $data['closed_quantity'] = $closedQuantity;
        $data['residual_quantity'] = max(0.0, $localContracts - $closedQuantity);
        $data['quote_qty'] = (float) ($accounting['executed_quote_quantity'] ?? 0);
        $data['quote_fee'] = $quoteFee;
        $data['net_quote_proceeds'] = (float) ($accounting['net_quote_proceeds'] ?? 0);
        $data['fee_rows'] = $accounting['fees'] ?? [];
        $data['fee_total'] = $quoteFee > 0 ? $quoteFee : null;
        $data['fee_asset'] = $quoteFee > 0 && $quoteAsset !== '' ? $quoteAsset : null;

        if (($data['price_exit'] ?? null) === null && (float) ($accounting['average_fill_price'] ?? 0) > 0) {
            $data['price_exit'] = (float) $accounting['average_fill_price'];
        }

        return $data;
    }

    protected function normalizeFundingForPositionWindow(BotPosition $position, array $data): array
    {
        if (!$this->isFuturesPosition($position)) {
            $existingFunding = $this->toNullableFloat($data['funding_fee_total'] ?? null) ?? 0.0;
            $existingOpeningFee = $this->toNullableFloat($data['opening_fee_total'] ?? null) ?? 0.0;
            $currentNetPnl = $this->toNullableFloat($data['net_pnl'] ?? null);

            if ($currentNetPnl !== null && ($existingFunding !== 0.0 || $existingOpeningFee !== 0.0)) {
                $data['net_pnl'] = round($currentNetPnl - $existingFunding + $existingOpeningFee, 8);
            }

            $data['funding_fee_total'] = null;
            $data['funding_fee_rows'] = [];
            $data['opening_fee_total'] = null;
            $data['opening_fee_rows'] = [];

            return $data;
        }

        $fundingRows = $data['funding_fee_rows'] ?? null;
        $openingFeeRows = $data['opening_fee_rows'] ?? null;
        $commissionRows = $data['commission_rows'] ?? null;
        $hasCommissionWindowData = is_array($commissionRows) && $commissionRows !== [];

        if ((!is_array($fundingRows) || $fundingRows === [])
            && (!is_array($openingFeeRows) || $openingFeeRows === [])
            && (!is_array($commissionRows) || $commissionRows === [])
        ) {
            return $data;
        }

        $openedAtMs = $this->toUnixMilliseconds($position->created_at);
        $closedAtMs = $this->toUnixMilliseconds($position->close_requested_at ?: $position->close_synced_at ?: now());

        if (!$openedAtMs || !$closedAtMs || $closedAtMs < $openedAtMs) {
            return $data;
        }

        $filteredFundingRows = [];
        $filteredFundingTotal = 0.0;

        if (is_array($fundingRows)) {
            foreach ($fundingRows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rowTime = (int) ($row['time'] ?? 0);

                if ($rowTime <= 0 || $rowTime < $openedAtMs || $rowTime > $closedAtMs) {
                    continue;
                }

                $income = (float) ($row['income'] ?? 0);
                $filteredFundingTotal += $income;
                $filteredFundingRows[] = $row;
            }
        }

        $previousFundingTotal = $this->toNullableFloat($data['funding_fee_total'] ?? null) ?? 0.0;
        $previousOpeningFeeTotal = $this->toNullableFloat($data['opening_fee_total'] ?? null) ?? 0.0;
        $previousCommissionIncome = 0.0;

        $filteredCommissionRows = [];
        $filteredCommissionIncome = 0.0;

        if ($hasCommissionWindowData) {
            $previousCommissionIncome = $this->toNullableFloat($data['commission_income_total'] ?? null);

            if ($previousCommissionIncome === null) {
                $previousFeeTotal = $this->toNullableFloat($data['fee_total'] ?? null) ?? 0.0;
                $previousCommissionIncome = $previousFeeTotal > 0.0 ? -$previousFeeTotal : 0.0;
            }

            foreach ($commissionRows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rowTime = (int) ($row['time'] ?? 0);

                if ($rowTime <= 0 || $rowTime < $openedAtMs || $rowTime > $closedAtMs) {
                    continue;
                }

                $income = (float) ($row['income'] ?? 0);

                if ($income == 0.0) {
                    continue;
                }

                $filteredCommissionIncome += $income;
                $filteredCommissionRows[] = $row;
            }
        }

        $filteredOpeningFeeRows = [];
        $filteredOpeningFeeTotal = 0.0;

        if (is_array($openingFeeRows)) {
            foreach ($openingFeeRows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rowTime = (int) ($row['time'] ?? 0);

                if ($rowTime <= 0 || $rowTime < $openedAtMs || $rowTime > $closedAtMs) {
                    continue;
                }

                $fee = (float) ($row['fee'] ?? 0);

                if ($fee <= 0.0) {
                    continue;
                }

                $filteredOpeningFeeTotal += $fee;
                $filteredOpeningFeeRows[] = $row;
            }
        }

        $currentNetPnl = $this->toNullableFloat($data['net_pnl'] ?? null);

        // An exchange-authoritative closed P&L already contains its fees and
        // funding. Window filtering is still useful for audit metadata but
        // must not change the exchange-provided realized profit figure.
        if ($currentNetPnl !== null && ($data['net_pnl_source'] ?? null) !== 'exchange_closed_pnl') {
            $data['net_pnl'] = round(
                $currentNetPnl
                - $previousFundingTotal
                + $filteredFundingTotal
                + ($hasCommissionWindowData ? (-$previousCommissionIncome + $filteredCommissionIncome) : 0.0)
                + $previousOpeningFeeTotal
                - $filteredOpeningFeeTotal,
                8
            );
        }

        $data['funding_fee_total'] = $filteredFundingTotal !== 0.0
            ? round($filteredFundingTotal, 8)
            : null;
        $data['funding_fee_rows'] = $filteredFundingRows;

        if ($hasCommissionWindowData) {
            $data['fee_total'] = $filteredCommissionIncome !== 0.0
                ? round(abs($filteredCommissionIncome), 8)
                : null;
            $data['commission_income_total'] = $filteredCommissionIncome !== 0.0
                ? round($filteredCommissionIncome, 8)
                : null;
            $data['commission_rows'] = $filteredCommissionRows;
        }

        $data['opening_fee_total'] = $filteredOpeningFeeTotal !== 0.0
            ? round($filteredOpeningFeeTotal, 8)
            : null;
        $data['opening_fee_rows'] = $filteredOpeningFeeRows;

        return $data;
    }

    protected function buildFallbackCloseData(Bot $bot, BotPosition $position): ?array
    {
        $storedSummary = $this->buildStoredResponseSummary($bot, (array) ($position->closing_data ?? []), $position);
        $data = is_array($storedSummary['data'] ?? null) ? $storedSummary['data'] : [];
        $priceExit = $this->toNullableFloat($data['price_exit'] ?? null)
            ?? $this->fallbackClosePrice($bot, $position);
        $estimatePnl = $this->toNullableFloat(data_get($position->closing_data, 'local_close_estimate.net_pnl'));
        $storedNetPnl = $this->toNullableFloat($data['net_pnl'] ?? null);

        if ($priceExit === null && $estimatePnl === null && $storedNetPnl === null) {
            return null;
        }

        if ($priceExit !== null) {
            $data['price_exit'] = $priceExit;
        }

        if ($estimatePnl !== null) {
            $data['net_pnl'] = $estimatePnl;
        }

        if (!array_key_exists('net_pnl', $data) || $data['net_pnl'] === null) {
            $priceExit = $this->toNullableFloat($data['price_exit'] ?? null);
            $grossPnl = $this->resolveGrossPnl($position, $priceExit, $data);
            $feeTotal = $this->toNullableFloat($data['fee_total'] ?? null) ?? 0.0;
            $fundingTotal = $this->toNullableFloat($data['funding_fee_total'] ?? null) ?? 0.0;

            if ($grossPnl !== null) {
                $data['net_pnl'] = round($grossPnl - $feeTotal + $fundingTotal, 8);
            }

            if (!array_key_exists('closing_pnl', $data) || $data['closing_pnl'] === null) {
                $data['closing_pnl'] = $grossPnl;
            }
        }

        return $data;
    }

    protected function fallbackClosePrice(Bot $bot, BotPosition $position): ?float
    {
        $estimatedPrice = $this->toNullableFloat(data_get($position->closing_data, 'local_close_estimate.price_exit'));

        if ($estimatedPrice !== null) {
            return $estimatedPrice;
        }

        try {
            return $this->toNullableFloat($this->adapterForBot($bot)->latestPrice($bot->symbol, $bot->is_live ? 'live' : 'testnet'));
        } catch (Throwable) {
            return null;
        }
    }

    protected function isFuturesPosition(BotPosition $position): bool
    {
        $exchange = $position->executionTarget?->exchangeApiKey?->exchange
            ?? $position->bot?->exchangeApiKey?->exchange;

        if (!$exchange) {
            return true;
        }

        return !$exchange->isSpotMarket();
    }

    protected function applyFinalBotTotals(Bot $bot, BotPosition $position, float $netPnl): void
    {
        if ($netPnl > 0) {
            $bot->increment('total_wins');
        } elseif ($netPnl < 0) {
            $bot->increment('total_losses');
        }

        $target = $position->bot_execution_target_id
            ? BotExecutionTarget::query()->lockForUpdate()->find($position->bot_execution_target_id)
            : null;
        $sizingBot = $target ? $bot->forExecutionTarget($target) : $bot;
        $orderSizeUpdate = $this->compoundedOrderSizeUpdate($sizingBot, $netPnl);
        $newCumulativePnl = (float) $bot->cumulative_pnl + $netPnl;
        $botUpdate = ['cumulative_pnl' => $newCumulativePnl];

        if ($target && $orderSizeUpdate !== []) {
            $target->update($orderSizeUpdate);

            if ((int) $target->exchange_api_key_id === (int) $bot->exchange_api_key_id) {
                $botUpdate = array_merge($botUpdate, $orderSizeUpdate);
            }
        } elseif (!$target) {
            $botUpdate = array_merge($botUpdate, $orderSizeUpdate);
        }

        $bot->update($botUpdate);

        $this->recordCumulativePnl($bot, $netPnl, $newCumulativePnl);
    }

    protected function compoundedOrderSizeUpdate(Bot $bot, float $netPnl): array
    {
        if (strtolower((string) $bot->investment_type) !== 'compounding') {
            return [];
        }

        $compoundingRate = max(0.0, min(1.0, (float) $bot->compounding_percentage / 100));

        if ($compoundingRate <= 0) {
            return [];
        }

        $leverage = max(1.0, (float) $bot->leverage);
        $currentOrderSize = max(0.0, (float) $bot->order_size);
        $orderSizeDelta = $netPnl * $compoundingRate * $leverage;
        $nextOrderSize = max(0.01, round($currentOrderSize + $orderSizeDelta, 8));

        return [
            'order_size' => $nextOrderSize,
        ];
    }

    protected function updateTradeCloseHistoryPnl(Bot $bot, BotPosition $position, float $netPnl): void
    {
        BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('type', 'trade')
            ->whereIn('name', ['close_success', 'manual_close_success'])
            ->latest('id')
            ->limit(1)
            ->update([
                'pnl' => $netPnl,
            ]);
    }

    protected function recordProfitSyncFailureHistory(Bot $bot, BotPosition $position, string $message): void
    {
        $description = 'Profit sync failed: ' . trim($message);

        $lastFailure = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('type', 'trade')
            ->where('name', 'close_profit_sync_failed')
            ->latest('id')
            ->first();

        if ($lastFailure && trim((string) $lastFailure->description) === $description) {
            return;
        }

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $position->bot_execution_target_id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => $description,
            'pnl' => $position->pnl,
        ]);
    }

    protected function markProfitSyncFailuresRecovered(Bot $bot, BotPosition $position): void
    {
        $latestFailure = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('type', 'trade')
            ->where('name', 'close_profit_sync_failed')
            ->latest('id')
            ->first();

        if (!$latestFailure) {
            return;
        }

        BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('type', 'trade')
            ->where('name', 'close_profit_sync_failed')
            ->update([
                'name' => 'close_profit_sync_recovered',
                'description' => 'Profit sync recovered after fallback or retry. Original issue is kept in technical response data.',
                'pnl' => $position->pnl,
            ]);

        event(new BotActivityCreated($latestFailure->fresh()));
    }

    protected function recordCumulativePnl(Bot $bot, float $netPnl, float $totalCumulativePnl): void
    {
        $baseOrderSize = (float) $bot->order_size;
        $netPnlPercentage = $baseOrderSize > 0 ? ($netPnl / $baseOrderSize) * 100 : 0;
        $totalPnlPercentage = $baseOrderSize > 0 ? ($totalCumulativePnl / $baseOrderSize) * 100 : 0;

        BotCumulativePnl::create([
            'bot_id' => $bot->id,
            'net_pnl' => $netPnl,
            'net_pnl_percentage' => $netPnlPercentage,
            'total_cumulative_pnl' => $totalCumulativePnl,
            'total_cumulative_pnl_percentage' => $totalPnlPercentage,
        ]);
    }

    protected function normalizedOrderData(array $responseData): array
    {
        return NormalizedExchangeData::orderFromResponse(['data' => $responseData]);
    }

    protected function resolveAverageFillPrice(array $responseData): ?float
    {
        $data = $this->normalizedOrderData($responseData);
        $average = is_numeric($data['average_fill_price'] ?? null)
            ? (float) $data['average_fill_price']
            : 0.0;

        return $average > 0 ? $average : null;
    }

    protected function resolveExecutedQuantity(array $responseData): float
    {
        $data = $this->normalizedOrderData($responseData);

        return is_numeric($data['filled_quantity'] ?? null)
            ? max(0.0, (float) $data['filled_quantity'])
            : 0.0;
    }

    protected function resolveExecutedQuoteQuantity(array $responseData): float
    {
        $data = $this->normalizedOrderData($responseData);
        $quote = is_numeric($data['executed_quote_quantity'] ?? null)
            ? (float) $data['executed_quote_quantity']
            : 0.0;

        if ($quote > 0) {
            return $quote;
        }

        $quantity = is_numeric($data['filled_quantity'] ?? null)
            ? (float) $data['filled_quantity']
            : 0.0;
        $price = is_numeric($data['average_fill_price'] ?? null)
            ? (float) $data['average_fill_price']
            : 0.0;

        return $quantity > 0 && $price > 0 ? $quantity * $price : 0.0;
    }

    protected function commissionTotal(array $responseData): ?float
    {
        $fees = $this->normalizedOrderData($responseData)['fees'] ?? [];
        if (!is_array($fees)) {
            return null;
        }

        $total = collect($fees)->sum(fn ($fee) => is_array($fee) ? max(0.0, (float) ($fee['amount'] ?? 0)) : 0.0);

        return $total > 0 ? $total : null;
    }

    protected function resolveSingleFeeAsset(array $responseData): ?string
    {
        $fees = $this->normalizedOrderData($responseData)['fees'] ?? [];
        if (!is_array($fees)) {
            return null;
        }

        $assets = collect($fees)
            ->filter(fn ($fee) => is_array($fee))
            ->pluck('asset')
            ->filter()
            ->map(fn ($asset) => strtoupper((string) $asset))
            ->unique()
            ->values();

        return $assets->count() === 1 ? $assets->first() : null;
    }

    protected function quoteAsset(string $symbol): string
    {
        $symbol = strtoupper($symbol);

        foreach (['USDT', 'BUSD', 'USDC'] as $quoteAsset) {
            if (str_ends_with($symbol, $quoteAsset)) {
                return $quoteAsset;
            }
        }

        return '';
    }

    protected function toNullableFloat($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 8);
    }

    protected function toUnixMilliseconds($value): ?int
    {
        if (!$value) {
            return null;
        }

        return (int) (strtotime((string) $value) * 1000);
    }

    protected function adapterForBot(Bot $bot): ExchangeAdapter
    {
        if ($bot->executionTargetId() === null && $bot->symbolRecord?->exchange) {
            return $this->exchangeManager->driverForExchangeName($bot->symbolRecord->exchange->name);
        }

        return $this->exchangeManager->forAccount($bot->exchangeApiKey);
    }
}
