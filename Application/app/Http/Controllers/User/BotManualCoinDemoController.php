<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinProtectionService;
use App\Services\TradingBots\BotManualCoinDemoExecutionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Explicit authenticated DEMO actions, separate from configuration and offline review endpoints. */
final class BotManualCoinDemoController extends Controller
{
    public function executeDemo(Request $request, Bot $bot, BotManualCoinTradeIntent $manualCoinTradeIntent,
        BotManualCoinDemoExecutionService $execution): JsonResponse
    {
        $this->assertOwner($bot, $manualCoinTradeIntent);
        $request->validate(['authorize_demo_post' => ['required', 'accepted']]);
        try {
            return response()->json($execution->execute($manualCoinTradeIntent, (int) authUser()->id, true), 202);
        } catch (DomainException $error) {
            return response()->json(['message' => $error->getMessage(), 'position_accounted' => false], 422);
        }
    }

    public function reconcileDemo(Bot $bot, BotManualCoinTradeIntent $manualCoinTradeIntent,
        BotManualCoinDemoExecutionService $execution): JsonResponse
    {
        $this->assertOwner($bot, $manualCoinTradeIntent);
        try {
            return response()->json($execution->reconcile($manualCoinTradeIntent, (int) authUser()->id));
        } catch (DomainException $error) {
            return response()->json(['message' => $error->getMessage(), 'retry_allowed' => false], 422);
        }
    }

    public function openDemoReversal(Request $request, Bot $bot, BotManualCoinTradeIntent $manualCoinTradeIntent,
        BotManualCoinDemoExecutionService $execution): JsonResponse
    {
        $this->assertOwner($bot, $manualCoinTradeIntent);
        $request->validate(['authorize_demo_post' => ['required', 'accepted']]);
        try {
            return response()->json($execution->openReversal($manualCoinTradeIntent, (int) authUser()->id, true), 202);
        } catch (DomainException $error) {
            return response()->json(['message' => $error->getMessage(), 'retry_allowed' => false], 422);
        }
    }

    private function assertOwner(Bot $bot, BotManualCoinTradeIntent $intent): void
    {
        abort_unless((int) $bot->user_id === (int) authUser()->id && (int) $intent->bot_id === (int) $bot->id, 404);
        abort_if($bot->is_child_bot, 403);
        abort_if(($restricted = env('BOT_SHOW_ONLY_EMAIL')) && authUser()->email !== $restricted, 404);
    }

    public function protection(Request $request, Bot $bot, BotPosition $position, BotManualCoinProtectionService $protection): JsonResponse
    {
        abort_unless((int) $bot->user_id === (int) authUser()->id && (int) $position->bot_id === (int) $bot->id, 404);
        abort_if(($restricted = env('BOT_SHOW_ONLY_EMAIL')) && authUser()->email !== $restricted, 404);
        $data = $request->validate(['operation' => ['required', 'in:configure,sync,disable'],
            'authorize_protection' => ['required', 'accepted'],
            'stop_loss_price' => ['nullable', 'string', 'max:32'], 'take_profit_price' => ['nullable', 'string', 'max:32']]);
        try {
            return response()->json(match ($data['operation']) {
                'configure' => $protection->configure($position, (int) authUser()->id, $data['stop_loss_price'] ?? null, $data['take_profit_price'] ?? null, true),
                'disable' => $protection->disable($position, (int) authUser()->id, true),
                'sync' => $protection->sync((int) $position->id, (int) authUser()->id),
            });
        } catch (DomainException $error) { return response()->json(['message' => $error->getMessage(), 'retry_allowed' => false], 422); }
    }
}
