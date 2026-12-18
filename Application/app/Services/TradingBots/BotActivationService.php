<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class BotActivationService
{
    private ExchangeCapabilityService $exchangeCapabilities;
    private ExchangeOrderRulesService $orderRules;
    private BotPlanAccessService $planAccess;
    private BotExecutionTargetService $executionTargets;

    public function __construct(
        private ExchangeManager $exchangeManager,
        private BotSymbolReservationService $symbolReservations,
        private ExchangeSettingsService $exchangeSettings,
        ?BotPlanAccessService $planAccess = null,
        ?ExchangeCapabilityService $exchangeCapabilities = null,
        ?ExchangeOrderRulesService $orderRules = null,
        ?BotExecutionTargetService $executionTargets = null
    ) {
        $this->planAccess = $planAccess ?? new BotPlanAccessService();
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
        $this->orderRules = $orderRules ?? new ExchangeOrderRulesService($this->exchangeCapabilities);
        $this->executionTargets = $executionTargets ?? app(BotExecutionTargetService::class);
    }

    public function activate(Bot $bot, bool $enforceSymbolReservation = true, bool $syncExistingExchangePosition = true): Bot
    {
        if ($bot->currentExecutionTarget() === null && $bot->enabledExecutionTargets()->exists()) {
            $bot->loadMissing(['user', 'parentBot']);
            $accounts = $bot->enabledExecutionTargets()
                ->with('exchangeApiKey.exchange')
                ->get()
                ->pluck('exchangeApiKey')
                ->filter()
                ->values();
            $this->planAccess->assertExecutionTargetAccounts(
                $bot->user,
                $accounts,
                $bot->is_child_bot ? $bot->parentBot : null
            );

            foreach ($this->executionTargets->contextsFor($bot) as $targetBot) {
                $this->activate($targetBot, $enforceSymbolReservation, $syncExistingExchangePosition);
            }

            return $bot->fresh(['executionTargets.exchangeApiKey']);
        }

        try {
            return DB::transaction(function () use ($bot, $enforceSymbolReservation, $syncExistingExchangePosition) {
                $bot->loadMissing(['user', 'exchangeApiKey']);

                if (!$bot->exchangeApiKey || !$bot->user) {
                    throw ValidationException::withMessages([
                        'status' => 'Connected exchange API key is missing.',
                    ]);
                }

                $this->planAccess->assertCanRunAdditionalBot($bot->user, $bot);
                $this->planAccess->assertExchangeAllowed($bot->user, $bot->exchangeApiKey);

                $mode = $bot->exchangeApiKey->is_live
                    ? ExchangeSettingsService::MODE_LIVE
                    : ExchangeSettingsService::MODE_TESTNET;

                if (!$this->exchangeSettings->canExecuteInMode($bot->exchangeApiKey, $mode)) {
                    throw ValidationException::withMessages([
                        'status' => $this->exchangeSettings->executionDisabledMessage($bot->exchangeApiKey, $mode),
                    ]);
                }

                if ($enforceSymbolReservation) {
                    // SYMBOL_SCOPE_SERIALIZATION_V1
                    // Serialize competing activations on the durable exchange-account
                    // scope, then perform the authoritative active-symbol recheck
                    // before this transaction may set status = active.
                    $this->symbolReservations->lockMatchingAccountScope(
                        $bot->user,
                        $bot->exchangeApiKey,
                    );

                    $this->symbolReservations->assertSymbolAvailable(
                        $bot->user,
                        $bot->exchangeApiKey,
                        $bot->symbol,
                        $bot,
                        true
                    );
                }

                $activatedAt = $bot->isActive() && $bot->admin_activated_at
                    ? $bot->admin_activated_at
                    : now();

                $bot->forceFill([
                    'status' => 1,
                    'admin_activated_at' => $activatedAt,
                ])->save();

                if ($syncExistingExchangePosition && !$bot->is_child_bot) {
                    $this->syncExistingExchangePosition($bot);
                }

                return $bot->fresh();
            });
        } catch (Throwable $exception) {
            try {
                $this->recordActivationFailure($bot, $exception);
            } catch (Throwable) {
                // Activity instrumentation must never replace the activation failure.
            }

            throw $exception;
        }
    }

    public function syncExistingExchangePosition(Bot $bot, bool $requirePositionEvidence = false): void
    {
        if ($bot->currentExecutionTarget() === null) {
            $primaryExchangeApiKeyId = Bot::query()
                ->whereKey($bot->id)
                ->value('exchange_api_key_id');
            $primaryTarget = $bot->executionTargets()
                ->where('exchange_api_key_id', $primaryExchangeApiKeyId)
                ->first();

            if ($primaryTarget) {
                $bot = $bot->forExecutionTarget($primaryTarget);
            } elseif ($bot->executionTargets()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Unable to verify the exchange position because the primary execution target is missing.',
                ]);
            } else {
                $bot->unsetRelation('exchangeApiKey');
                $bot->loadMissing(['exchangeApiKey.exchange']);
            }
        }

        if ($bot->currentExecutionTarget() !== null) {
            $bot->exchangeApiKey?->loadMissing('exchange');
        }

        if (!$bot->exchangeApiKey) {
            throw ValidationException::withMessages([
                'status' => 'Connected exchange API key is missing.',
            ]);
        }

        if ($bot->activePosition()->exists()) {
            $this->persistPositionState($bot, [
                'bot_opened' => $bot->bot_opened ?? now(),
                'bot_closed' => null,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
            ]);

            return;
        }

        $adapter = $this->exchangeManager->forAccount($bot->exchangeApiKey);
        $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);

        if (($positionResponse['ok'] ?? true) === false) {
            throw ValidationException::withMessages([
                'status' => $this->exchangeFailureMessage(
                    'Unable to verify the current exchange position for ' . $bot->symbol . '.',
                    $positionResponse['message'] ?? null
                ),
            ]);
        }

        if ($requirePositionEvidence) {
            $quantity = data_get($positionResponse, 'data.normalized_position.quantity')
                ?? data_get($positionResponse, 'data.positionAmt')
                ?? data_get($positionResponse, 'data.baseAmount');
            if (($positionResponse['ok'] ?? false) !== true || !is_numeric($quantity) || !is_finite((float) $quantity)) {
                throw ValidationException::withMessages(['status' => 'The exchange did not return a verifiable position.']);
            }
        }

        $normalizedPosition = NormalizedExchangeData::positionFromResponse($positionResponse);
        $rawPositionAmount = is_numeric($normalizedPosition['quantity'] ?? null)
            ? (float) $normalizedPosition['quantity']
            : 0.0;
        $positionAmount = $rawPositionAmount;

        if ($this->exchangeCapabilities->isSpotBot($bot) && $positionAmount !== 0.0) {
            $mode = $bot->is_live ? 'live' : 'testnet';
            $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);

            $spotPrice = $this->orderRules->minNotional($symbolInfo) > 0
                ? $adapter->latestPrice($bot->symbol, $mode)
                : null;

            $positionAmount = $this->normalizeSpotPositionAmount(
                $positionAmount,
                $symbolInfo,
                is_numeric($spotPrice) ? (float) $spotPrice : null
            );
        }

        $wasAwaitingFlat = $bot->isAwaitingFlat();

        if ($positionAmount !== 0.0) {
            $inheritedPositionType = $this->determineInheritedPositionType($bot, $rawPositionAmount, $positionAmount);

            $this->persistPositionState($bot, [
                'bot_opened' => $bot->bot_opened ?? now(),
                'bot_closed' => null,
                'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
                'inherited_position_type' => $inheritedPositionType,
            ]);

            if (!$wasAwaitingFlat) {
                BotHistory::create([
                    'bot_id' => $bot->id,
                    'bot_execution_target_id' => $bot->executionTargetId(),
                    'bot_position_id' => null,
                    'type' => 'trade',
                    'name' => 'activation_sync_awaiting_flat',
                    'description' => 'Bot activation detected an already-open exchange position. New entry alerts are blocked until that position closes or the exchange is flat again.',
                    'pnl' => 0,
                ]);
            }

            return;
        }

        if ($wasAwaitingFlat) {
            $this->persistPositionState($bot, [
                'bot_opened' => null,
                'bot_closed' => now(),
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
            ]);

            return;
        }

        if ($bot->position_sync_state !== Bot::POSITION_SYNC_READY || $bot->inherited_position_type !== null) {
            $this->persistPositionState($bot, [
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
            ]);
        }
    }

    protected function persistPositionState(Bot $bot, array $state): void
    {
        $target = $bot->currentExecutionTarget();

        if ($target) {
            $target->forceFill($state)->save();
            $primaryExchangeApiKeyId = Bot::query()
                ->whereKey($bot->id)
                ->value('exchange_api_key_id');
            $bot->forceFill($state);

            if ((int) $target->exchange_api_key_id !== (int) $primaryExchangeApiKeyId) {
                $bot->syncOriginalAttributes(array_keys($state));

                return;
            }
        }

        Bot::query()->whereKey($bot->id)->update($state);
        $bot->forceFill($state)->syncOriginalAttributes(array_keys($state));
    }

    protected function exchangeFailureMessage(string $prefix, ?string $detail = null): string
    {
        $detail = trim((string) $detail);

        if ($detail === '') {
            return $prefix;
        }

        return $prefix . ' ' . $detail;
    }

    protected function recordActivationFailure(Bot $bot, Throwable $exception): void
    {
        $message = strtolower($exception->getMessage());
        $reason = match (true) {
            str_contains($message, 'position') && str_contains($message, 'exchange')
                => 'The current exchange position could not be verified.',
            str_contains($message, 'api key'), str_contains($message, 'exchange account')
                => 'The connected exchange account is unavailable or not permitted.',
            str_contains($message, 'plan'), str_contains($message, 'subscription')
                => 'The current subscription or plan does not allow activation.',
            str_contains($message, 'symbol')
                => 'The bot symbol is not available for activation.',
            default => 'Bot activation requirements were not met.',
        };

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $bot->executionTargetId(),
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'status',
            'name' => 'bot_activation_failed',
            'description' => $reason,
            'pnl' => 0,
        ]);
    }

    protected function normalizeSpotPositionAmount(
        float $positionAmount,
        array $symbolInfo,
        ?float $price = null
    ): float {
        if ($positionAmount === 0.0) {
            return 0.0;
        }

        $quantity = (float) $this->formatQuantity(abs($positionAmount), $symbolInfo);

        if ($quantity <= 0) {
            return 0.0;
        }

        if (
            $price !== null
            && $this->orderRules->isBelowMinimumNotional($quantity, $price, $symbolInfo)
        ) {
            return 0.0;
        }

        return $quantity;
    }

    protected function formatQuantity(float $quantity, array $symbolInfo): string
    {
        return $this->orderRules->formatQuantity($quantity, $symbolInfo);
    }

    protected function quantityFilter(array $symbolInfo): array
    {
        return $this->orderRules->quantityFilter($symbolInfo);
    }

    protected function decimalPlaces(string $stepSize): int
    {
        return $this->orderRules->decimalPlaces($stepSize);
    }

    protected function determineInheritedPositionType(Bot $bot, float $rawPositionAmount, float $normalizedPositionAmount): ?string
    {
        if ($this->exchangeCapabilities->isSpotBot($bot)) {
            return $normalizedPositionAmount !== 0.0 ? 'long' : null;
        }

        if ($rawPositionAmount > 0) {
            return 'long';
        }

        if ($rawPositionAmount < 0) {
            return 'short';
        }

        return null;
    }
}
