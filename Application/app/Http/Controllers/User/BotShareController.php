<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use App\Services\TradingBots\BotCopierDisplayService;
use App\Services\TradingBots\BotCopierLifecycleService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotShareService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotShareController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
                $user = authUser();
                if (!$user || $user->email !== $restrictedEmail) {
                    abort(404);
                }
            }

            return $next($request);
        });
    }

    public function index(
        Bot $bot,
        BotCopierDisplayService $copierDisplayService,
        BotPlanAccessService $planAccessService
    )
    {
        $user = authUser();

        if ((int) $bot->user_id !== (int) $user->id) {
            abort(404);
        }

        $shares = BotShare::withCount('activeCopiers')
            ->where('parent_bot_id', $bot->id)
            ->latest()
            ->get();

        $copiers = $copierDisplayService->copiersForParent($bot);
        $activeCopiersCount = BotCopier::where('parent_bot_id', $bot->id)->active()->count();

        $canShareBots = $planAccessService->allowsBotSharingForUser($user);

        return view('user.bots.shares', compact('bot', 'shares', 'copiers', 'activeCopiersCount', 'canShareBots'));
    }

    public function store(Request $request, Bot $bot, BotShareService $shareService)
    {
        $user = authUser();

        if ((int) $bot->user_id !== (int) $user->id) {
            abort(404);
        }

        if ($bot->is_child_bot) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Child bots cannot be shared.',
                ]);
            }

            toastr()->error('Child bots cannot be shared.');

            return back();
        }

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'max_copiers' => ['nullable', 'integer', 'min:1'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'allow_copier_multi_exchange' => ['nullable', 'boolean'],
        ]);

        $options = [];

        if (!empty($data['email'])) {
            $options['email'] = $data['email'];
        }

        if (!empty($data['max_copiers'])) {
            $options['max_copiers'] = (int) $data['max_copiers'];
        }

        if (!empty($data['expires_in_days'])) {
            $options['expires_at'] = now()->addDays((int) $data['expires_in_days']);
        }

        try {
            DB::transaction(function () use ($bot, $request, $shareService, $user, $options): void {
                $bot->update([
                    'allow_copier_multi_exchange' => $request->boolean('allow_copier_multi_exchange'),
                ]);
                $shareService->generateShareLink($bot, $user, $options);
            });
            $message = 'Share link created successfully.';

            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'success',
                    'message' => $message,
                ]);
            }

            toastr()->success($message);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Failed to create share link.',
                ], 422);
            }

            toastr()->error(collect($e->errors())->flatten()->first() ?: 'Failed to create share link.');

            return back()->withErrors($e->errors());
        }

        return back();
    }

    public function updateSettings(Request $request, Bot $bot)
    {
        $user = authUser();

        if ((int) $bot->user_id !== (int) $user->id || $bot->is_child_bot) {
            abort(404);
        }

        $request->validate([
            'allow_copier_multi_exchange' => ['required', 'boolean'],
        ]);

        $bot->update([
            'allow_copier_multi_exchange' => $request->boolean('allow_copier_multi_exchange'),
        ]);

        $message = 'Copier multi-exchange permission updated.';

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
            ]);
        }

        toastr()->success($message);

        return redirect(route('user.bots.show', $bot).'#bot-shares-pane');
    }

    public function destroy(Request $request, Bot $bot, BotShare $share, BotShareService $shareService)
    {
        $user = authUser();

        if ((int) $bot->user_id !== (int) $user->id) {
            abort(404);
        }

        if ((int) $share->parent_bot_id !== (int) $bot->id) {
            abort(404);
        }

        $shareService->revokeShareLink($share);

        $message = 'Share link deleted and all active copiers have been stopped.';
        $redirect = route('user.bots.show', $bot).'#bot-shares-pane';

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'redirect' => $redirect,
            ]);
        }

        toastr()->success($message);

        return redirect($redirect);
    }

    public function toggleCopier(
        Request $request,
        Bot $bot,
        BotCopier $copier,
        BotCopierLifecycleService $lifecycleService
    )
    {
        $user = authUser();

        if ((int) $bot->user_id !== (int) $user->id) {
            abort(404);
        }

        if ((int) $copier->parent_bot_id !== (int) $bot->id) {
            abort(404);
        }

        try {
            $result = $lifecycleService->toggle($bot, $copier);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Unable to update the copier.';

            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                ], 422);
            }

            toastr()->error($message);

            return back()->withErrors($e->errors());
        }

        $status = (string) ($result['status'] ?? 'error');
        $message = (string) ($result['message'] ?? 'Unable to update the copier.');

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $status,
                'message' => $message,
            ], $status === 'error' ? 409 : 200);
        }

        match ($status) {
            'success' => toastr()->success($message),
            'ignored' => toastr()->info($message),
            default => toastr()->error($message),
        };

        return back();
    }
}
