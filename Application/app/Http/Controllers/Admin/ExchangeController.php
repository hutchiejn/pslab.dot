<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Services\Exchanges\ExchangeSettingsService;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Http\Request;

class ExchangeController extends Controller
{
    /**
     * Display a listing of exchanges.
     */
    public function index(ExchangeSettingsService $exchangeSettingsService)
    {
        $exchanges = Exchange::query()
            ->adminManageable()
            ->latest()
            ->paginate(20);

        $exchangeSettings = $exchanges->getCollection()
            ->mapWithKeys(fn (Exchange $exchange) => [
                $exchange->id => $exchangeSettingsService->forExchange($exchange),
            ]);

        return view('admin.exchanges.index', compact('exchanges', 'exchangeSettings'));
    }

    /**
     * Show the form for editing the specified exchange.
     */
    public function edit(Exchange $exchange)
    {
        return view('admin.exchanges.edit', compact('exchange'));
    }

    /**
     * Update the specified exchange in storage.
     */
    public function update(Request $request, Exchange $exchange)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'logo_url' => ['nullable', 'url', 'max:500'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $data['is_visible'] = $request->boolean('is_visible');

        $exchange->update($data);

        toastr()->success('Exchange updated successfully.');

        return redirect()->route('admin.exchanges.index');
    }

    public function enable(Exchange $exchange)
    {
        $exchange->update([
            'is_visible' => true,
        ]);

        toastr()->success('Exchange enabled successfully.');

        return redirect()->route('admin.exchanges.index');
    }

    public function disable(Exchange $exchange)
    {
        $exchange->update([
            'is_visible' => false,
        ]);

        toastr()->success('Exchange disabled successfully.');

        return redirect()->route('admin.exchanges.index');
    }

    /**
     * Show the settings page for the specified exchange.
     */
    public function settings(Exchange $exchange, ExchangeSettingsService $exchangeSettingsService)
    {
        $exchangeSettings = (object) $exchangeSettingsService->forExchange($exchange);
        $users = User::query()
            ->select(['id', 'firstname', 'lastname', 'email'])
            ->orderBy('email')
            ->get();

        return view('admin.exchanges.settings', compact('exchange', 'exchangeSettings', 'users'));
    }

    /**
     * Update the settings for the specified exchange.
     */
    public function updateSettings(Request $request, Exchange $exchange, ExchangeSettingsService $exchangeSettingsService)
    {
        $settings = $request->validate($exchangeSettingsService->validationRulesForExchange($exchange));

        foreach (['enabled', 'testnet_enabled', 'live_enabled', 'development_stage_enabled', 'retirement_email_enabled'] as $key) {
            $settings[$key] = $request->boolean($key);
        }

        $settings['development_stage_user_ids'] = collect($request->input('development_stage_user_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($settings['development_stage_enabled'] && empty($settings['development_stage_user_ids'])) {
            return back()
                ->withErrors([
                    'development_stage_user_ids' => 'Select at least one user when development stage is enabled.',
                ])
                ->withInput();
        }

        $settings['retirement_deadline_at'] = $this->normalizeRetirementDeadline(
            $request->input('retirement_deadline_at')
        );

        $normalizedNoticeDays = collect(explode(',', (string) ($settings['retirement_notice_days'] ?? '')))
            ->map(fn (string $value) => (int) trim($value))
            ->filter(fn (int $day) => $day >= 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->implode(',');

        $settings['retirement_notice_days'] = $normalizedNoticeDays !== ''
            ? $normalizedNoticeDays
            : implode(',', ExchangeSettingsService::RETIREMENT_NOTICE_DAY_OPTIONS);

        $settings = $this->applyRetirementModeGuard($exchange, $settings, $exchangeSettingsService);

        if (!$exchangeSettingsService->update($exchange, $settings)) {
            toastr()->error('Exchange settings could not be saved.');

            return back()->withInput();
        }

        toastr()->success('Exchange settings updated successfully.');

        return redirect()->route('admin.exchanges.settings', $exchange);
    }

    protected function applyRetirementModeGuard(
        Exchange $exchange,
        array $settings,
        ExchangeSettingsService $exchangeSettingsService
    ): array {
        $state = (string) ($settings['retirement_state'] ?? ExchangeSettingsService::RETIREMENT_STATE_ACTIVE);

        if ($state === ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) {
            return $settings;
        }

        $existing = $exchangeSettingsService->forExchange($exchange);
        $hasLiveAccounts = ExchangeApiKey::query()
            ->where('exchange_id', $exchange->id)
            ->where('is_live', true)
            ->exists();
        $hasTestnetAccounts = ExchangeApiKey::query()
            ->where('exchange_id', $exchange->id)
            ->where('is_live', false)
            ->exists();

        // Guard legacy toggles so retirement state controls lifecycle behavior.
        $settings['enabled'] = true;
        $settings['live_enabled'] = $hasLiveAccounts
            ? true
            : (bool) ($existing['live_enabled'] ?? $settings['live_enabled'] ?? false);
        $settings['testnet_enabled'] = $hasTestnetAccounts
            ? true
            : (bool) ($existing['testnet_enabled'] ?? $settings['testnet_enabled'] ?? false);

        return $settings;
    }

    protected function normalizeRetirementDeadline($rawValue): ?string
    {
        $rawValue = trim((string) $rawValue);

        if ($rawValue === '') {
            return null;
        }

        $hasExplicitTimezone = (bool) preg_match('/(?:Z|[+\-]\d{2}:\d{2})$/i', $rawValue);
        $resolvedTimezone = $this->adminSystemTimezone();

        $deadline = $hasExplicitTimezone
            ? Carbon::parse($rawValue)
            : Carbon::parse($rawValue, $resolvedTimezone);

        return $deadline->utc()->toIso8601String();
    }

    protected function adminSystemTimezone(): string
    {
        $timezone = trim((string) data_get(settings('general'), 'timezone', ''));

        return in_array($timezone, DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : config('app.timezone', 'UTC');
    }
}
