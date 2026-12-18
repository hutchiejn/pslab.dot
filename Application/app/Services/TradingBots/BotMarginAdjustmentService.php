<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;

class BotMarginAdjustmentService
{
    public function __construct(
        private ExchangeManager $exchangeManager,
        private BotInitialMarginHistoryService $initialMarginHistoryService,
        private BotPlanAccessService $planAccessService,
        private BotMarginModeService $marginModes
    ) {
    }

    public function addByPercentage(Bot $bot, float $percentage, bool $isChildPropagation = false): array
    {
        $bot->loadMissing('exchangeApiKey', 'activePosition', 'user.subscription.plan');

        if ($percentage <= 0 || $percentage > 100) {
            return $this->fail($bot, 'add_margin_failed', 'Add margin percentage must be between 0.01 and 100.');
        }

        if (!$bot->isActive()) {
            return $this->fail($bot, 'add_margin_ignored', 'Bot must be active before adding position margin.', 'ignored');
        }

        if ($bot->isAwaitingFlat()) {
            return $this->fail($bot, 'add_margin_ignored', 'Bot is awaiting flat confirmation. Margin cannot be added yet.', 'ignored');
        }

        if (BotMarketTypeResolver::isSpotBot($bot)) {
            return $this->fail($bot, 'add_margin_unsupported', 'Spot bots do not support manual position margin.', 'ignored');
        }

        if ($this->marginModes->requiresReview($bot)) {
            return $this->fail($bot, 'add_margin_ignored', $this->marginModes->legacyReviewMessage(), 'ignored');
        }

        if ($bot->usesCrossMargin()) {
            return $this->fail($bot, 'add_margin_unsupported', $this->marginModes->isolatedAddMarginOnlyMessage(), 'ignored');
        }

        $position = $bot->activePosition;

        if (!$position) {
            return $this->fail($bot, 'add_margin_ignored', 'No active position is open for this bot.', 'ignored');
        }

        if (!$bot->exchangeApiKey) {
            return $this->fail($bot, 'add_margin_failed', 'This bot has no connected Exchange API key.');
        }

        $currentMargin = $this->initialMarginHistoryService->currentPositionAmount($bot, $position);
        $amount = round($currentMargin * ($percentage / 100), 8);

        if ($currentMargin <= 0 || $amount <= 0) {
            return $this->fail($bot, 'add_margin_failed', 'Calculated margin amount is too small.');
        }

        $marginAfter = round($currentMargin + $amount, 8);
        $marginLimit = $bot->user ? $this->planAccessService->marginLimitForUser($bot->user) : null;

        if (!is_null($marginLimit) && $marginAfter > $marginLimit + 0.00000001) {
            return $this->fail(
                $bot,
                'add_margin_limit_exceeded',
                'This add margin would raise the bot margin to '
                    . $this->money($marginAfter)
                    . ' USDT, above your plan limit of '
                    . $this->money($marginLimit)
                    . ' USDT. Upgrade your plan to add more margin.'
            );
        }

        if ($restriction = $bot->executionCutoffRestriction() ?? $bot->entryExecutionLimitRestriction()) {
            return $this->fail($bot, 'add_margin_ignored', $restriction, 'ignored');
        }

        $adapter = $this->exchangeManager->forAccount($bot->exchangeApiKey);
        $response = $adapter->addPositionMargin(
            $bot->exchangeApiKey,
            $bot->symbol,
            $this->decimal($amount),
            $this->positionSide($position)
        );

        if (($response['ok'] ?? false) !== true) {
            return $this->fail(
                $bot,
                'add_margin_failed',
                $response['message'] ?? 'Exchange rejected the margin adjustment.'
            );
        }

        $this->recordPositionAdjustment($position, $percentage, $currentMargin, $amount, $response);

        $message = 'Added ' . $this->decimal($amount) . ' USDT margin (' . $this->decimal($percentage) . '%).';
        $this->recordHistory(
            $bot,
            $position,
            'add_margin_success',
            $message,
            $amount,
            $marginAfter,
            (float) $position->pnl
        );

        if (!$bot->is_child_bot && !$isChildPropagation) {
            app(BotCopyTradeExecutionService::class)->propagateToChildren($bot, 'add_margin', [
                'margin_percentage' => $percentage,
            ]);
        }

        return [
            'status' => 'success',
            'message' => $message,
            'amount' => $amount,
            'percentage' => $percentage,
        ];
    }

    private function recordPositionAdjustment(
        BotPosition $position,
        float $percentage,
        float $marginBefore,
        float $amount,
        array $response
    ): void {
        $openingData = $position->opening_data ?: [];
        $adjustments = $openingData['manual_margin_adjustments'] ?? [];

        if (!is_array($adjustments)) {
            $adjustments = [];
        }

        $adjustments[] = [
            'percentage' => $percentage,
            'amount' => $amount,
            'margin_before' => $marginBefore,
            'margin_after' => round($marginBefore + $amount, 8),
            'message' => $response['message'] ?? null,
            'exchange_response' => $response,
            'created_at' => now()->toIso8601String(),
        ];

        $openingData['manual_added_margin_total'] = round(
            (float) ($openingData['manual_added_margin_total'] ?? 0) + $amount,
            8
        );
        $openingData['manual_margin_adjustments'] = $adjustments;

        $position->update(['opening_data' => $openingData]);
    }

    private function positionSide(BotPosition $position): ?string
    {
        $type = strtolower((string) $position->type);

        if (in_array($type, ['long', 'short'], true)) {
            return $type;
        }

        return strtolower((string) $position->side) === 'sell' ? 'short' : 'long';
    }

    private function fail(Bot $bot, string $historyName, string $message, string $status = 'failed'): array
    {
        $this->recordHistory($bot, $bot->activePosition, $historyName, $message);

        return [
            'status' => $status,
            'message' => $message,
        ];
    }

    private function recordHistory(
        Bot $bot,
        ?BotPosition $position,
        string $name,
        string $message,
        ?float $amount = null,
        ?float $marginAfter = null,
        float $pnl = 0
    ): void {
        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position?->id,
            'type' => 'trade',
            'name' => $name,
            'description' => $message,
            'pnl' => $pnl,
            'amount' => $amount,
            'margin_after' => $marginAfter,
        ]);
    }

    private function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.') ?: '0';
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', ',');
    }
}
