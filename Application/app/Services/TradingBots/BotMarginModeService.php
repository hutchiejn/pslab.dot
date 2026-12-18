<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Validation\ValidationException;

class BotMarginModeService
{
    public function __construct(
        private ExchangeManager $exchangeManager,
        ?ExchangeCapabilityService $exchangeCapabilities = null
    ) {
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
    }

    private ExchangeCapabilityService $exchangeCapabilities;

    public function normalize(?string $marginMode): ?string
    {
        $normalized = strtolower(trim((string) $marginMode));

        return in_array($normalized, Bot::MARGIN_MODES, true)
            ? $normalized
            : null;
    }

    public function normalizeForAccount(?string $marginMode, ExchangeApiKey $account): ?string
    {
        if ($this->exchangeCapabilities->isSpotAccount($account)) {
            return null;
        }

        return $this->normalize($marginMode);
    }

    public function requiresSelectionForAccount(ExchangeApiKey $account): bool
    {
        return !$this->exchangeCapabilities->isSpotAccount($account);
    }

    public function requiresReview(Bot $bot): bool
    {
        return !$this->exchangeCapabilities->isSpotBot($bot)
            && !$bot->hasReviewedMarginMode();
    }

    public function legacyReviewMessage(): string
    {
        return 'This futures bot needs margin mode review. Open Edit Bot, choose isolated or cross, then save before it can place new trades.';
    }

    public function isolatedAddMarginOnlyMessage(): string
    {
        return 'Manual per-position margin top-up is only available for isolated futures bots in this app.';
    }

    public function assertReviewedForTrading(Bot $bot): void
    {
        if (!$this->requiresReview($bot)) {
            return;
        }

        throw ValidationException::withMessages([
            'margin_mode' => $this->legacyReviewMessage(),
        ]);
    }

    public function assertCanChange(Bot $bot, ?string $requestedMarginMode): void
    {
        $requested = $this->normalize($requestedMarginMode);
        $current = $this->normalize($bot->margin_mode);

        if ($requested === $current) {
            return;
        }

        $state = $this->editabilityState($bot);

        if ($state['editable']) {
            return;
        }

        throw ValidationException::withMessages([
            'margin_mode' => (string) ($state['message'] ?? 'Margin mode can only be changed when the bot is flat.'),
        ]);
    }

    public function editabilityState(Bot $bot): array
    {
        if ($this->exchangeCapabilities->isSpotBot($bot)) {
            return [
                'editable' => true,
                'message' => null,
                'reason' => 'spot',
            ];
        }

        if ($bot->activePosition()->exists()) {
            return [
                'editable' => false,
                'message' => 'Margin mode can only be changed while the bot has no active tracked position.',
                'reason' => 'local_position_open',
            ];
        }

        if ($bot->isAwaitingFlat()) {
            return [
                'editable' => false,
                'message' => 'Margin mode cannot be changed while the bot is awaiting flat confirmation from an inherited position.',
                'reason' => 'awaiting_flat',
            ];
        }

        if (!$bot->exchangeApiKey) {
            return [
                'editable' => false,
                'message' => 'Margin mode cannot be changed because this bot has no connected Exchange API key.',
                'reason' => 'missing_account',
            ];
        }

        $adapter = $this->exchangeManager->forAccount($bot->exchangeApiKey);
        $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);

        if (($positionResponse['ok'] ?? true) === false) {
            return [
                'editable' => false,
                'message' => 'Unable to verify that the live exchange position is flat right now. Try again after the exchange connection is healthy.',
                'reason' => 'exchange_check_failed',
            ];
        }

        $normalizedPosition = NormalizedExchangeData::positionFromResponse($positionResponse);
        $positionQuantity = is_numeric($normalizedPosition['quantity'] ?? null)
            ? (float) $normalizedPosition['quantity']
            : 0.0;

        if ($positionQuantity !== 0.0) {
            return [
                'editable' => false,
                'message' => 'Margin mode can only be changed while the live exchange position is flat.',
                'reason' => 'exchange_position_open',
            ];
        }

        return [
            'editable' => true,
            'message' => null,
            'reason' => 'flat',
        ];
    }
}
