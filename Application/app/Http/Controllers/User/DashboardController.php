<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\GeneratedImage;
use App\Services\AccountSubscriptionDisplayService;
use App\Services\AffiliatePromotionService;
use App\Services\TradingBots\BotDemoVisibilityService;
use App\Services\TradingBots\UserBotDashboardMetricService;
use Illuminate\Http\Request;
use Validator;

class DashboardController extends Controller
{
    public function index(AccountSubscriptionDisplayService $accountSubscriptionDisplayService, UserBotDashboardMetricService $botMetricService)
    {
        $user = $this->user();

        $accountSubscription = $accountSubscriptionDisplayService->buildForUser($user);
        $user = $user->fresh(['subscription.plan', 'botDashboardMetric']);
        $accountSubscriptionDisplay = $accountSubscription['display'];
        $demoCutoff = app(BotDemoVisibilityService::class)->cutoff($user);
        $botDashboardMetric = $user->botDashboardMetric;
        $dashboardMetricReadOnly = $demoCutoff !== null || !$botDashboardMetric?->calculated_at
            || $botDashboardMetric->calculated_at->lt(now()->subMinutes(35))
            || (int) data_get($botDashboardMetric?->chart_data, 'equity_days', 0) < 365;
        if ($dashboardMetricReadOnly) {
            $botDashboardMetric = $demoCutoff
                ? $botMetricService->readOnlySnapshotForUser((int) $user->id, $demoCutoff)
                : $botMetricService->readOnlySnapshotForUser((int) $user->id);
        }

        $generatedImages = GeneratedImage::where('user_id', authUser()->id)
            ->notExpired();
        if (request()->has('search')) {
            $q = '%' . request()->input('search') . '%';
            $generatedImages->where('prompt', 'like', $q)
                ->orWhere('negative_prompt', 'like', $q);
        }
        $generatedImages = $generatedImages->orderByDesc('id')->paginate(20);
        $generatedImages->appends(['search' => request('search')]);
        $totalGeneratedImages = GeneratedImage::where('user_id', authUser()->id)->count();

        return view('user.gallery.index', [
            'user' => $user,
            'generatedImages' => $generatedImages,
            'totalGeneratedImages' => $totalGeneratedImages,
            'accountSubscriptionDisplay' => $accountSubscriptionDisplay,
            'botDashboardMetric' => $botDashboardMetric,
            'dashboardMetricReadOnly' => $dashboardMetricReadOnly,
            'tradingWorkspace' => $botMetricService->workspaceForUser($user),
            'featureChangesNotice' => $accountSubscription['pending_feature_changes_notice'] ?? null,
            'affiliatePromotion' => app(AffiliatePromotionService::class)->forDashboard($user),
        ]);
    }

    public function update(Request $request, $id)
    {
        $generatedImage = GeneratedImage::where('user_id', authUser()->id)->where('id', unhashid($id))->notExpired()->firstOrFail();
        $validator = Validator::make($request->all(), [
            'visibility' => ['required', 'integer', 'min:0', 'max:1'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                return jsonError($error);
            }
        }
        $generatedImage->update(['visibility' => $request->visibility]);
        toastr()->success(lang('Updated successfully', 'gallery'));
        return back();
    }

    public function destroy($id)
    {
        $generatedImage = GeneratedImage::where('user_id', authUser()->id)->where('id', unhashid($id))->notExpired()->firstOrFail();
        $generatedImage->deleteResources();
        $generatedImage->delete();
        toastr()->success(lang('Deleted successfully', 'gallery'));
        return redirect()->route('user.dashboard.index');
    }

    private function user()
    {
        return authUser();
    }
}
