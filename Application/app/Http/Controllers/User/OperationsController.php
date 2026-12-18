<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotDemoVisibilityService;
use Illuminate\Http\Request;

class OperationsController extends Controller
{
    public function index(Request $request, SystemOperationsMonitorService $monitor)
    {
        $userId = (int) auth()->id();
        $cutoff = app(BotDemoVisibilityService::class)->cutoff(authUser());
        $botQuery = Bot::query()->where('user_id', $userId)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff));
        $selectedBot = null;
        $botHash = trim((string) $request->query('bot', ''));

        if ($botHash !== '') {
            $selectedBot = (clone $botQuery)
                ->where('hash', $botHash)
                ->firstOrFail(['id', 'hash', 'name', 'symbol']);
        }

        $bots = $botQuery
            ->orderBy('name')
            ->get(['id', 'hash', 'name', 'symbol']);

        return view('user.operations.index', array_merge(
            $monitor->userDashboard($userId, $selectedBot?->id, $cutoff),
            [
                'bots' => $bots,
                'selectedBot' => $selectedBot,
                'refreshedAt' => now(),
            ]
        ));
    }
}
