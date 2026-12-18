<?php

namespace App\Services\TradingBots;

use App\Jobs\ProcessBotWebhookEvent;
use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class BotWebhookService
{
    public const TRADINGVIEW_NATIVE_FORMAT = 'tradingview_native_v1';
    public const TRADINGVIEW_ADAPTIVE_FORMAT = 'tradingview_native_v2';

    private ExchangeCapabilityService $exchangeCapabilities;

    public function __construct(
        private BotSettingsService $settings,
        private BotOrderExecutionService $executionService,
        private BotWebhookTokenService $webhookTokens,
        private BotActivationService $activationService,
        private ExchangeSettingsService $exchangeSettings,
        ?ExchangeCapabilityService $exchangeCapabilities = null
    ) {
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
    }

    public function handle(string $token, Request $request): array
    {
        $isLegacyRoute = $request->routeIs('tradingview-bots.webhook.legacy');

        if ($isLegacyRoute && !$this->settings->legacyHashWebhookEnabled()) {
            return [
                'http_status' => 410,
                'body' => [
                    'success' => false,
                    'status' => 'failed',
                    'message' => 'Legacy TradingView webhook route is disabled. Update this bot to the primary webhook URL.',
                ],
            ];
        }

        $bot = $this->resolveBot($token, $isLegacyRoute);

        if (!$bot) {
            $this->recordInvalidTokenAttempt($request, $token, $isLegacyRoute);

            return [
                'http_status' => 404,
                'body' => [
                    'success' => false,
                    'status' => 'failed',
                    'message' => 'Webhook token was not found.',
                ],
            ];
        }

        $payload = $request->json()->all() ?: $request->all();
        $normalized = $this->normalizePayload($payload, $bot);
        $missingField = $this->missingRequiredField($payload);

        if ($missingField !== null) {
            $this->recordRejectedAttemptHistory(
                $bot,
                $normalized,
                'Missing field: ' . $missingField,
                $request->ip()
            );

            return [
                'http_status' => 422,
                'body' => [
                    'success' => false,
                    'status' => 'failed',
                    'message' => 'Missing field: ' . $missingField,
                ],
            ];
        }

        if ($normalized['alert_id']) {
            $existingEvent = $this->existingEventForAlert($bot, $normalized['alert_id']);

            if ($existingEvent) {
                $this->recordDuplicateAttemptHistory(
                    $bot,
                    $existingEvent,
                    $normalized['original_alert_id'] ?? $normalized['alert_id']
                );
                return $this->responseForExistingEvent($existingEvent);
            }
        }

        try {
            $event = BotWebhookEvent::create([
                'bot_id' => $bot->id,
                'alert_id' => $normalized['alert_id'],
                'webhook_token' => $token,
                'webhook_id' => $normalized['webhook_id'],
                'symbol' => $normalized['symbol'],
                'action' => $normalized['action'],
                'side' => $normalized['side'],
                'position_type' => $normalized['position_type'],
                'payload' => $payload,
                'status' => BotWebhookEvent::STATUS_PENDING,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'received_at' => now(),
            ]);
        } catch (QueryException $e) {
            if ($normalized['alert_id']) {
                $existingEvent = $this->existingEventForAlert($bot, $normalized['alert_id']);

                if ($existingEvent) {
                    $this->recordDuplicateAttemptHistory(
                        $bot,
                        $existingEvent,
                        $normalized['original_alert_id'] ?? $normalized['alert_id']
                    );
                    return $this->responseForExistingEvent($existingEvent);
                }
            }

            throw $e;
        }

        $this->markEvent($bot, $event, BotWebhookEvent::STATUS_PENDING, 'Webhook accepted and queued for processing.');

        $validationMessage = $this->basicValidationError($normalized, $payload);

        if ($validationMessage !== null) {
            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, $validationMessage);

            return $this->response($event, false, 422);
        }

        if (strtoupper((string) $normalized['webhook_id']) !== strtoupper((string) $bot->webhook_id)) {
            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, 'Webhook ID does not match the bot.');

            return $this->response($event, false, 422);
        }

        if ($normalized['symbol'] !== $this->normalizeSymbolValue($bot->symbol, $bot)) {
            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, 'Webhook symbol does not match the bot symbol.');

            return $this->response($event, false, 422);
        }

        $complianceMessage = $this->usesTradingViewAdaptiveFormat($payload)
            ? null
            : $this->strictTradingComplianceError($bot, $normalized, $payload, $event);

        if ($complianceMessage !== null) {
            if ($this->isEntryLimitRestriction($complianceMessage)) {
                $this->markEvent($bot, $event, BotWebhookEvent::STATUS_IGNORED, $complianceMessage);

                return $this->response($event, true);
            }

            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, $complianceMessage);

            return $this->response($event, false, 422);
        }

        if ($normalized['action'] === 'test') {
            $this->verifyWebhookConnection($bot);
            $bot = $bot->fresh(['user.subscription', 'exchangeApiKey']);

            if ($bot->isActive()) {
                try {
                    $this->activationService->syncExistingExchangePosition($bot);
                    $bot = $bot->fresh(['user.subscription', 'exchangeApiKey']);
                } catch (ValidationException $e) {
                    $bot->forceFill(['status' => 0])->save();

                    $message = collect($e->errors())->flatten()->first()
                        ?: 'Connection test received, but the bot could not sync with the exchange.';

                    $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, $message);

                    return $this->response($event, false, 422);
                }
            }

            $successMessage = $bot->isActive()
                ? 'Connection test received. Bot is ready to receive trading alerts.'
                : 'Connection test received. Enable the bot when you are ready to receive trading alerts.';

            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_SUCCESS, $successMessage);

            return $this->response($event, true);
        }

        try {
            ProcessBotWebhookEvent::dispatch($event->id)
                ->onConnection('database')
                ->onQueue('bot-webhooks');
        } catch (\Throwable $e) {
            $this->markEvent($bot, $event, BotWebhookEvent::STATUS_FAILED, 'Webhook queue dispatch failed: ' . $e->getMessage());

            return $this->response($event, false, 500);
        }

        return $this->responseForExistingEvent($event);
    }

    public function processQueuedEvent(int $eventId): string
    {
        $event = BotWebhookEvent::query()
            ->with(['bot.user.subscription', 'bot.exchangeApiKey'])
            ->find($eventId);

        if (!$event || !$event->bot) {
            return 'skip';
        }

        if (!in_array($event->status, [BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING], true)) {
            return 'skip';
        }

        $bot = $event->bot;
        $lock = Cache::lock('bot_webhook_processing_' . $bot->id, 30);

        if (!$lock->get()) {
            return 'locked';
        }

        try {
            if ($this->hasEarlierUnfinishedEvent($event)) {
                return 'pending';
            }

            if ($this->usesTradingViewAdaptiveFormat((array) $event->payload)) {
                $bot = $bot->fresh(['user.subscription', 'exchangeApiKey']) ?? $bot;
                $normalized = $this->normalizePayload((array) $event->payload, $bot);
                $complianceMessage = $this->strictTradingComplianceError($bot, $normalized, (array) $event->payload, $event);

                if ($complianceMessage !== null) {
                    $limited = $this->isEntryLimitRestriction($complianceMessage);
                    $this->markEvent($bot, $event, $limited ? BotWebhookEvent::STATUS_IGNORED : BotWebhookEvent::STATUS_FAILED, $complianceMessage);
                    if (!$limited) {
                        $this->pauseAfterRepeatedFailures($bot);
                    }

                    return 'processed';
                }

                $bot = $bot->fresh(['user.subscription', 'exchangeApiKey']) ?? $bot;
            }

            if ($event->status === BotWebhookEvent::STATUS_PENDING) {
                $this->markEvent($bot, $event, BotWebhookEvent::STATUS_PROCESSING, 'Webhook event is processing.');
            }

            $execution = $this->executeTradeWebhookEvent($bot, $event);
            if (($execution['status'] ?? null) === 'pending') {
                $event->mark(BotWebhookEvent::STATUS_PROCESSING, $execution['message']);

                return 'pending';
            }

            $finalStatus = match ($execution['status']) {
                'success' => BotWebhookEvent::STATUS_SUCCESS,
                'ignored' => BotWebhookEvent::STATUS_IGNORED,
                default => BotWebhookEvent::STATUS_FAILED,
            };

            $this->markEvent($bot, $event, $finalStatus, $execution['message']);

            if ($finalStatus === BotWebhookEvent::STATUS_FAILED) {
                $this->pauseAfterRepeatedFailures($bot);
            }

            return 'processed';
        } finally {
            $lock->release();
        }
    }

    public function failQueuedEvent(int $eventId): void
    {
        $event = BotWebhookEvent::query()->with('bot')->find($eventId);

        if (
            !$event
            || !$event->bot
            || !in_array($event->status, [BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING], true)
        ) {
            return;
        }

        $this->markEvent(
            $event->bot,
            $event,
            BotWebhookEvent::STATUS_FAILED,
            'Webhook processing failed after all queue retry attempts.'
        );
        $this->pauseAfterRepeatedFailures($event->bot);
    }

    protected function hasEarlierUnfinishedEvent(BotWebhookEvent $event): bool
    {
        if (!$this->usesTradingViewAdaptiveFormat((array) $event->payload)) {
            return false;
        }

        return BotWebhookEvent::query()
            ->where('bot_id', $event->bot_id)
            ->where('id', '<', $event->id)
            ->whereIn('status', [BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING])
            ->where('payload->format', self::TRADINGVIEW_ADAPTIVE_FORMAT)
            ->exists();
    }

    protected function resolveBot(string $token, bool $legacyRoute = false): ?Bot
    {
        $query = Bot::query()
            ->with(['user.subscription', 'exchangeApiKey']);

        if ($legacyRoute) {
            return $query
                ->where('hash', $token)
                ->first();
        }

        return $query
            ->where('webhook_token_hash', $this->webhookTokens->hashToken($token))
            ->first();
    }

    protected function normalizePayload(array $payload, Bot $bot): array
    {
        $isNative = $this->usesTradingViewNativeFormat($payload) || $this->usesTradingViewAdaptiveFormat($payload);
        $rawSide = strtolower(trim((string) ($payload['side'] ?? '')));
        $alertId = trim((string) ($payload['alert_id'] ?? ''));
        $rawTimestamp = trim((string) ($payload['timestamp'] ?? ''));
        $signal = $this->signalFromPayload($payload);
        $action = $signal['action'] ?? null;
        $positionType = $signal['position_type'] ?? null;
        $expectedSide = $this->expectedSideForSignal($action, $positionType);

        if ($rawSide === '') {
            $side = $isNative ? $expectedSide : null;
        } else {
            $side = in_array($rawSide, ['buy', 'sell'], true) ? $rawSide : null;
        }

        $parsedSymbol = $this->normalizeSymbolValue(
            (string) ($payload['symbol'] ?? $payload['ticker'] ?? $bot->symbol),
            $bot
        );
        $dedupeAlertId = $this->usesTradingViewAdaptiveFormat($payload)
            ? $this->adaptiveDedupeAlertId($payload, $parsedSymbol)
            : $this->dedupeAlertId($alertId, $rawTimestamp);

        return [
            'alert_id' => $dedupeAlertId,
            'original_alert_id' => $alertId !== '' ? $alertId : null,
            'timestamp' => $rawTimestamp !== '' ? $rawTimestamp : null,
            'webhook_id' => $payload['webhook_id'] ?? null,
            'action' => $action,
            'side' => $side,
            'position_type' => $positionType,
            'symbol' => $parsedSymbol,
        ];
    }

    protected function basicValidationError(array $normalized, array $payload): ?string
    {
        $isNative = $this->usesTradingViewNativeFormat($payload) || $this->usesTradingViewAdaptiveFormat($payload);
        $message = trim((string) ($payload['message'] ?? ''));
        $rawSide = strtolower(trim((string) ($payload['side'] ?? '')));
        $symbol = trim((string) ($normalized['symbol'] ?? ''));
        $isConnectionTest = $normalized['action'] === 'test';

        if ($this->hasUnresolvedTradingViewPlaceholder($payload)) {
            return 'Webhook Error: TradingView placeholders must be resolved before sending. Use explicit values when testing manually.';
        }

        if ($this->usesTradingViewAdaptiveFormat($payload)) {
            $adaptiveError = $this->tradingViewAdaptiveTransition($payload)['error'];

            if ($adaptiveError !== null) {
                return $adaptiveError;
            }
        }

        if (!$isNative && $message === '') {
            return 'Missing "message" value in webhook.';
        }

        if (!$isNative && !$isConnectionTest && ($rawSide === '' || !in_array($normalized['side'], ['buy', 'sell'], true))) {
            return 'Invalid or missing "side" value in webhook.';
        }

        if ($isNative && $rawSide !== '' && !in_array($normalized['side'], ['buy', 'sell'], true)) {
            return 'Invalid "side" value in webhook.';
        }

        if ($this->usesTradingViewAdaptiveFormat($payload)) {
            $expectedSide = $this->expectedSideForSignal($normalized['action'], $normalized['position_type']);

            if ($expectedSide !== null && $normalized['side'] !== $expectedSide) {
                return $normalized['action'] === 'open'
                    ? 'Webhook Error: Incorrect side value for signal.'
                    : 'Webhook Error: Incorrect side value to close position.';
            }
        }

        if ($symbol === '' || strlen($symbol) > 30) {
            return 'Invalid or missing "symbol" value in webhook.';
        }

        if (!in_array($normalized['action'], ['open', 'close', 'close_only', 'reverse', 'test'], true)) {
            return 'Webhook Error: Invalid action for given side/state.';
        }

        if ($isNative && !$isConnectionTest && !in_array($normalized['position_type'], ['long', 'short'], true)) {
            return 'Invalid or missing "position_type" value in webhook.';
        }

        $timestampError = $this->timestampFreshnessError($payload);

        if ($timestampError !== null) {
            return $timestampError;
        }

        return null;
    }

    protected function missingRequiredField(array $payload): ?string
    {
        if ($this->usesTradingViewAdaptiveFormat($payload)) {
            $required = [
                'alert_id',
                'timestamp',
                'symbol',
                'side',
                'contracts',
                'fill_price',
                'previous_position',
                'previous_position_size',
                'current_position',
                'current_position_size',
                'webhook_id',
            ];
        } else {
            $required = $this->usesTradingViewNativeFormat($payload)
                ? ['alert_id', 'timestamp', 'symbol', 'webhook_id', 'action']
                : ['alert_id', 'timestamp', 'symbol', 'side', 'webhook_id'];
        }

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload) || trim((string) $payload[$field]) === '') {
                return $field;
            }
        }

        if (
            $this->usesTradingViewNativeFormat($payload)
            && strtolower(trim((string) ($payload['action'] ?? ''))) !== 'test'
            && (!array_key_exists('position_type', $payload) || trim((string) $payload['position_type']) === '')
        ) {
            return 'position_type';
        }

        return null;
    }

    private function isEntryLimitRestriction(string $message): bool
    {
        return in_array($message, [Bot::ENTRY_LIMIT_MESSAGE, Bot::ENTRY_LIMIT_PENDING_MESSAGE], true);
    }

    protected function strictTradingComplianceError(Bot $bot, array $normalized, array $payload, BotWebhookEvent $event): ?string
    {
        $messageSignal = $this->signalFromPayload($payload);

        if (
            $messageSignal === null
            || $normalized['action'] !== $messageSignal['action']
            || $normalized['position_type'] !== $messageSignal['position_type']
        ) {
            return 'Webhook Error: Invalid action for given side/state.';
        }

        if ($messageSignal['action'] === 'test') {
            return null;
        }

        $expectedSignalSide = $this->expectedSideForSignal($messageSignal['action'], $messageSignal['position_type']);

        if ($expectedSignalSide !== null && $normalized['side'] !== $expectedSignalSide) {
            return $messageSignal['action'] === 'open'
                ? 'Webhook Error: Incorrect side value for signal.'
                : 'Webhook Error: Incorrect side value to close position.';
        }

        $capabilityMessage = $this->exchangeCapabilities->signalCompatibilityMessage(
            $bot,
            $messageSignal['action'],
            $messageSignal['position_type']
        );

        if ($capabilityMessage !== null) {
            return $capabilityMessage;
        }

        if ($messageSignal['action'] === 'reverse' && (string) $bot->bot_type !== 'reversal') {
            return 'Webhook Error: Reverse signals are only allowed for reversal bots.';
        }

        if (
            $messageSignal['action'] === 'close_only'
            && !$this->usesTradingViewAdaptiveFormat($payload)
            && (string) $bot->bot_type !== 'reversal'
        ) {
            return 'Webhook Error: Reversal close-only signals are only allowed for reversal bots.';
        }

        if ($messageSignal['action'] === 'open' && ($restriction = $bot->entryExecutionLimitRestriction())) {
            // An already prepared signal can still reconcile its own orders.
            return BotOrderExecution::query()->where('bot_id', $bot->id)->where('bot_webhook_event_id', $event->id)
                ->where('execution_key', 'like', 'open:%')->exists() ? null : $restriction;
        }

        // Multi-target bots may legitimately be OPEN on one exchange and FLAT
        // on another. Per-target reconciliation below is the authoritative guard.
        if ($bot->executionTargets()->limit(2)->count() >= 2) {
            return null;
        }

        $activePosition = $bot->activePosition()->first();
        $bot = $this->refreshAwaitingFlatDirection($bot, $activePosition);
        $activePosition = $bot->activePosition()->first();

        if (
            $messageSignal['action'] === 'open'
            && $activePosition === null
            && $bot->isAwaitingFlat()
        ) {
            $bot = $this->refreshAwaitingFlatState($bot);
            $activePosition = $bot->activePosition()->first();
        }

        if ($this->usesTradingViewAdaptiveFormat($payload)) {
            $previousPosition = strtolower(trim((string) ($payload['previous_position'] ?? '')));

            if ($previousPosition === 'flat') {
                if ($activePosition !== null || $bot->isAwaitingFlat()) {
                    return 'Webhook Error: Tradeless position state does not match the TradingView previous Flat position.';
                }
            } elseif ($activePosition !== null) {
                if (strtolower((string) $activePosition->type) !== $previousPosition) {
                    return 'Webhook Error: Tradeless position direction does not match the TradingView previous position.';
                }
            } elseif ($bot->isAwaitingFlat()) {
                if ((string) $bot->inherited_position_type !== $previousPosition) {
                    return 'Webhook Error: Inherited exchange position direction does not match the TradingView previous position.';
                }

                if ($messageSignal['action'] === 'open') {
                    return 'Webhook Error: Adaptive Scale-In requires an active Tradeless position.';
                }
            } else {
                return 'Webhook Error: Tradeless has no open position matching the TradingView previous position.';
            }
        }

        if ($activePosition !== null) {
            if ($messageSignal['action'] === 'open') {
                if (
                    (bool) $bot->scale_in_enabled
                    && (!$this->isSpotBot($bot) || $messageSignal['position_type'] === 'long')
                    && strtolower((string) $activePosition->type) === $messageSignal['position_type']
                ) {
                    return null;
                }

                return 'Webhook Error: Open signal received while the bot already has an open position.';
            }

            return strtolower((string) $activePosition->type) === $messageSignal['position_type']
                ? null
                : 'Webhook Error: Invalid action for given side/state.';
        }

        if ($bot->isAwaitingFlat()) {
            if ($messageSignal['action'] === 'open') {
                return 'Webhook Error: Open signal received while the bot already has an open position.';
            }

            if (!$bot->inherited_position_type) {
                return 'Webhook Error: Bot is awaiting exchange position reconciliation. Unable to determine the inherited position direction.';
            }

            return $bot->inherited_position_type === $messageSignal['position_type']
                ? null
                : 'Webhook Error: Invalid action for given side/state.';
        }

        return $messageSignal['action'] === 'open'
            ? null
            : 'Webhook Error: No open position is available to close.';
    }

    protected function isSpotBot(Bot $bot): bool
    {
        return $this->exchangeCapabilities->isSpotBot($bot);
    }

    protected function usesTradingViewNativeFormat(array $payload): bool
    {
        return strtolower(trim((string) ($payload['format'] ?? ''))) === self::TRADINGVIEW_NATIVE_FORMAT;
    }

    protected function usesTradingViewAdaptiveFormat(array $payload): bool
    {
        return strtolower(trim((string) ($payload['format'] ?? ''))) === self::TRADINGVIEW_ADAPTIVE_FORMAT;
    }

    protected function signalFromPayload(array $payload): ?array
    {
        if ($this->usesTradingViewAdaptiveFormat($payload)) {
            return $this->tradingViewAdaptiveTransition($payload)['signal'];
        }

        if ($this->usesTradingViewNativeFormat($payload)) {
            return $this->parseTradingViewNativeSignal($payload);
        }

        return $this->parseTradingViewMessage((string) ($payload['message'] ?? ''));
    }

    protected function parseTradingViewNativeSignal(array $payload): ?array
    {
        $action = strtolower(trim((string) ($payload['action'] ?? '')));
        $positionType = strtolower(trim((string) ($payload['position_type'] ?? '')));

        if ($action === 'test') {
            return ['action' => 'test', 'position_type' => null];
        }

        if (!in_array($action, ['open', 'close', 'close_only', 'reverse'], true)) {
            return null;
        }

        if (!in_array($positionType, ['long', 'short'], true)) {
            return null;
        }

        return ['action' => $action, 'position_type' => $positionType];
    }

    /**
     * @return array{signal: ?array{action: string, position_type: string}, error: ?string}
     */
    protected function tradingViewAdaptiveTransition(array $payload): array
    {
        $previousPosition = strtolower(trim((string) ($payload['previous_position'] ?? '')));
        $currentPosition = strtolower(trim((string) ($payload['current_position'] ?? '')));
        $positions = ['flat', 'long', 'short'];

        if (!in_array($previousPosition, $positions, true) || !in_array($currentPosition, $positions, true)) {
            return $this->invalidAdaptiveTransition('Adaptive strategy positions must be flat, long, or short.');
        }

        foreach (['contracts', 'fill_price', 'previous_position_size', 'current_position_size'] as $field) {
            $value = $payload[$field] ?? null;

            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
                return $this->invalidAdaptiveTransition('Invalid "' . $field . '" value in adaptive webhook.');
            }
        }

        if ((float) $payload['contracts'] <= 0 || (float) $payload['fill_price'] <= 0) {
            return $this->invalidAdaptiveTransition('Adaptive order contracts and fill price must be greater than zero.');
        }

        $previousSize = (float) $payload['previous_position_size'];
        $currentSize = (float) $payload['current_position_size'];
        $epsilon = 0.000000000001;

        if (
            ($previousPosition === 'flat' && abs($previousSize) > $epsilon)
            || ($previousPosition !== 'flat' && $previousSize <= $epsilon)
            || ($currentPosition === 'flat' && abs($currentSize) > $epsilon)
            || ($currentPosition !== 'flat' && $currentSize <= $epsilon)
        ) {
            return $this->invalidAdaptiveTransition('Adaptive strategy position and size values are inconsistent.');
        }

        if ($previousPosition === 'flat' && $currentPosition !== 'flat') {
            return $this->validAdaptiveTransition('open', $currentPosition);
        }

        if ($previousPosition !== 'flat' && $currentPosition === 'flat') {
            return $this->validAdaptiveTransition('close_only', $previousPosition);
        }

        if ($previousPosition !== $currentPosition && $previousPosition !== 'flat' && $currentPosition !== 'flat') {
            return $this->validAdaptiveTransition('reverse', $previousPosition);
        }

        if ($previousPosition === $currentPosition && $previousPosition !== 'flat') {
            if ($currentSize > $previousSize + $epsilon) {
                return $this->validAdaptiveTransition('open', $currentPosition);
            }

            if ($currentSize < $previousSize - $epsilon) {
                return $this->invalidAdaptiveTransition('Adaptive partial position reductions are not supported. No exchange order was created.');
            }
        }

        return $this->invalidAdaptiveTransition('Adaptive strategy transition did not change the position. No exchange order was created.');
    }

    /**
     * @return array{signal: array{action: string, position_type: string}, error: null}
     */
    protected function validAdaptiveTransition(string $action, string $positionType): array
    {
        return [
            'signal' => ['action' => $action, 'position_type' => $positionType],
            'error' => null,
        ];
    }

    /**
     * @return array{signal: null, error: string}
     */
    protected function invalidAdaptiveTransition(string $message): array
    {
        return [
            'signal' => null,
            'error' => 'Webhook Error: ' . $message,
        ];
    }

    protected function parseTradingViewMessage(string $message): ?array
    {
        $normalizedMessage = strtolower(trim($message));
        $normalizedMessage = preg_replace('/\s+/', ' ', $normalizedMessage) ?: '';
        $normalizedMessage = preg_replace('/^action:\s*/', '', $normalizedMessage) ?: '';

        $patterns = [
            '/\\b(connection\\s+test|test\\s+connection)\\b/' => ['action' => 'test', 'position_type' => null],
            // Open Long patterns (e.g., "long entry", "open long")
            '/\b(long\s+(entry|open)|(entry|open)\s+long)\b/' => ['action' => 'open', 'position_type' => 'long'],

            // Open Short patterns (e.g., "short entry", "open short")
            '/\b(short\s+(entry|open)|(entry|open)\s+short)\b/' => ['action' => 'open', 'position_type' => 'short'],

            // Close-only Long patterns (e.g., "long exit only", "close long only")
            '/\b(long\s+(exit|close)\s+only|(exit|close)\s+long\s+only)\b/' => ['action' => 'close_only', 'position_type' => 'long'],

            // Close-only Short patterns (e.g., "short exit only", "close short only")
            '/\b(short\s+(exit|close)\s+only|(exit|close)\s+short\s+only)\b/' => ['action' => 'close_only', 'position_type' => 'short'],

            // Close Long patterns (e.g., "long exit", "close long")
            '/\b(long\s+(exit|close|tp\d*|sl\d*|take[\s-]*profit|stop[\s-]*loss)|(exit|close|tp\d*|sl\d*|take[\s-]*profit|stop[\s-]*loss)\s+long)\b/' => ['action' => 'close', 'position_type' => 'long'],

            // Close Short patterns (e.g., "short exit", "close short")
            '/\b(short\s+(exit|close|tp\d*|sl\d*|take[\s-]*profit|stop[\s-]*loss)|(exit|close|tp\d*|sl\d*|take[\s-]*profit|stop[\s-]*loss)\s+short)\b/' => ['action' => 'close', 'position_type' => 'short'],

            // Reverse patterns
            '/\b(long\s+(reverse|flip)|(reverse|flip)\s+long)\b/' => ['action' => 'reverse', 'position_type' => 'long'],
            '/\b(short\s+(reverse|flip)|(reverse|flip)\s+short)\b/' => ['action' => 'reverse', 'position_type' => 'short'],
        ];

        foreach ($patterns as $pattern => $signal) {
            if (preg_match($pattern, $normalizedMessage) === 1) {
                return $signal;
            }
        }

        return null;
    }

    protected function expectedSideForSignal(?string $action, ?string $positionType): ?string
    {
        if (!$action || !$positionType) {
            return null;
        }

        return match ($action) {
            'open' => $positionType === 'short' ? 'sell' : 'buy',
            'close', 'close_only', 'reverse' => $positionType === 'short' ? 'buy' : 'sell',
            default => null,
        };
    }

    protected function dedupeAlertId(string $alertId, string $timestamp): ?string
    {
        if ($alertId === '') {
            return null;
        }

        if ($timestamp === '') {
            return $alertId;
        }

        $parsedTimestamp = strtotime($timestamp);

        if ($parsedTimestamp === false) {
            return $alertId . '@' . $timestamp;
        }

        return $alertId . '@' . gmdate('c', $parsedTimestamp);
    }

    protected function adaptiveDedupeAlertId(array $payload, string $symbol): ?string
    {
        $alertId = trim((string) ($payload['alert_id'] ?? ''));

        if ($alertId === '') {
            return null;
        }

        $fingerprint = [
            $alertId,
            trim((string) ($payload['timestamp'] ?? '')),
            $symbol,
            strtolower(trim((string) ($payload['side'] ?? ''))),
            $this->adaptiveFingerprintNumber($payload['contracts'] ?? null),
            $this->adaptiveFingerprintNumber($payload['fill_price'] ?? null),
            strtolower(trim((string) ($payload['previous_position'] ?? ''))),
            $this->adaptiveFingerprintNumber($payload['previous_position_size'] ?? null),
            strtolower(trim((string) ($payload['current_position'] ?? ''))),
            $this->adaptiveFingerprintNumber($payload['current_position_size'] ?? null),
        ];

        return 'tv2:' . hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_SLASHES));
    }

    protected function adaptiveFingerprintNumber(mixed $value): string
    {
        if (!is_numeric($value) || !is_finite((float) $value)) {
            return trim((string) $value);
        }

        return rtrim(rtrim(sprintf('%.12F', (float) $value), '0'), '.') ?: '0';
    }

    protected function existingEventForAlert(Bot $bot, string $alertId): ?BotWebhookEvent
    {
        return BotWebhookEvent::query()
            ->where('bot_id', $bot->id)
            ->where('alert_id', $alertId)
            ->latest('id')
            ->first();
    }

    protected function responseForExistingEvent(BotWebhookEvent $event): array
    {
        if (in_array($event->status, [BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING], true)) {
            return [
                'http_status' => 202,
                'body' => [
                    'success' => true,
                    'event_id' => $this->publicEventId($event),
                    'status' => $event->status,
                    'message' => $event->status_message ?: 'Webhook accepted and queued for processing.',
                ],
            ];
        }

        return $this->response(
            $event,
            $event->status !== BotWebhookEvent::STATUS_FAILED,
            $event->status === BotWebhookEvent::STATUS_FAILED ? 422 : 200
        );
    }

    protected function executeTradeWebhookEvent(Bot $bot, BotWebhookEvent $event): array
    {
        if (!$bot->isActive()) {
            return [
                'status' => 'ignored',
                'message' => 'Bot is not active.',
            ];
        }

        if ($bot->is_child_bot) {
            return [
                'status' => 'ignored',
                'message' => 'Child bots do not process TradingView webhooks directly. They follow the parent bot actions.',
            ];
        }

        if (!$bot->user?->isSubscribed() || !$bot->user?->subscription?->isActive()) {
            return [
                'status' => 'ignored',
                'message' => 'User does not have an active subscription.',
            ];
        }

        if (!$bot->exchangeApiKey) {
            return [
                'status' => 'failed',
                'message' => 'Connected exchange API key is missing.',
            ];
        }

        return $this->executionService->execute($bot, (object) [
            'action' => $event->action,
            'side' => $event->side,
            'position_type' => $event->position_type,
            'expected_previous_position' => $this->usesTradingViewAdaptiveFormat((array) $event->payload)
                ? strtolower(trim((string) data_get($event->payload, 'previous_position')))
                : null,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            // Stable link for the resulting Telegram position-open source.
            'bot_webhook_event_id' => $event->id,
            'payload' => $event->payload ?? [],
        ]);
    }

    protected function refreshAwaitingFlatDirection(Bot $bot, ?BotPosition $activePosition = null): Bot
    {
        if (!$bot->isAwaitingFlat() || $activePosition !== null || $bot->inherited_position_type) {
            return $bot;
        }

        try {
            $this->activationService->syncExistingExchangePosition($bot);
        } catch (ValidationException $e) {
            return $bot;
        }

        return $bot->fresh(['user.subscription', 'exchangeApiKey']);
    }

    protected function refreshAwaitingFlatState(Bot $bot): Bot
    {
        try {
            $this->activationService->syncExistingExchangePosition($bot);
        } catch (ValidationException $e) {
            return $bot;
        }

        return $bot->fresh(['user.subscription', 'exchangeApiKey']);
    }

    protected function normalizeSymbolValue(string $symbol, Bot $bot): string
    {
        $parsedSymbol = strtoupper(trim($symbol));

        if ($parsedSymbol === '') {
            $parsedSymbol = strtoupper(trim((string) $bot->symbol));
        }

        if (str_contains($parsedSymbol, ':')) {
            $segments = explode(':', $parsedSymbol);
            $parsedSymbol = end($segments) ?: $parsedSymbol;
        }

        $parsedSymbol = preg_replace('/\.P$/', '', $parsedSymbol) ?: $parsedSymbol;

        return $parsedSymbol;
    }

    protected function hasUnresolvedTradingViewPlaceholder(array $payload): bool
    {
        foreach ([
            'alert_id',
            'message',
            'side',
            'symbol',
            'action',
            'position_type',
            'ticker',
            'contracts',
            'fill_price',
            'previous_position',
            'previous_position_size',
            'current_position',
            'current_position_size',
        ] as $key) {
            $value = (string) ($payload[$key] ?? '');

            if ($value !== '' && preg_match('/{{\s*[^}]+\s*}}/', $value) === 1) {
                return true;
            }
        }

        return false;
    }

    protected function response(BotWebhookEvent $event, bool $success, int $httpStatus = 200): array
    {
        return [
            'http_status' => $httpStatus,
            'body' => [
                'success' => $success,
                'event_id' => $this->publicEventId($event),
                'status' => $event->status,
                'message' => $event->status_message,
            ],
        ];
    }

    protected function publicEventId(BotWebhookEvent $event): string
    {
        return hashid((int) $event->id);
    }

    protected function verifyWebhookConnection(Bot $bot): void
    {
        $bot->forceFill([
            'status' => $bot->isActive() ? 1 : 0,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now(),
        ])->save();
    }

    protected function markEvent(Bot $bot, BotWebhookEvent $event, string $status, ?string $message = null): void
    {
        $event->mark($status, $message);
        $this->recordAlertHistory($bot, $event, $status, $message);
    }

    protected function recordAlertHistory(Bot $bot, BotWebhookEvent $event, string $status, ?string $message = null): void
    {
        $signal = implode(' / ', array_filter([
            $event->symbol ?: $bot->symbol,
            $event->action,
            $event->side,
        ]));

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => $event->id,
            'type' => 'alert',
            'name' => 'alert_' . $status,
            'description' => trim(
                'Webhook event #' . $event->id
                . ($signal !== '' ? ' [' . $signal . ']' : '')
                . ($message ? ': ' . $message : '')
            ),
            'pnl' => null,
        ]);
    }

    protected function recordRejectedAttemptHistory(Bot $bot, array $normalized, string $message, ?string $requestIp = null): void
    {
        $signal = implode(' / ', array_filter([
            $normalized['symbol'] ?: $bot->symbol,
            $normalized['action'],
            $normalized['side'],
        ]));

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => trim(
                'Rejected webhook attempt'
                . ($signal !== '' ? ' [' . $signal . ']' : '')
                . ($requestIp ? ' [request_ip: ' . $requestIp . ']' : '')
                . ': ' . $message
            ),
            'pnl' => null,
        ]);
    }

    protected function recordDuplicateAttemptHistory(Bot $bot, BotWebhookEvent $event, ?string $alertId = null): void
    {
        $signal = implode(' / ', array_filter([
            $event->symbol ?: $bot->symbol,
            $event->action,
            $event->side,
        ]));

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => $event->id,
            'type' => 'alert',
            'name' => 'alert_ignored',
            'description' => trim(
                'Duplicate webhook attempt ignored'
                . ($alertId ? ' [alert_id: ' . $alertId . ']' : '')
                . ($signal !== '' ? ' [' . $signal . ']' : '')
                . '. Reused webhook event #' . $event->id . '.'
            ),
            'pnl' => null,
        ]);
    }

    protected function timestampFreshnessError(array $payload): ?string
    {
        $rawTimestamp = trim((string) ($payload['timestamp'] ?? ''));

        if ($rawTimestamp === '') {
            return null;
        }

        $parsedTimestamp = strtotime($rawTimestamp);

        if ($parsedTimestamp === false) {
            return 'Invalid "timestamp" value in webhook.';
        }

        $allowedSkewSeconds = max(0, $this->settings->int('webhook_timestamp_max_skew_seconds'));

        if ($allowedSkewSeconds <= 0) {
            return null;
        }

        return abs(now()->timestamp - $parsedTimestamp) > $allowedSkewSeconds
            ? 'Webhook Error: Expired webhook timestamp.'
            : null;
    }

    protected function pauseAfterRepeatedFailures(Bot $bot): void
    {
        $limit = $this->settings->int('auto_pause_after_failures');

        if ($limit <= 0) {
            return;
        }

        $statuses = BotWebhookEvent::query()
            ->where('bot_id', $bot->id)
            ->latest()
            ->limit($limit)
            ->pluck('status');

        if ($statuses->count() === $limit && $statuses->every(fn ($status) => $status === BotWebhookEvent::STATUS_FAILED)) {
            $bot->forceFill(['status' => 0])->save();
        }
    }

    protected function recordInvalidTokenAttempt(Request $request, string $token, bool $legacyRoute): void
    {
        $payload = $request->json()->all() ?: $request->all();
        $webhookId = trim((string) ($payload['webhook_id'] ?? ''));

        if ($webhookId === '') {
            return;
        }

        $bot = Bot::query()
            ->whereRaw('LOWER(webhook_id) = ?', [strtolower($webhookId)])
            ->first();

        if (!$bot) {
            return;
        }

        $symbol = $this->normalizeSymbolValue(
            (string) ($payload['symbol'] ?? $payload['ticker'] ?? $bot->symbol),
            $bot
        );
        $routeType = $legacyRoute ? 'legacy' : 'primary';

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => 'Rejected webhook attempt: Invalid webhook token on '
                . $routeType
                . ' route [symbol: '
                . strtoupper($symbol)
                . ', webhook_id: '
                . $webhookId
                . ', request_ip: '
                . trim((string) $request->ip())
                . '].',
            'pnl' => null,
        ]);
    }
}
