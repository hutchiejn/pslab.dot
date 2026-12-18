<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Services\TradingBots\BotDemoVisibilityService;
use App\Services\TradingBots\BotManualCoinTargetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BotManualCoinTargetController extends Controller
{
    public function __construct(private BotManualCoinTargetService $targets)
    {
        $this->middleware(function (Request $request, $next) {
            if (($restricted = env('BOT_SHOW_ONLY_EMAIL')) && authUser()?->email !== $restricted) {
                abort(404);
            }
            $bot = $request->route('bot');
            abort_unless($bot instanceof Bot && (int) $bot->user_id === (int) authUser()->id, 404);
            abort_if($bot->is_child_bot, 403);
            if (!authUser()->isSubscribed() || !authUser()->subscription?->isActive()) {
                return redirect()->route('pricing');
            }

            return $next($request);
        });
    }

    /** Dedicated configuration-only workspace; no exchange/API requests. */
    public function index(Bot $bot): View
    {
        $visibility = app(BotDemoVisibilityService::class);
        abort_unless($visibility->allowsBot($bot, $visibility->cutoff(authUser())), 404);

        $manualCoinTargets = $bot->manualCoinTargets()
            ->with('exchangeApiKey.exchange')
            ->orderBy('symbol')
            ->orderBy('exchange_api_key_id')
            ->limit(BotManualCoinTargetService::MAX_TARGETS_PER_BOT)
            ->get();
        $manualCoinAccounts = $this->targets->eligibleAccounts($bot);
        $manualCoinSymbolChoices = $this->targets->availableSymbolsForAccounts($manualCoinAccounts);

        return view('user.bots.manual-coins', compact(
            'bot', 'manualCoinTargets', 'manualCoinAccounts', 'manualCoinSymbolChoices'
        ));
    }

    public function store(Request $request, Bot $bot): RedirectResponse
    {
        $data = $request->validate([
            'exchange_api_key_id' => ['required', 'integer', 'min:1'],
            'symbol' => ['required', 'string', 'max:30'],
            'margin_amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'leverage' => ['required', 'integer', 'between:1,125'],
        ]);
        $this->targets->create($bot, $data);

        toastr()->success('Manual coin allocation saved (configuration only).');

        return redirect()->route('user.bots.manual-coins.index', $bot);
    }

    public function bulkStore(Request $request, Bot $bot): RedirectResponse
    {
        $data = $request->validate([
            'exchange_api_key_id' => ['required', 'integer', 'min:1'],
            'symbols' => ['required', 'array', 'min:1', 'max:50'],
            'symbols.*' => ['required', 'string', 'max:30', 'distinct'],
            'margin_amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'leverage' => ['required', 'integer', 'between:1,125'],
        ]);
        $created = $this->targets->bulkCreate($bot, $data, $data['symbols']);

        toastr()->success($created->count() . ' manual coin allocation(s) saved (configuration only).');

        return redirect()->route('user.bots.manual-coins.index', $bot);
    }

    public function update(Request $request, Bot $bot, BotManualCoinTarget $manualCoinTarget): RedirectResponse
    {
        $data = $request->validate([
            'margin_amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'leverage' => ['required', 'integer', 'between:1,125'],
            'enabled' => ['required', 'boolean'],
        ]);
        $this->targets->update($bot, $manualCoinTarget, $data);

        toastr()->success('Manual coin allocation updated.');

        return redirect()->route('user.bots.manual-coins.index', $bot);
    }

    public function destroy(Bot $bot, BotManualCoinTarget $manualCoinTarget): RedirectResponse
    {
        $this->targets->delete($bot, $manualCoinTarget);

        toastr()->success('Manual coin allocation deleted.');

        return redirect()->route('user.bots.manual-coins.index', $bot);
    }
}
