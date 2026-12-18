<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Engine;
use App\Models\Exchange;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Script;
use App\Services\PlanScriptChangeService;
use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use Illuminate\Http\Request;
use Validator;

class PlanController extends Controller
{
    protected PlanScriptChangeService $planScriptChangeService;
    protected BotPlanPolicyEnforcementService $botPlanPolicyEnforcementService;

    public function __construct(
        PlanScriptChangeService $planScriptChangeService,
        BotPlanPolicyEnforcementService $botPlanPolicyEnforcementService
    )
    {
        $this->planScriptChangeService = $planScriptChangeService;
        $this->botPlanPolicyEnforcementService = $botPlanPolicyEnforcementService;
    }

    public function index()
    {
        $dailyPlans = Plan::daily()->get();
        $monthlyPlans = Plan::monthly()->get();
        $yearlyPlans = Plan::yearly()->get();
        return view('admin.plans.index', [
            'dailyPlans' => $dailyPlans,
            'monthlyPlans' => $monthlyPlans,
            'yearlyPlans' => $yearlyPlans,
        ]);
    }

    public function create()
    {
        $scripts = Script::enabled()->get();
        $exchanges = Exchange::query()->selectable()->orderBy('name')->get();

        return view('admin.plans.create', [
            'scripts' => $scripts,
            'exchanges' => $exchanges,
        ]);
    }

    public function store(Request $request)
    {
        if (!$request->has('is_free')) {
            $activePaymentMethod = PaymentGateway::where('status', 1)->hasCurrency()->get();
            if (count($activePaymentMethod) < 1) {
                toastr()->error(admin_lang('No active payment method'))->info(admin_lang('Add your payment methods info before you start creating a plan'));
                return back()->withInput();
            }
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'short_description' => ['required', 'string', 'max:150'],
            'interval' => ['required', 'integer', 'min:1', 'max:3'],
            'price' => ['sometimes', 'required', 'numeric', 'regex:/^\d*(\.\d{2})?$/'],
            'expiration' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'scripts' => ['required', 'array'],
            'max_tradingview_usernames' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_active_bots' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_margin_per_bot' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'allow_bot_sharing' => ['nullable', 'boolean'],
            'multi_exchange_enabled' => ['nullable', 'boolean'],
            'max_exchanges_per_bot' => ['required_if:multi_exchange_enabled,1', 'integer', 'min:1', 'max:50'],
            'allowed_exchange_ids' => ['nullable', 'array'],
            'allowed_exchange_ids.*' => ['integer', 'exists:exchanges,id'],
            'stripe_product_id' => ['nullable', 'string', 'max:255'],
            'stripe_price_id' => ['nullable', 'string', 'max:255'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:' . Plan::MAX_TRIAL_DAYS],
            'is_visible' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        foreach ($request->scripts as $script) {
            $script = Script::where('id', $script)->enabled()->first();
            if (!$script) {
                toastr()->error(admin_lang('One of selected scripts are not active or enabled'));
                return back();
            }
        }

        if ($request->has('custom_features')) {
            foreach ($request->custom_features as $custom_feature) {
                if (empty($custom_feature['name'])) {
                    toastr()->error(admin_lang('Custom feature cannot be empty'));
                    return back()->withInput();
                }
            }
        }

        $isFree = $request->boolean('is_free');
        $isFeatured = $request->boolean('is_featured');
        $advertisements = $request->boolean('advertisements');
        $allowBotSharing = $request->boolean('allow_bot_sharing');
        $multiExchangeEnabled = $request->boolean('multi_exchange_enabled');
        $maxExchangesPerBot = $multiExchangeEnabled ? (int) $request->max_exchanges_per_bot : 1;

        if ($isFree) {
            $plan = Plan::free()->first();
            if ($plan) {
                toastr()->error(admin_lang('Free plan is already exists'));
                return back()->withInput();
            }
            $request->merge(['price' => 0]);
        }

        if (!$isFree && empty($request->stripe_price_id)) {
            toastr()->error(admin_lang('Stripe Price ID is required for paid plans'));
            return back()->withInput();
        }

        // Normalize script IDs to integers
        $scriptIds = array_map('intval', $request->scripts);
        $allowedExchangeIds = array_map('intval', (array) $request->input('allowed_exchange_ids', []));
        $allowedExchangeIds = array_values(array_unique($allowedExchangeIds));

        $plan = Plan::create([
            'name' => $request->name,
            'short_description' => $request->short_description,
            'interval' => $request->interval,
            'price' => $request->price,
            'stripe_product_id' => $isFree ? null : $request->stripe_product_id,
            'stripe_price_id' => $isFree ? null : $request->stripe_price_id,
            'trial_days' => $isFree ? 0 : (int) $request->trial_days,
            'is_visible' => $request->boolean('is_visible', true),
            'advertisements' => $advertisements,
            'scripts' => $scriptIds,
            'custom_features' => $request->custom_features,
            'is_free' => $isFree ? 1 : 0,
            'is_featured' => $isFeatured ? 1 : 0,
            'max_tradingview_usernames' => $request->max_tradingview_usernames,
            'max_active_bots' => $request->max_active_bots,
            'max_margin_per_bot' => $request->max_margin_per_bot,
            'allow_bot_sharing' => $allowBotSharing ? 1 : 0,
            'multi_exchange_enabled' => $multiExchangeEnabled,
            'max_exchanges_per_bot' => $maxExchangesPerBot,
            'allowed_exchange_ids' => $allowedExchangeIds,
        ]);

        if ($plan) {
            if ($isFeatured) {
                Plan::where([['id', '!=', $plan->id], ['interval', $plan->interval]])->update(['is_featured' => 0]);
            }
            toastr()->success(admin_lang('Created Successfully'));
            return redirect()->route('admin.plans.index');
        }
    }

    public function edit(Plan $plan)
    {
        $scripts = Script::enabled()->get();
        $exchanges = Exchange::query()->selectable()->orderBy('name')->get();

        return view('admin.plans.edit', [
            'plan' => $plan,
            'scripts' => $scripts,
            'exchanges' => $exchanges,
        ]);
    }

    public function update(Request $request, Plan $plan)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'short_description' => ['required', 'string', 'max:150'],
            'price' => ['sometimes', 'required', 'numeric', 'regex:/^\d*(\.\d{2})?$/'],
            'scripts' => ['required', 'array'],
            'max_tradingview_usernames' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_active_bots' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_margin_per_bot' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'allow_bot_sharing' => ['nullable', 'boolean'],
            'multi_exchange_enabled' => ['nullable', 'boolean'],
            'max_exchanges_per_bot' => ['required_if:multi_exchange_enabled,1', 'integer', 'min:1', 'max:50'],
            'allowed_exchange_ids' => ['nullable', 'array'],
            'allowed_exchange_ids.*' => ['integer', 'exists:exchanges,id'],
            'stripe_product_id' => ['nullable', 'string', 'max:255'],
            'stripe_price_id' => ['nullable', 'string', 'max:255'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:' . Plan::MAX_TRIAL_DAYS],
            'is_visible' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        foreach ($request->scripts as $script) {
            $script = Script::where('id', $script)->enabled()->first();
            if (!$script) {
                toastr()->error(admin_lang('one of selected scripts are not active or enabled'));
                return back();
            }
        }

        if ($request->has('custom_features')) {
            foreach ($request->custom_features as $custom_feature) {
                if (empty($custom_feature['name'])) {
                    toastr()->error(admin_lang('Custom feature cannot be empty'));
                    return back()->withInput();
                }
            }
        }

        $isFree = $request->boolean('is_free');
        $isFeatured = $request->boolean('is_featured');
        $advertisements = $request->boolean('advertisements');
        $allowBotSharing = $request->boolean('allow_bot_sharing');
        $multiExchangeEnabled = $request->boolean('multi_exchange_enabled');
        $maxExchangesPerBot = $multiExchangeEnabled ? (int) $request->max_exchanges_per_bot : 1;

        if ($isFree) {
            $freePlan = Plan::free()->first();
            if ($freePlan && $plan->id != $freePlan->id) {
                toastr()->error(admin_lang('Free plan is already exists'));
                return back()->withInput();
            }
            $request->merge(['price' => 0]);
        }

        if (!$isFree && empty($request->stripe_price_id)) {
            toastr()->error(admin_lang('Stripe Price ID is required for paid plans'));
            return back()->withInput();
        }

        // Normalize script IDs to integers
        $scriptIds = array_map('intval', $request->scripts);
        $allowedExchangeIds = array_map('intval', (array) $request->input('allowed_exchange_ids', []));
        $allowedExchangeIds = array_values(array_unique($allowedExchangeIds));
        // Store old scripts to detect changes
        $oldScriptIds = array_map('intval', $plan->scripts ?? []);
        // Store old custom feature names so removals can be grandfathered until renewal
        $oldCustomFeatureNames = collect($plan->custom_features ?? [])->pluck('name')->filter()->values()->all();
        $oldPolicy = [
            'max_active_bots' => $plan->max_active_bots,
            'max_margin_per_bot' => $plan->max_margin_per_bot,
            'allow_bot_sharing' => $plan->allowsBotSharing(),
            'allowed_exchange_ids' => $plan->getAllowedExchangeIds(),
        ];

        $update = $plan->update([
            'name' => $request->name,
            'short_description' => $request->short_description,
            'price' => $request->price,
            'stripe_product_id' => $isFree ? null : $request->stripe_product_id,
            'stripe_price_id' => $isFree ? null : $request->stripe_price_id,
            'trial_days' => $isFree ? 0 : (int) $request->input('trial_days', $plan->trial_days),
            'is_visible' => $request->boolean('is_visible', $plan->is_visible),
            'advertisements' => $advertisements,
            'scripts' => $scriptIds,
            'custom_features' => $request->custom_features,
            'is_free' => $isFree ? 1 : 0,
            'is_featured' => $isFeatured ? 1 : 0,
            'max_tradingview_usernames' => $request->max_tradingview_usernames,
            'max_active_bots' => $request->max_active_bots,
            'max_margin_per_bot' => $request->max_margin_per_bot,
            'allow_bot_sharing' => $allowBotSharing ? 1 : 0,
            'multi_exchange_enabled' => $multiExchangeEnabled,
            'max_exchanges_per_bot' => $maxExchangesPerBot,
            'allowed_exchange_ids' => $allowedExchangeIds,
        ]);

        if ($update) {
            if ($isFeatured) {
                Plan::where([['id', '!=', $plan->id], ['interval', $plan->interval]])->update(['is_featured' => 0]);
            }

            $newCustomFeatureNames = collect($plan->custom_features ?? [])->pluck('name')->filter()->values()->all();
            $removedCustomFeatureNames = array_values(array_diff($oldCustomFeatureNames, $newCustomFeatureNames));

            if ($scriptIds !== $oldScriptIds || !empty($removedCustomFeatureNames)) {
                $this->planScriptChangeService->handle(
                    $plan,
                    $oldScriptIds,
                    $scriptIds,
                    !empty($removedCustomFeatureNames) ? ['custom_features' => $removedCustomFeatureNames] : []
                );
            }

            $this->botPlanPolicyEnforcementService->scheduleForPlanPolicyChange(
                $plan,
                $oldPolicy,
                [
                    'max_active_bots' => $plan->max_active_bots,
                    'max_margin_per_bot' => $plan->max_margin_per_bot,
                    'allow_bot_sharing' => $plan->allowsBotSharing(),
                    'allowed_exchange_ids' => $plan->getAllowedExchangeIds(),
                ]
            );

            toastr()->success(admin_lang('Updated Successfully'));
            return back();
        }
    }

    public function destroy(Plan $plan)
    {
        if ($plan->subscriptions->count() > 0) {
            toastr()->error(admin_lang('Plan has subscriptions, you can delete them then delete the plan'));
            return back();
        }
        if ($plan->transactions->count() > 0) {
            toastr()->error(admin_lang('Plan has transactions, you can delete them then delete the plan'));
            return back();
        }
        $plan->delete();
        toastr()->success(admin_lang('Deleted successfully'));
        return back();
    }

}
