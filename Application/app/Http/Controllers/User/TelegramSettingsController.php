<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UpdateTelegramNotificationPreferencesRequest;
use App\Services\Telegram\TelegramNotificationPreferences;
use App\Services\Telegram\TelegramNotificationRouter;
use App\Services\Telegram\TelegramPairingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TelegramSettingsController extends Controller
{
    public function index(
        Request $request,
        TelegramPairingService $pairingService,
        TelegramNotificationPreferences $preferences
    ): View
    {
        $connection = $request->user()->telegramConnection;

        return view('user.settings.telegram', [
            'connection' => $connection,
            'telegramAvailable' => $pairingService->isAvailable(),
            'notificationPreferenceLabels' => $preferences->labels(),
            'notificationPreferences' => $preferences->resolved($connection?->preferences),
        ]);
    }

    public function updatePreferences(
        UpdateTelegramNotificationPreferencesRequest $request
    ): RedirectResponse {
        $connection = $request->user()->telegramConnection;

        if (!$connection || !$connection->is_active) {
            toastr()->error('Connect Telegram before updating notification preferences.');

            return redirect()->route('user.settings.telegram');
        }

        $connection->update($request->notificationPreferences());
        toastr()->success('Telegram notification preferences updated.');

        return redirect()->route('user.settings.telegram');
    }

    public function connect(Request $request, TelegramPairingService $pairingService): RedirectResponse
    {
        if (!$pairingService->isAvailable()) {
            toastr()->error('Telegram connection is not configured.');

            return redirect()->route('user.settings.telegram');
        }

        return redirect()->away($pairingService->createPairingLink($request->user()));
    }

    public function disconnect(Request $request, TelegramPairingService $pairingService): RedirectResponse
    {
        $pairingService->disconnect($request->user());
        toastr()->success('Telegram disconnected.');

        return redirect()->route('user.settings.telegram');
    }

    public function test(Request $request, TelegramNotificationRouter $router): RedirectResponse
    {
        if (!$router->routeTest((int) $request->user()->getKey())) {
            toastr()->error('Connect Telegram and enable notifications before sending a test message.');

            return redirect()->route('user.settings.telegram');
        }

        toastr()->success('Telegram test message queued.');

        return redirect()->route('user.settings.telegram');
    }
}
