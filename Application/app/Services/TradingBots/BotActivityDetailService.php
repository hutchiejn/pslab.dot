<?php

namespace App\Services\TradingBots;

use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Support\Arr;

class BotActivityDetailService
{
    public function __construct(private ?BotSensitiveDataRedactor $redactor = null)
    {
        $this->redactor = $this->redactor ?? new BotSensitiveDataRedactor();
    }

    public function hydrate(iterable $activities): void
    {
        foreach ($activities as $activity) {
            if ($activity instanceof BotHistory) {
                $activity->setAttribute('detail_context', $this->detailsFor($activity));
                $activity->setAttribute('result_context', $this->resultFor($activity));
            }
        }
    }

    public function resultFor(BotHistory $activity): array
    {
        $name = strtolower(trim((string) $activity->name));
        $resultLabel = '--';
        $resultTone = 'bot-muted';
        $eventTone = 'bot-row-value';
        $displayAmount = $activity->amount !== null ? (float) $activity->amount : null;
        $amounts = [];

        if (in_array($name, ['open_success', 'reversal_open_success'], true)) {
            $amounts = $this->openingAmounts($activity);
            $resultLabel = 'Opened';
            $resultTone = $eventTone = 'text-success';
        } elseif (in_array($name, ['close_success', 'manual_close_success', 'reversal_close_success'], true)) {
            $amounts = $this->closingAmounts($activity);
            $resultLabel = $amounts['Closing status'];
            $resultTone = $resultLabel === 'Closed' ? 'text-success' : 'text-info';
            $eventTone = 'text-success';
            unset($amounts['Closing status']);
        } elseif ($name === 'scale_in_protection_degraded'
            && in_array($this->scaleInExecutionFor($activity)?->protection_status, [
                BotScaleInExecution::PROTECTION_OK,
                BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
            ], true)
        ) {
            $resultLabel = 'Recovered';
            $resultTone = 'text-success';
            $eventTone = 'text-success';
        } elseif ($activity->type === 'alert') {
            $statusSuffix = str_replace('alert_', '', $name);
            $resultLabel = ucfirst(str_replace('_', ' ', $statusSuffix));
            $resultTone = match ($statusSuffix) {
                'success' => 'text-success',
                'failed' => 'text-danger',
                'ignored', 'processing' => 'text-warning',
                'pending' => 'text-info',
                default => 'bot-muted',
            };
            $eventTone = $resultTone;
        } elseif ($activity->type === 'status') {
            [$resultLabel, $resultTone] = $this->statusResultFor($name);
            $eventTone = $resultTone;
        } elseif (str_starts_with($name, 'copy_') && str_ends_with($name, '_coverage')) {
            $snapshot = is_array($activity->configuration_snapshot) ? $activity->configuration_snapshot : [];
            $success = (int) ($snapshot['successful_target_count'] ?? 0);
            $total = (int) ($snapshot['target_count'] ?? 0);
            $completion = (string) ($snapshot['completion_status'] ?? 'unknown');
            $resultLabel = ucfirst($completion) . ' (' . $success . '/' . $total . ')';
            $resultTone = $completion === 'complete' ? 'text-success' : 'text-warning';
            $eventTone = $resultTone;
        } elseif (str_starts_with($name, 'copy_') && str_contains($name, '_skipped_')) {
            $resultLabel = str_contains($name, 'insufficient_balance')
                ? 'Skipped: Insufficient margin' : 'Skipped';
            $resultTone = 'text-warning';
            $eventTone = $resultTone;
        } elseif (str_contains($name, 'failed')) {
            $resultLabel = 'Failed';
            $resultTone = 'text-danger';
            $eventTone = 'text-danger';
        } elseif (str_contains($name, 'ignored')) {
            $resultLabel = 'Ignored';
            $resultTone = 'text-warning';
            $eventTone = 'text-warning';
        } elseif ($displayAmount !== null) {
            $resultLabel = number_format($displayAmount, 2) . ' USDT';
            $resultTone = 'text-success';
            $eventTone = str_contains($name, 'success') ? 'text-success' : 'bot-row-value';
        } elseif (!is_null($activity->pnl)) {
            $pnl = (float) $activity->pnl;
            $resultLabel = number_format($pnl, 2) . ' USDT';
            $resultTone = $pnl > 0 ? 'text-success' : ($pnl < 0 ? 'text-danger' : 'bot-muted');
            $eventTone = str_contains($name, 'success') ? 'text-success' : 'bot-row-value';
        }

        return [
            'label' => $resultLabel,
            'tone' => $resultTone,
            'event_tone' => $eventTone,
        ] + ($amounts === [] ? [] : ['amounts' => $amounts]);
    }

    private function openingAmounts(BotHistory $activity): array
    {
        $openingData = $activity->position?->opening_data ?? [];
        $sizing = $openingData[BotOrderSizingSnapshotService::KEY] ?? [];
        $order = NormalizedExchangeData::orderFromResponse($openingData);
        $notional = $order['executed_quote_quantity'] ?? null;
        if ((!is_numeric($notional) || $notional <= 0)
            && ($order['filled_quantity'] ?? 0) > 0 && ($order['average_fill_price'] ?? 0) > 0) {
            $notional = $order['filled_quantity'] * $order['average_fill_price'];
        }
        $notional = is_numeric($notional) && $notional > 0 ? (float) $notional : null;
        $entryLeverage = $sizing['leverage'] ?? $openingData[BotPositionSlTpDisplaySnapshotService::ENTRY_LEVERAGE_KEY] ?? null;
        $margin = $notional !== null && is_numeric($entryLeverage) && $entryLeverage > 0
            ? $notional / $entryLeverage : null;

        return array_filter([
            'Requested margin' => $this->money($sizing['requested_initial_margin'] ?? null),
            'Executed notional' => $this->money($notional),
            'Estimated entry margin' => $this->money($margin),
            'Recorded opening amount' => $notional === null ? $this->money($activity->amount) : null,
            'Fill information' => $notional === null || $margin === null || !isset($sizing['requested_initial_margin'])
                ? 'Some opening amounts are unavailable from the saved trade.' : null,
        ], static fn ($value) => $value !== null);
    }

    private function closingAmounts(BotHistory $activity): array
    {
        $position = $activity->position;
        $status = match ($position?->close_status) {
            BotPosition::CLOSE_STATUS_PENDING_SYNC => 'Syncing',
            BotPosition::CLOSE_STATUS_SYNC_FAILED => 'Sync failed',
            default => 'Closed',
        };
        $estimated = (bool) data_get($position?->closing_data, 'final_sync.data.fallback_applied');
        $pnl = $status === 'Closed' ? $activity->pnl : null;
        if ($position && $position->price_exit === null) {
            $pnl = null;
        }

        return array_filter([
            'Closing status' => $status,
            ($estimated ? 'Estimated closing P&L' : 'Realized P&L') => $this->money($pnl)
                ?? ($status === 'Closed' ? 'Unavailable' : null),
            'Closing fees' => filled($position?->close_fee_asset)
                ? $this->money($position->close_fee_amount, $position->close_fee_asset) : null,
            'Funding adjustment' => $this->money(
                data_get($position?->closing_data, 'final_sync.data.funding_fee_total')
                    ?? data_get($position?->closing_data, 'funding_fee_total')
            ),
        ], static fn ($value) => $value !== null);
    }

    private function money(mixed $amount, string $asset = 'USDT'): ?string
    {
        return is_numeric($amount) && is_finite((float) $amount)
            ? number_format((float) $amount, 2) . ' ' . $asset : null;
    }

    public function detailsFor(BotHistory $activity): array
    {
        $description = $this->descriptionWithoutActivitySource($activity->description);

        if ($this->isScaleInActivity($activity)) {
            return $this->scaleInDetailsFor($activity, $description);
        }

        if ($activity->type === 'status'
            && str_ends_with(strtolower(trim((string) $activity->name)), '_configuration_changed')
        ) {
            return $this->configurationChangeDetailsFor($activity);
        }

        // PHASE8_SYNC_DETAIL_EXPLANATION_V1
        // Show the complete stored synchronization explanation instead of
        // reducing "Exchange response: HTTP 200." to only "HTTP 200.".
        if (strtolower(trim((string) $activity->name)) === 'sl_tp_native_protection_synchronized') {
            return [
                'title' => 'SL/TP Protection Synchronization',
                'message' => $this->redactMessage($description),
                'technical_data' => null,
                'resolved_data' => null,
                'close_reason' => null,
                'has_details' => filled($description),
            ];
        }
        // A failed TradingView alert describes the webhook event, even if a
        // position is linked to its history row. Trade activity still uses
        // the position/exchange response path below.
        if ($activity->webhookEvent && (
            !$activity->position
            || ($activity->type === 'alert' && $activity->name === 'alert_failed')
        )) {
            $payload = $this->redactor->redact($activity->webhookEvent->payload);
            $requestIp = $this->extractRequestIp($activity, $payload);
            $technicalMessage = $this->extractMessageFromTechnicalData($payload);
            $message = $this->firstFilled([
                $this->shouldPreferTechnicalMessage($activity, $payload) ? $technicalMessage : null,
                $activity->webhookEvent->status_message ?? null,
                $this->extractMessageFromDescription($description),
                !$this->shouldPreferTechnicalMessage($activity, $payload) ? $technicalMessage : null,
                $description,
            ]);

            return [
                'title' => 'Webhook Signal Payload',
                'message' => $this->redactMessage($message),
                'technical_data' => $payload,
                'resolved_data' => $this->filterResolvedData([
                    'Action' => ucfirst((string) $activity->webhookEvent->action),
                    'Side' => strtoupper((string) $activity->webhookEvent->side),
                    'Position Type' => ucfirst((string) ($activity->webhookEvent->position_type ?: Arr::get($payload, 'position_type', ''))),
                    'Resolved Symbol' => $activity->webhookEvent->symbol,
                    'Request IP' => $requestIp,
                ]),
                'close_reason' => $this->resolveCloseReason($activity),
                'has_details' => $this->hasDetails($payload, $message),
            ];
        }

        if ($activity->position) {
            $technicalData = $this->positionTechnicalData($activity);
            $technicalData = $this->redactor->redact($technicalData);
            // Prefer the application close reason over an exchange transport message.
            $closeReason = $this->resolveCloseReason($activity);
            $message = $this->firstFilled([
                $this->closeReasonMessage($closeReason),
                $this->extractMessageFromTechnicalData($technicalData),
                $this->extractMessageFromDescription($description),
                $description,
            ]);

            return [
                'title' => is_null($technicalData) ? 'Trade Activity Details' : 'Exchange API Response',
                'message' => $this->redactMessage($message),
                'technical_data' => $technicalData,
                'resolved_data' => null,
                'close_reason' => $closeReason,
                'has_details' => $this->hasDetails($technicalData, $message),
            ];
        }

        $requestIp = $this->extractRequestIp($activity);
        $message = $this->firstFilled([
            $this->extractMessageFromDescription($description),
            $description,
        ]);
        $technicalData = null;

        if ($description !== '') {
            $technicalData = array_filter([
                'success' => false,
                'status' => str_contains((string) $activity->name, 'failed') ? 'failed' : null,
                'message' => $this->redactMessage($message ?: $description),
                'request_ip' => $requestIp,
            ], static fn ($value) => !is_null($value) && $value !== '');
        }

        return [
            'title' => 'Webhook Failure Details',
            'message' => $this->redactMessage($message),
            'technical_data' => $technicalData,
            'resolved_data' => $this->filterResolvedData([
                'Request IP' => $requestIp,
            ]),
            'close_reason' => $this->resolveCloseReason($activity),
            'has_details' => $this->hasDetails($technicalData, $message),
        ];
    }

    protected function configurationChangeDetailsFor(BotHistory $activity): array
    {
        $isSlTp = strtolower(trim((string) $activity->name)) === 'sl_tp_configuration_changed';
        $message = $isSlTp
            ? 'SL/TP settings updated successfully.'
            : 'Bot settings updated successfully.';
        $changedSettings = BotConfigurationHistoryService::safeLabelsForHistory($activity);
        $configuration = is_array($activity->configuration_snapshot)
            ? $activity->configuration_snapshot
            : null;
        $valueSource = $configuration === null ? null : 'recorded_update';

        if ($isSlTp && $configuration === null) {
            $bot = $activity->relationLoaded('bot')
                ? $activity->getRelation('bot')
                : $activity->bot;

            if ($bot) {
                $configuration = BotConfigurationHistoryService::slTpSnapshot($bot);
                $valueSource = 'current_bot_state';
            }
        }

        return [
            'title' => $isSlTp ? 'SL/TP Configuration Update' : 'Bot Configuration Update',
            'message' => $message,
            'technical_data' => [
                'success' => true,
                'status' => 'updated',
                'message' => $message,
                'data' => $changedSettings === [] && $configuration === null ? null : [
                    'changed_settings' => $changedSettings,
                    'configuration' => $configuration,
                    'value_source' => $valueSource,
                ],
            ],
            'resolved_data' => null,
            'close_reason' => null,
            'has_details' => true,
        ];
    }

    protected function isScaleInActivity(BotHistory $activity): bool
    {
        return str_starts_with(strtolower(trim((string) $activity->name)), 'scale_in_');
    }

    protected function scaleInDetailsFor(BotHistory $activity, string $description): array
    {
        $execution = $this->scaleInExecutionFor($activity);
        $isProtectionEvent = strtolower(trim((string) $activity->name)) === 'scale_in_protection_degraded';
        $responsePayload = !$isProtectionEvent
            && is_array($execution?->response_payload)
            && $execution->response_payload !== []
                ? $execution->response_payload
                : null;
        $technicalData = $responsePayload ?? $this->scaleInOutcomeTechnicalData($activity, $execution, $description);
        $technicalData = $this->redactor->redact($technicalData);
        $protectionRecovered = $isProtectionEvent
            && $execution
            && in_array($execution->protection_status, [
                BotScaleInExecution::PROTECTION_OK,
                BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
            ], true);
        // Keep the activity-level reason intact in the modal. The technical
        // payload remains available below it for the raw exchange/application
        // error details (for example, "Invalid quantity.").
        $message = $this->firstFilled([
            $protectionRecovered
                ? 'Scale-In protection has recovered. This entry records the original incident: ' . $description
                : $description,
            $execution?->status_message,
            $this->extractMessageFromDescription($description),
            $this->extractMessageFromTechnicalData($technicalData),
        ]);

        return [
            'title' => $responsePayload !== null ? 'Exchange API Response' : 'Scale-In Response',
            'message' => $this->redactMessage($message),
            'technical_data' => $technicalData,
            'resolved_data' => null,
            'close_reason' => null,
            'has_details' => $this->hasDetails($technicalData, $message),
        ];
    }

    protected function scaleInExecutionFor(BotHistory $activity): ?BotScaleInExecution
    {
        if (strtolower(trim((string) $activity->name)) === 'scale_in_ignored') {
            return null;
        }

        if ($activity->relationLoaded('scaleInExecution')) {
            $related = $activity->getRelation('scaleInExecution');

            return $related instanceof BotScaleInExecution ? $related : null;
        }

        $botId = (int) ($activity->bot_id ?? 0);
        $positionId = (int) ($activity->bot_position_id ?? 0);
        $webhookEventId = (int) ($activity->bot_webhook_event_id ?? 0);
        $candidates = null;

        if ($activity->position && $activity->position->relationLoaded('scaleInExecutions')) {
            $candidates = $activity->position->scaleInExecutions;

            if ($webhookEventId > 0) {
                $candidates = $candidates->where('bot_webhook_event_id', $webhookEventId);
            }
        }

        if ($candidates === null) {
            if ($botId <= 0 && $positionId <= 0 && $webhookEventId <= 0) {
                return null;
            }

            $query = BotScaleInExecution::query();

            if ($botId > 0) {
                $query->where('bot_id', $botId);
            }
            if ($positionId > 0) {
                $query->where('bot_position_id', $positionId);
            }
            if ($webhookEventId > 0) {
                $query->where('bot_webhook_event_id', $webhookEventId);
            }

            $candidates = $query->latest('id')->limit(20)->get();
        }

        $name = strtolower(trim((string) $activity->name));
        if ($name === 'scale_in_success') {
            $candidates = $candidates->where('status', BotScaleInExecution::STATUS_FILLED);
        } elseif ($name === 'scale_in_failed') {
            $candidates = $candidates->where('status', BotScaleInExecution::STATUS_FAILED);
        } elseif ($name === 'scale_in_protection_degraded') {
            // The history row records the incident, while the execution row
            // carries its current recovery state. Do not hide an execution
            // merely because reconciliation has since repaired it.
            $candidates = $candidates->where('status', BotScaleInExecution::STATUS_FILLED);
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        if ($webhookEventId > 0) {
            return $candidates->sortByDesc('id')->first();
        }

        $activityAt = $activity->created_at;
        if (!$activityAt) {
            return $candidates->sortByDesc('id')->first();
        }

        $nearest = $candidates->sortBy(function (BotScaleInExecution $execution) use ($activityAt): int {
            $executionAt = $execution->filled_at ?? $execution->created_at ?? $execution->updated_at;

            return $executionAt ? abs($executionAt->getTimestamp() - $activityAt->getTimestamp()) : PHP_INT_MAX;
        })->first();
        $nearestAt = $nearest?->filled_at ?? $nearest?->created_at ?? $nearest?->updated_at;

        return $nearestAt && abs($nearestAt->getTimestamp() - $activityAt->getTimestamp()) <= 120
            ? $nearest
            : null;
    }

    protected function scaleInOutcomeTechnicalData(
        BotHistory $activity,
        ?BotScaleInExecution $execution,
        string $description
    ): array {
        $name = strtolower(trim((string) $activity->name));
        $status = str_starts_with($name, 'scale_in_')
            ? substr($name, strlen('scale_in_'))
            : $name;
        $isProtectionEvent = $name === 'scale_in_protection_degraded';
        $message = $this->firstFilled([
            $isProtectionEvent ? data_get($execution?->request_payload, 'protection_message') : null,
            $execution?->status_message,
            $this->extractMessageFromDescription($description),
            $description,
        ]);
        $protectionRecovered = $isProtectionEvent
            && $execution
            && in_array($execution->protection_status, [
                BotScaleInExecution::PROTECTION_OK,
                BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
            ], true);
        $data = array_filter([
            'activity_source' => BotHistory::sourceFromDescription($activity->description),
            'bot_position_id' => $activity->bot_position_id,
            'position_type' => $execution?->position_type ?? $activity->position?->type,
            'execution_status' => $execution?->status,
            'original_event_status' => $isProtectionEvent ? $status : null,
            'protection_status' => $execution?->protection_status,
            'protection_recovered' => $isProtectionEvent ? $protectionRecovered : null,
            'protection_message' => data_get($execution?->request_payload, 'protection_message'),
            'protection_checked_at' => data_get($execution?->request_payload, 'protection_checked_at'),
            'protection_release' => $this->nativeProtectionRelease($activity->position),
            'execution_key' => $execution?->execution_key,
            'exchange_order_id' => $execution?->exchange_order_id,
        ], static fn ($value) => !is_null($value) && $value !== '');

        return array_filter([
            'ok' => $status === 'success' || $protectionRecovered,
            'status' => $protectionRecovered ? 'protection_recovered' : $status,
            'message' => $message,
            'data' => $data === [] ? null : $data,
        ], static fn ($value) => !is_null($value));
    }

    protected function nativeProtectionRelease(?BotPosition $position): ?string
    {
        $protection = $position?->getAttribute('native_protection');
        if (is_string($protection)) {
            $protection = json_decode($protection, true);
        }

        $release = is_array($protection) ? trim((string) ($protection['release'] ?? '')) : '';

        return $release !== '' ? $release : null;
    }

    protected function resolveCloseReason(BotHistory $activity): ?string
    {
        if (!str_starts_with(strtolower(trim((string) $activity->name)), 'close_')) {
            return null;
        }

        $description = trim((string) ($activity->description ?? ''));

        // Persisted close reason is authoritative for newly recorded closes.
        $storedReason = data_get($activity->position?->closing_data, 'close_reason');
        $knownReasons = BotOrderExecutionService::closeReasonPrefixes();

        if (is_string($storedReason) && isset($knownReasons[$storedReason])) {
            return $storedReason;
        }

        foreach ($knownReasons as $reason => $prefix) {
            if (str_starts_with($description, $prefix)) {
                return $reason;
            }
        }

        return null;
    }

    protected function statusResultFor(string $name): array
    {
        return match (true) {
            $name === 'exchange_execution_turned_off' => ['Off', 'text-warning'],
            $name === 'exchange_execution_turned_on' => ['On', 'text-success'],
            str_contains($name, 'cancelled') => ['Cancelled', 'text-danger'],
            str_contains($name, 'failed') => ['Failed', 'text-danger'],
            str_contains($name, 'skipped') => ['Skipped', 'text-warning'],
            str_contains($name, 'paused') => ['Paused', 'text-warning'],
            str_contains($name, 'resumed') => ['Resumed', 'text-success'],
            str_contains($name, 'triggered') => ['Triggered', 'text-info'],
            str_contains($name, 'synchronized') => ['Synchronized', 'text-success'],
            str_ends_with($name, '_changed') => ['Updated', 'text-success'],
            str_ends_with($name, '_started') => ['Started', 'text-success'],
            default => ['Recorded', 'bot-muted'],
        };
    }

    // Convert the canonical reason key into user-facing Reason text.
    protected function closeReasonMessage(?string $closeReason): ?string
    {
        if ($closeReason === null) {
            return null;
        }

        $prefix = BotOrderExecutionService::closeReasonPrefixes()[$closeReason] ?? null;

        return is_string($prefix) ? rtrim($prefix) : null;
    }
    protected function positionTechnicalData(BotHistory $activity): mixed
    {
        $name = (string) $activity->name;

        if (str_contains($name, 'add_margin')) {
            $adjustments = data_get($activity->position->opening_data, 'manual_margin_adjustments', []);

            if (is_array($adjustments) && $adjustments !== []) {
                return end($adjustments) ?: $adjustments;
            }

            return $activity->position->opening_data;
        }

        return str_contains($name, 'open')
            ? $activity->position->opening_data
            : $activity->position->closing_data;
    }

    protected function hasDetails(mixed $technicalData, ?string $message): bool
    {
        if (is_array($technicalData)) {
            return !empty($technicalData) || filled($message);
        }

        return !is_null($technicalData) || filled($message);
    }

    protected function filterResolvedData(array $resolvedData): ?array
    {
        $filtered = array_filter($resolvedData, static function ($value) {
            return !is_null($value) && trim((string) $value) !== '';
        });

        return empty($filtered) ? null : $filtered;
    }

    protected function extractMessageFromTechnicalData(mixed $technicalData): ?string
    {
        if (is_array($technicalData)) {
            foreach (['message', 'error', 'reason', 'status_message'] as $key) {
                $value = Arr::get($technicalData, $key);

                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }

                if (is_array($value)) {
                    $nested = $this->extractMessageFromTechnicalData($value);

                    if ($nested) {
                        return $nested;
                    }
                }
            }

            return null;
        }

        if (!is_string($technicalData)) {
            return null;
        }

        $raw = trim($technicalData);

        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $this->extractMessageFromTechnicalData($decoded);
        }

        return $raw;
    }

    protected function extractMessageFromDescription(string $description): ?string
    {
        if ($description === '') {
            return null;
        }

        $normalizedDescription = preg_replace('/\s*\[request_ip:\s*[^\]]+\]/i', '', $description) ?? $description;

        if (preg_match('/:\s*([^\r\n]+)$/', $normalizedDescription, $matches)) {
            return trim($matches[1]);
        }

        return trim($normalizedDescription);
    }

    public function redactedActivityDescription(BotHistory $activity): ?string
    {
        return $this->redactMessage($this->descriptionWithoutActivitySource($activity->description));
    }

    protected function descriptionWithoutActivitySource(?string $description): string
    {
        $description = trim((string) $description);

        return preg_replace('/\s+Activity source: [A-Za-z]+(?: [A-Za-z]+)?\.$/D', '', $description) ?? $description;
    }

    protected function extractRequestIp(BotHistory $activity, mixed $technicalData = null): ?string
    {
        $eventIp = trim((string) optional($activity->webhookEvent)->ip_address);

        if ($eventIp !== '') {
            return $eventIp;
        }

        if (is_array($technicalData)) {
            $payloadIp = trim((string) ($technicalData['request_ip'] ?? $technicalData['ip_address'] ?? ''));

            if ($payloadIp !== '') {
                return $payloadIp;
            }
        }

        $description = (string) ($activity->description ?? '');

        if (preg_match('/(?:request_ip|Request IP)\s*[:(]\s*([0-9a-fA-F\.:]+)\)?/i', $description, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    protected function firstFilled(array $values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    protected function shouldPreferTechnicalMessage(BotHistory $activity, mixed $technicalData): bool
    {
        if (!is_array($technicalData)) {
            return false;
        }

        if (($technicalData['success'] ?? null) === false) {
            return true;
        }

        return strtolower((string) ($technicalData['status'] ?? '')) === 'failed';
    }

    protected function redactMessage(?string $message): ?string
    {
        if ($message === null || trim($message) === '') {
            return $message;
        }

        return $this->redactor->redact($message);
    }
}
