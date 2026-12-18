<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotWebhookEvent;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\Plan;
use App\Models\ScriptCategory;
use App\Models\UploadedFile;
use App\Models\User;
use App\Models\PublicBotSyntheticCopier;
use App\Services\TradingBots\AdminBotListService;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\PublicBotSyntheticCopierService;
use App\Services\TradingBots\SymbolService;
use App\Services\RichTextSanitizerService;
use App\Services\TradingBots\TradingViewBotHistoryImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TradingBotController extends Controller
{
    private array $imageMimeTypes = ['image/png', 'image/jpg', 'image/jpeg'];

    public function overview()
    {
        $stats = [
            'bots' => Bot::count(),
            'active_bots' => Bot::where('status', 1)->count(),
            'exchange_accounts' => ExchangeApiKey::count(),
            'events_today' => BotWebhookEvent::whereDate('created_at', today())->count(),
            'failed_orders_today' => BotHistory::whereDate('created_at', today())
                ->where('type', 'trade')
                ->where('name', 'like', '%failed')
                ->count(),
        ];

        $recentEvents = BotWebhookEvent::with('bot.user')->latest()->limit(10)->get();
        $recentOrders = BotHistory::with('bot.user')->where('type', 'trade')->latest()->limit(10)->get();

        return view('admin.bots.overview', compact('stats', 'recentEvents', 'recentOrders'));
    }

    public function bots(Request $request, AdminBotListService $botListService, BotSettingsService $settingsService)
    {
        $filters = [
            'status' => $botListService->normalizeStatus($request->query('status')),
            'mode' => $botListService->normalizeMode($request->query('mode')),
            'position' => $botListService->normalizePosition($request->query('position')),
            'order' => $botListService->normalizeOrder($request->query('order')),
            'symbol' => $botListService->normalizeSymbol($request->query('symbol')),
            'search' => $botListService->normalizeSearch($request->query('search')),
            'user' => $request->query('user'),
        ];

        $bots = $botListService->listBots($filters);
        $summary = $botListService->summaryForFilters($filters);
        $selectedUser = $request->filled('user')
            ? User::query()->find($request->integer('user'))
            : null;

        return view('admin.bots.index', [
            'bots' => $bots,
            'summary' => $summary,
            'statusOptions' => $botListService->statusOptions(),
            'modeOptions' => $botListService->modeOptions(),
            'positionOptions' => $botListService->positionOptions(),
            'orderOptions' => $botListService->orderOptions(),
            'activeFilters' => $filters,
            'showOpenPositionMetrics' => $botListService->showOpenPositionMetrics($filters),
            'selectedUser' => $selectedUser,
            'executionSettingsEditableForAll' => $settingsService->bool('execution_settings_editable'),
        ]);
    }

    public function publicMarketplace(Request $request)
    {
        $bots = Bot::query()
            ->with(['user', 'exchangeApiKey.exchange'])
            ->withCount('activeCopiers')
            ->where('is_child_bot', false)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->query('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('public_title', 'like', "%{$search}%")
                        ->orWhere('symbol', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($query) use ($search) {
                            $query->where('email', 'like', "%{$search}%")
                                ->orWhere('firstname', 'like', "%{$search}%")
                                ->orWhere('lastname', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('is_public')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.bots.public', compact('bots'));
    }

    public function editPublic(
        Bot $bot,
        TradingViewBotHistoryImportService $historyImporter,
        PublicBotSyntheticCopierService $syntheticCopierService
    ) {
        abort_if($bot->is_child_bot, 404);

        $uploadedFiles = UploadedFile::notExpired()->get();
        $categoryId = ScriptCategory::query()->value('id');
        $plans = Plan::query()
            ->orderBy('price')
            ->orderBy('interval')
            ->orderBy('name')
            ->get();
        $tradingViewHistory = $historyImporter->summary($bot);
        $tradingViewPerformance = $historyImporter->performanceSnapshot($bot);
        $syntheticCopiers = $syntheticCopierService->adminRows($bot);
        $syntheticCopierStartTrades = $syntheticCopierService->startTradeOptions($bot);
        $syntheticCopierAvailableStartCount = $syntheticCopierService->availableStartTradeCount($bot);
        $syntheticCopierAvailableStartYearCounts = $syntheticCopierService->availableStartYearCounts($bot);
        $syntheticCopierExchanges = Exchange::query()
            ->where('is_visible', true)
            ->orderBy('name')
            ->get(['id', 'name', 'driver', 'vendor', 'market_type']);

        return view(
            'admin.bots.public-edit',
            compact(
                'bot',
                'uploadedFiles',
                'categoryId',
                'tradingViewHistory',
                'tradingViewPerformance',
                'plans',
                'syntheticCopiers',
                'syntheticCopierStartTrades',
                'syntheticCopierAvailableStartCount',
                'syntheticCopierAvailableStartYearCounts',
                'syntheticCopierExchanges'
            )
        );
    }

    public function updatePublic(
        Request $request,
        Bot $bot,
        RichTextSanitizerService $richTextSanitizer
    )
    {
        abort_if($bot->is_child_bot, 404);

        $data = $request->validate([
            'is_public' => ['nullable', 'boolean'],
            'public_title' => ['nullable', 'string', 'max:160'],
            'public_slug' => ['nullable', 'string', 'max:180', 'alpha_dash', 'unique:bots,public_slug,' . $bot->id],
            'public_description' => ['nullable', 'string'],
            'public_short_description' => ['nullable', 'string', 'max:200'],
            'public_seo_keywords' => ['nullable', 'string', 'max:500'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', 'string', 'max:255'],
            'public_access_scope' => ['required', 'string', 'in:all,selected'],
            'public_access_plan_ids' => ['exclude_unless:public_access_scope,selected', 'required', 'array', 'min:1'],
            'public_access_plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
            'preview_image' => ['nullable', 'string'],
            'screenshots' => ['nullable', 'array', 'max:8'],
            'screenshots.*' => ['string'],
            'remove_preview_image' => ['nullable', 'boolean'],
            'remove_screenshots' => ['nullable', 'boolean'],
        ]);

        $isPublic = $request->boolean('is_public');
        $title = trim((string) ($data['public_title'] ?? ''));

        if ($isPublic && $title === '') {
            throw ValidationException::withMessages([
                'public_title' => 'A public title is required when listing a bot.',
            ]);
        }

        $slugSource = ($data['public_slug'] ?? $title) ?: $bot->name;

        $payload = [
            'is_public' => $isPublic,
            'public_title' => $title ?: null,
            'public_slug' => $isPublic ? $this->uniquePublicSlug($slugSource, $bot) : $bot->public_slug,
            'public_description' => $richTextSanitizer->sanitize($data['public_description'] ?? null) ?: null,
            'public_short_description' => trim((string) ($data['public_short_description'] ?? '')) ?: null,
            'public_seo_keywords' => trim((string) ($data['public_seo_keywords'] ?? '')) ?: null,
            'public_features' => $this->featureLines($data['features'] ?? []),
            'public_access_plan_ids' => $data['public_access_scope'] === 'selected'
                ? collect($data['public_access_plan_ids'])
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all()
                : null,
        ];

        if ($request->boolean('remove_preview_image')) {
            $bot->deletePreviewImage();
            $payload['preview_image'] = null;
        }

        if (!$request->boolean('remove_preview_image') && $request->filled('preview_image')) {
            $payload['preview_image'] = $request->input('preview_image') === 'current'
                ? $bot->preview_image
                : $this->stagedImagePath($request->input('preview_image'), 'Preview image');
        }

        if ($request->boolean('remove_screenshots')) {
            $bot->deleteScreenshots();
            $payload['screenshots'] = null;
        }

        if (!$request->boolean('remove_screenshots') && $request->filled('screenshots')) {
            $payload['screenshots'] = $this->stagedScreenshotPaths($request->input('screenshots', []), $bot);
        }

        $bot->update($payload);

        toastr()->success($isPublic ? 'Bot listed publicly.' : 'Bot unlisted from marketplace.');

        $this->deleteUploadedFileRows($request);

        return redirect()->route('admin.trading-bots.public');
    }

    public function updatePublicMetricsVisibility(Request $request, Bot $bot)
    {
        abort_if($bot->is_child_bot, 404);

        $request->validate([
            'public_metrics_require_auth' => ['required', 'boolean'],
        ]);

        $requireAuth = $request->boolean('public_metrics_require_auth');

        $bot->update([
            'public_metrics_require_auth' => $requireAuth,
        ]);

        toastr()->success(
            $requireAuth
                ? 'Marketplace performance now requires sign-in.'
                : 'Marketplace performance is now visible to guests.'
        );

        return back();
    }
    public function importTradingViewHistory(
        Request $request,
        Bot $bot,
        TradingViewBotHistoryImportService $historyImporter
    ) {
        abort_if($bot->is_child_bot, 404);

        $request->validate([
            'tradingview_history' => [
                'required',
                'file',
                'mimes:xlsx,xls,csv',
                'max:15360',
            ],
        ]);

        try {
            $summary = $historyImporter->import(
                $bot,
                $request->file('tradingview_history'),
                auth('admin')->id()
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'tradingview_history' => 'The TradingView workbook could not be imported. Verify the workbook and try again.',
            ]);
        }

        toastr()->success(
            'Imported ' . $summary['count'] . ' TradingView historical trade(s).'
        );

        return redirect()->route('admin.trading-bots.public.edit', $bot);
    }

    public function clearTradingViewHistory(
        Bot $bot,
        TradingViewBotHistoryImportService $historyImporter
    ) {
        abort_if($bot->is_child_bot, 404);

        $deleted = $historyImporter->clear($bot);

        toastr()->success(
            $deleted > 0
                ? 'TradingView historical performance and its synthetic copiers cleared.'
                : 'No TradingView historical performance was stored.'
        );

        return redirect()->route('admin.trading-bots.public.edit', $bot);
    }

    public function storeSyntheticCopier(
        Request $request,
        Bot $bot,
        PublicBotSyntheticCopierService $syntheticCopierService
    ) {
        abort_if($bot->is_child_bot, 404);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'exchange_id' => ['required', 'integer', 'exists:exchanges,id'],
            'initial_margin' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'leverage' => ['required', 'integer', 'min:1', 'max:125'],
            'start_source_trade_number' => ['required', 'string', 'max:64'],
        ]);

        $syntheticCopierService->createFromImportedTrade($bot, $data);

        toastr()->success('Synthetic Marketplace copier added.');

        return redirect()->route('admin.trading-bots.public.edit', $bot);
    }

    public function storeRandomSyntheticCopiers(
        Request $request,
        Bot $bot,
        PublicBotSyntheticCopierService $syntheticCopierService
    ) {
        abort_if($bot->is_child_bot, 404);

        $data = $request->validate([
            'copier_count' => ['required', 'integer', 'min:1', 'max:250'],
            'start_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
        ]);

        $copiers = $syntheticCopierService->createRandomFromImportedTrades(
            $bot,
            (int) $data['copier_count'],
            isset($data['start_year']) ? (int) $data['start_year'] : null
        );

        toastr()->success($copiers->count().' random Synthetic Marketplace copier(s) generated.');

        return redirect()->route('admin.trading-bots.public.edit', $bot);
    }

    public function destroySyntheticCopier(
        Bot $bot,
        PublicBotSyntheticCopier $syntheticCopier
    ) {
        abort_if($bot->is_child_bot || $syntheticCopier->bot_id !== $bot->id, 404);

        $syntheticCopier->delete();
        toastr()->success('Synthetic Marketplace copier removed.');

        return redirect()->route('admin.trading-bots.public.edit', $bot);
    }

    public function unlistPublic(Bot $bot)
    {
        abort_if($bot->is_child_bot, 404);

        $bot->update(['is_public' => false]);
        toastr()->success('Bot unlisted from marketplace.');

        return back();
    }

    public function webhookLogs(Request $request)
    {
        $events = BotWebhookEvent::with('bot.user')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->when($request->filled('symbol'), fn ($query) => $query->where('symbol', strtoupper($request->symbol)))
            ->latest()
            ->paginate(20);

        return view('admin.bots.webhook-logs', compact('events'));
    }

    private function featureLines(array $values): ?array
    {
        $features = collect($values)
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $features ?: null;
    }

    private function uniquePublicSlug(string $value, Bot $bot): string
    {
        $base = Str::slug($value) ?: 'bot-' . $bot->id;
        $slug = $base;
        $counter = 2;

        while (Bot::where('public_slug', $slug)->whereKeyNot($bot->id)->exists()) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }

    private function stagedImagePath(string $fileId, string $field): string
    {
        $uploadedFile = UploadedFile::where('id', $fileId)->notExpired()->first();

        if (!$uploadedFile || !in_array($uploadedFile->mime_type, $this->imageMimeTypes, true)) {
            throw ValidationException::withMessages([
                'preview_image' => "{$field} must be an uploaded JPG or PNG file.",
            ]);
        }

        return $uploadedFile->path;
    }

    private function stagedScreenshotPaths(array $values, Bot $bot): array
    {
        $existing = $bot->screenshots ?? [];

        return collect($values)
            ->map(function ($value) use ($existing) {
                if (str_starts_with((string) $value, 'current_')) {
                    $index = (int) str_replace('current_', '', (string) $value);
                    return $existing[$index] ?? null;
                }

                return $this->stagedImagePath((string) $value, 'Screenshots');
            })
            ->filter()
            ->values()
            ->all();
    }

    private function deleteUploadedFileRows(Request $request): void
    {
        collect([$request->input('preview_image')])
            ->merge($request->input('screenshots', []))
            ->filter(fn ($value) => is_numeric($value))
            ->each(fn ($id) => UploadedFile::where('id', $id)->notExpired()->delete());
    }

    public function orderLogs(Request $request)
    {
        $orders = BotHistory::with(['bot.user', 'bot.exchangeApiKey', 'position'])
            ->where('type', 'trade')
            ->when($request->filled('status'), fn ($query) => $query->where('name', 'like', '%' . $request->status))
            ->latest()
            ->paginate(20);

        return view('admin.bots.order-logs', compact('orders'));
    }

    public function settings(BotSettingsService $settingsService, SymbolService $symbolService)
    {
        $botSettings = $settingsService->all();
        $symbols = $symbolService->all();
        $botTypeOptions = $settingsService->botTypeOptions(false);
        return view('admin.bots.settings', compact('botSettings', 'symbols', 'botTypeOptions'));
    }

    public function updateSettings(Request $request, BotSettingsService $settingsService, SymbolService $symbolService)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'global_kill_switch' => ['nullable', 'boolean'],
            'manual_test_payloads_enabled' => ['nullable', 'boolean'],
            'execution_settings_editable' => ['sometimes', 'boolean'],
            'webhook_ip_whitelist_enabled' => ['nullable', 'boolean'],
            'exchange_api_key_whitelist_ips' => ['nullable', 'string', 'max:1000'],
            'tradingview_allowed_cidrs' => ['nullable', 'string', 'max:5000'],
            'webhook_timestamp_max_skew_seconds' => ['nullable', 'integer', 'min:0'],
            'max_leverage' => ['required', 'integer', 'min:1', 'max:125'],
            'max_fixed_investment' => ['required', 'numeric', 'min:1'],
            'min_parent_margin' => ['sometimes', 'numeric', 'min:0.01', 'lte:max_fixed_investment'],
            'min_copier_margin' => ['sometimes', 'numeric', 'min:0.01', 'lte:max_fixed_investment'],
            'max_daily_orders' => ['required', 'integer', 'min:1'],
            'auto_pause_after_failures' => ['required', 'integer', 'min:1'],
            'new_symbols' => ['nullable', 'string', 'max:2000'],
            'symbols' => ['nullable', 'array'],
            'symbols.*.is_enabled' => ['nullable', 'boolean'],
            'bot_types' => ['nullable', 'array'],
            'bot_types.*.is_enabled' => ['nullable', 'boolean'],
        ]);

        $hasSymbolChanges = $request->has('symbols')
            || filled(trim((string) $request->input('new_symbols', '')));

        $symbols = $hasSymbolChanges
            ? $symbolService->syncFromSettings($request->input('symbols', []), $request->input('new_symbols'), (int) auth('admin')->id())
            : collect($settingsService->allowedSymbols())->map(function (string $name) {
                return (object) [
                    'name' => $name,
                    'is_enabled' => true,
                ];
            });
        $enabledBotTypes = $settingsService->syncBotTypes($request->input('bot_types', []));
        $data['allowed_symbols'] = $symbols
            ->where('is_enabled', true)
            ->map(function ($symbol) {
                $primary = strtoupper(trim((string) data_get($symbol, 'symbol')));

                if ($primary !== '') {
                    return $primary;
                }

                return strtoupper(trim((string) data_get($symbol, 'name')));
            })
            ->filter()
            ->unique()
            ->implode(',');
        $data['enabled_bot_types'] = implode(',', $enabledBotTypes);

        foreach ([
            'enabled',
            'global_kill_switch',
            'manual_test_payloads_enabled',
            'webhook_ip_whitelist_enabled',
        ] as $key) {
            $data[$key] = $request->boolean($key);
        }

        unset($data['new_symbols'], $data['symbols'], $data['bot_types']);

        if (!$settingsService->update($data)) {
            toastr()->error('Trading bot settings could not be saved.');

            return back()->withInput();
        }

        toastr()->success('Trading bot settings updated.');

        return back();
    }

    public function testingAccess(BotSettingsService $settingsService)
    {
        $botSettings = $settingsService->all();
        $testingUsers = User::query()
            ->select(['id', 'firstname', 'lastname', 'email'])
            ->orderBy('id', 'desc')
            ->limit(500)
            ->get();

        return view('admin.bots.testing-access', compact('botSettings', 'testingUsers'));
    }

    public function updateTestingAccess(Request $request, BotSettingsService $settingsService)
    {
        $data = $request->validate([
            'testing_user_allowlist_enabled' => ['nullable', 'boolean'],
            'testing_user_allowlist_ids' => ['nullable', 'array'],
            'testing_user_allowlist_ids.*' => ['required', 'integer', 'exists:users,id'],
            'exchange_development_stage_enabled' => ['nullable', 'boolean'],
            'exchange_development_stage_user_ids' => ['nullable', 'array'],
            'exchange_development_stage_user_ids.*' => ['required', 'integer', 'exists:users,id'],
        ]);

        $data['testing_user_allowlist_enabled'] = $request->boolean('testing_user_allowlist_enabled');
        $data['exchange_development_stage_enabled'] = $request->boolean('exchange_development_stage_enabled');

        $data['testing_user_allowlist_ids'] = collect($request->input('testing_user_allowlist_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        $data['exchange_development_stage_user_ids'] = collect($request->input('exchange_development_stage_user_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        if ($data['testing_user_allowlist_enabled'] && empty($data['testing_user_allowlist_ids'])) {
            throw ValidationException::withMessages([
                'testing_user_allowlist_ids' => 'Select at least one user when testing allowlist mode is enabled.',
            ]);
        }

        if ($data['exchange_development_stage_enabled'] && empty($data['exchange_development_stage_user_ids'])) {
            throw ValidationException::withMessages([
                'exchange_development_stage_user_ids' => 'Select at least one user when exchange development stage is enabled.',
            ]);
        }

        if (!$settingsService->update($data)) {
            toastr()->error('Testing access settings could not be saved.');

            return back()->withInput();
        }

        toastr()->success('Testing access settings updated.');

        return back();
    }

    public function updateExecutionSettingsAccess(Request $request, Bot $bot)
    {
        $request->validate(['execution_settings_editable' => ['required', 'boolean']]);
        $bot->execution_settings_editable = $request->boolean('execution_settings_editable');
        $bot->save();

        toastr()->success('Execution settings access saved.');

        return back();
    }

    public function pause(Bot $bot)
    {
        $bot->update(['status' => 0]);
        toastr()->success('Bot deactivated.');

        return back();
    }

    public function resume(Bot $bot, BotActivationService $activationService)
    {
        try {
            $bot = $activationService->activate($bot);
        } catch (ValidationException $e) {
            toastr()->error(collect($e->errors())->flatten()->first() ?: 'Unable to enable the bot.');

            return back()->withErrors($e->errors());
        }

        toastr()->success('Bot enabled.');

        return back();
    }
}
