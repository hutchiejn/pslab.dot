<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CollectTopSymbols;
use App\Models\Exchange;
use App\Models\Symbol;
use App\Services\TradingBots\SymbolRankingService;
use App\Services\TradingBots\SymbolService;
use App\Services\TradingBots\SymbolStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SymbolController extends Controller
{
    public function index(Request $request, SymbolService $symbolService)
    {
        // Ensure each exchange has baseline symbols available for admin management.
        $exchanges = Exchange::selectable()->orderBy('name')->get();
        foreach ($exchanges as $exchange) {
            $symbolService->ensureExchangeDefaults($exchange);
        }

        $symbols = Symbol::with('exchange')
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where(function($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%')
                      ->orWhere('symbol', 'like', '%' . $request->search . '%');
                });
            })
            ->when($request->filled('exchange_id'), function ($query) use ($request) {
                $query->where('exchange_id', $request->exchange_id);
            })
            ->ranked()
            ->paginate(20);

        $scopeExchanges = Exchange::query()->orderBy('name')->get();

        return view('admin.bots.symbols.index', compact('symbols', 'exchanges', 'scopeExchanges'));
    }

    public function collect()
    {
        CollectTopSymbols::dispatch()->onConnection('database');

        toastr()->info(admin_lang('Top symbol collection requested. Check Admin Notifications for the result.'));
        return redirect()->route('admin.trading-bots.symbols.index');
    }

    public function create()
    {
        // Get only visible exchanges for symbol creation
        $exchanges = Exchange::selectable()->where('is_visible', true)->orderBy('name')->get();
        return view('admin.bots.symbols.create', compact('exchanges'));
    }

    public function store(Request $request, SymbolRankingService $rankingService)
    {
        $request->merge([
            'is_enabled' => $request->has('is_enabled') ? 1 : 0,
        ]);

        $data = $request->validate([
            'exchange_id' => 'required|exists:exchanges,id',
            'name' => 'required|string|max:100',
            'symbol' => 'required|string|max:50',
            'quantity_decimal' => 'required|integer|min:0',
            'quantity_min' => 'required|numeric|min:0',
            'price_decimal' => 'required|integer|min:0',
            'logo_url' => 'nullable|url|max:255',
            'ranking' => 'nullable|integer|min:1',
            'is_enabled' => 'nullable|boolean',
        ]);

        $data['ranking'] = $rankingService->defaultRankForPayload($data);

        Symbol::create($data);

        toastr()->success('Symbol created successfully.');
        return redirect()->route('admin.trading-bots.symbols.index');
    }

    public function edit($id)
    {
        $symbol = Symbol::findOrFail($id);
        // Get only visible exchanges for symbol editing
        $exchanges = Exchange::selectable()->where('is_visible', true)->orderBy('name')->get();
        return view('admin.bots.symbols.edit', compact('symbol', 'exchanges'));
    }

    public function update(Request $request, $id, SymbolRankingService $rankingService, SymbolStatusService $statusService)
    {
        $symbol = Symbol::findOrFail($id);
        
        $request->merge([
            'is_enabled' => $request->has('is_enabled') ? 1 : 0,
        ]);

        $data = $request->validate([
            'exchange_id' => 'required|exists:exchanges,id',
            'name' => 'required|string|max:100',
            'symbol' => 'required|string|max:50',
            'quantity_decimal' => 'required|integer|min:0',
            'quantity_min' => 'required|numeric|min:0',
            'price_decimal' => 'required|integer|min:0',
            'logo_url' => 'nullable|url|max:255',
            'ranking' => 'nullable|integer|min:1',
            'is_enabled' => 'nullable|boolean',
        ]);

        $data['ranking'] = $rankingService->defaultRankForPayload($data, $symbol);

        $enabled = Arr::pull($data, 'is_enabled');
        DB::transaction(function () use ($symbol, $data, $enabled, $statusService) {
            $symbol->update($data);
            $this->changeSingle($symbol, (bool) $enabled, $statusService);
        });

        toastr()->success('Symbol updated successfully.');
        return redirect()->route('admin.trading-bots.symbols.index');
    }

    public function destroy($id)
    {
        $symbol = Symbol::findOrFail($id);
        $symbol->delete();
        toastr()->success('Symbol deleted successfully.');
        return back();
    }

    public function enable(Request $request, Symbol $symbol, SymbolStatusService $statusService)
    {
        $result = $this->changeSingle($symbol, true, $statusService);
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        toastr()->success('Symbol enabled successfully.');

        return back();
    }

    public function disable(Request $request, Symbol $symbol, SymbolStatusService $statusService)
    {
        $result = $this->changeSingle($symbol, false, $statusService);
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        toastr()->success('Symbol disabled successfully.');

        return back();
    }

    public function changeStatus(Request $request, SymbolStatusService $statusService)
    {
        $all = $request->input('scope') === 'all';
        $byExchange = $all && $request->input('exchange_scope') === 'exchange';
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'scope' => 'required|in:selected,all',
            'exchange_scope' => ['required', Rule::in($all ? ['all', 'spot', 'futures', 'exchange'] : ['exchange', 'matching'])],
            'exchange_id' => [$byExchange ? 'required' : 'prohibited', 'integer', 'exists:exchanges,id'],
            'ids' => [$all ? 'prohibited' : 'required', 'array', 'max:100'],
            'ids.*' => 'integer|min:1|distinct',
            'visible_ids' => 'sometimes|array|max:20',
            'visible_ids.*' => 'integer|min:1|distinct',
            'preview' => 'sometimes|boolean',
            'confirmed' => $all && !$request->boolean('preview') ? 'required|accepted' : 'prohibited',
            'expected_count' => 'sometimes|integer|min:0',
        ]);

        return response()->json($statusService->change($data, (int) auth('admin')->id()));
    }

    private function changeSingle(Symbol $symbol, bool $enabled, SymbolStatusService $statusService): array
    {
        return $statusService->change([
            'scope' => 'single',
            'exchange_scope' => 'exchange',
            'ids' => [$symbol->id],
            'enabled' => $enabled,
        ], (int) auth('admin')->id());
    }
}
