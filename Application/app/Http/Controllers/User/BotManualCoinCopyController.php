<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotPosition;
use App\Services\TradingBots\BotDemoVisibilityService;
use App\Services\TradingBots\BotManualCoinCopyExecutionService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BotManualCoinCopyController extends Controller
{
    private function copier(Bot $bot): BotCopier
    {
        abort_unless((int) $bot->user_id === (int) authUser()->id && $bot->is_child_bot, 404);
        abort_if(($restricted = env('BOT_SHOW_ONLY_EMAIL')) && authUser()->email !== $restricted, 404);
        return BotCopier::query()->where('child_bot_id', $bot->id)->where('copier_user_id', authUser()->id)->firstOrFail();
    }

    public function index(Bot $bot)
    {
        $copier = $this->copier($bot);
        $visibility = app(BotDemoVisibilityService::class);
        $cutoff = $visibility->cutoff(authUser());
        abort_unless($visibility->allowsBot($bot, $cutoff), 404);
        abort_unless(Schema::hasTable('bot_manual_coin_copy_grants'), 503);
        $grant = DB::table('bot_manual_coin_copy_grants')->where('copier_id', $copier->id)->first();
        $allocation = $grant ? \App\Models\BotManualCoinTarget::query()->find($grant->allocation_id) : null;
        $deliveries = DB::table('bot_manual_coin_copy_deliveries')->where('copier_id', $copier->id)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->latest('id')->limit(50)->get();
        $positions = BotPosition::query()->where('bot_id', $bot->id)->whereNotNull('manual_coin_target_id')
            ->when($cutoff, fn ($query) => $query->where(fn ($scope) => $scope->whereNull('price_exit')
                ->orWhereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff])))
            ->latest('id')->limit(50)->get();
        $ownerExits = DB::table('bot_manual_coin_copy_exits as exits')->join('bot_manual_coin_copy_cycles as cycles', 'cycles.id', '=', 'exits.cycle_id')
            ->join('bot_manual_coin_trade_intents as intents', 'intents.id', '=', 'exits.intent_id')->where('cycles.copier_id', $copier->id)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('bot_manual_coin_protection_orders as protection')
                    ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.id', '=', 'protection.attempt_id')
                    ->whereColumn('attempts.manual_coin_trade_intent_id', 'intents.id');
            })
            ->whereNotIn('intents.status', ['completed', 'cancelled'])->orderBy('exits.id')->get(['cycles.child_position_id', 'exits.request_id'])->keyBy('child_position_id');
        $protections = DB::table('bot_manual_coin_protection_configs')->whereIn('position_id', $positions->pluck('id'))
            ->get(['position_id', 'status', 'stop_loss_price', 'take_profit_price'])->keyBy('position_id');
        return view('user.bots.manual-coin-copy', compact('bot', 'copier', 'grant', 'allocation', 'deliveries', 'positions', 'ownerExits', 'protections'));
    }

    public function update(Request $request, Bot $bot, BotManualCoinCopyExecutionService $copy)
    {
        $copier = $this->copier($bot);
        $data = $request->validate(['operation' => ['required', 'in:configure,disable,process,close_position'],
            'authorize_demo_copy' => ['required', 'accepted'], 'margin_amount' => ['nullable', 'string', 'max:32'],
            'leverage' => ['nullable', 'integer', 'between:1,125'], 'cross_exchange_authorized' => ['nullable', 'boolean'],
            'delivery_id' => ['nullable', 'integer', 'min:1'], 'position_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'uuid']]);
        try {
            if ($data['operation'] === 'close_position') {
                $position = BotPosition::query()->where('bot_id', $bot->id)->whereKey($data['position_id'] ?? 0)->firstOrFail();
                return response()->json($copy->closeOwnedPosition($bot, $position, (int) authUser()->id, $data['idempotency_key'] ?? '', true));
            }
            if ($data['operation'] === 'configure') {
                return response()->json($copy->configure($copier, (int) authUser()->id, $data['margin_amount'] ?? '',
                    (int) ($data['leverage'] ?? 0), true, (bool) ($data['cross_exchange_authorized'] ?? false)));
            }
            if ($data['operation'] === 'disable') { return response()->json($copy->disable($copier, (int) authUser()->id)); }
            abort_unless(DB::table('bot_manual_coin_copy_deliveries')->where('id', $data['delivery_id'] ?? 0)->where('copier_id', $copier->id)->exists(), 404);
            return response()->json($copy->process((int) $data['delivery_id']));
        } catch (DomainException $error) { return response()->json(['message' => $error->getMessage(), 'retry_allowed' => false], 422); }
    }
}
