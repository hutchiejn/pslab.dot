<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ScriptAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Validator;

class SubscriptionController extends Controller
{
    protected $scriptAccessService;

    public function __construct(ScriptAccessService $scriptAccessService)
    {
        $this->scriptAccessService = $scriptAccessService;
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $unviewedSubscriptions = Subscription::where('is_viewed', 0)->get();
        if ($unviewedSubscriptions->count() > 0) {
            foreach ($unviewedSubscriptions as $unviewedSubscription) {
                $unviewedSubscription->is_viewed = true;
                $unviewedSubscription->save();
            }
        }
        $users = User::where('status', 1)->with('subscription')->get();
        $plans = Plan::all();
        $activeSubscriptions = Subscription::active()->with(['user.tradingview_usernames', 'plan'])->get();
        $expiredSubscriptions = Subscription::expired()->with(['user.tradingview_usernames', 'plan'])->get();
        $canceledSubscriptions = Subscription::cancelled()->with(['user.tradingview_usernames', 'plan'])->get();
        return view('admin.subscriptions.index', [
            'users' => $users,
            'plans' => $plans,
            'activeSubscriptions' => $activeSubscriptions,
            'expiredSubscriptions' => $expiredSubscriptions,
            'canceledSubscriptions' => $canceledSubscriptions,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return abort(404);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user' => ['required', 'integer'],
            'plan' => ['required', 'integer'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }
        $user = User::where('id', $request->user)->with('subscription')->firstOrFail();
        if ($user->isSubscribed()) {
            toastr()->error(admin_lang('User already subscribed'));
            return back();
        }
        $plan = Plan::find($request->plan);
        if (is_null($plan)) {
            toastr()->error(admin_lang('Plan not exists'));
            return back();
        }
        $expiry_at = addPlanInterval(Carbon::now(), (int) $plan->interval);
        $createSubscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'expiry_at' => $expiry_at,
            'bot_limits_enforce_after' => null,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
            'is_viewed' => 1,
            'subscription_source' => Subscription::SOURCE_MANUAL,
        ]);
        if ($createSubscription) {
            // Synchronize script access after subscription creation
            try {
                $this->scriptAccessService->synchronizeWithSubscription($user->id);
            } catch (\Exception $e) {
                \Log::error('Failed to synchronize script access after subscription creation', [
                    'user_id' => $user->id,
                    'subscription_id' => $createSubscription->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            toastr()->success(admin_lang('Added successfully'));
            return back();
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Subscription  $subscription
     * @return \Illuminate\Http\Response
     */
    public function show(Subscription $subscription)
    {
        return abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Subscription  $subscription
     * @return \Illuminate\Http\Response
     */
    public function edit(Subscription $subscription)
    {
        $plans = Plan::all();
        return view('admin.subscriptions.edit', ['subscription' => $subscription, 'plans' => $plans]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Subscription  $subscription
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Subscription $subscription)
    {
        $validator = Validator::make($request->all(), [
            'status' => ['required', 'boolean'],
            'plan' => ['required', 'integer'],
            'generated_images' => ['required', 'integer', 'min:0'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }
        $plan = Plan::findOrFail($request->plan);
        $expiry_at = Carbon::parse($request->expiry_at);
        $payload = [
            'plan_id' => $plan->id,
            'expiry_at' => $expiry_at,
            'status' => $request->status,
            'generated_images' => $request->generated_images,
            'bot_limits_enforce_after' => null,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ];

        if ((int) $request->status === Subscription::STATUS_ACTIVE) {
            $payload['about_to_expire_reminder'] = false;
            $payload['expired_reminder'] = false;

            foreach ([
                'overdue_started_at',
                'grace_ends_at',
                'expired_at',
                'expired_reason',
                'expired_admin_notified_at',
            ] as $column) {
                if (Subscription::hasLifecycleColumn($column)) {
                    $payload[$column] = null;
                }
            }
        }

        $updateSubscription = $subscription->update($payload);
        if ($updateSubscription) {
            if ((int) $request->status === Subscription::STATUS_ACTIVE) {
                deleteAdminNotification(route('admin.subscriptions.edit', $subscription->id));
            }

            // Synchronize script access after subscription update
            try {
                $this->scriptAccessService->synchronizeWithSubscription($subscription->user_id);
            } catch (\Exception $e) {
                \Log::error('Failed to synchronize script access after subscription update', [
                    'user_id' => $subscription->user_id,
                    'subscription_id' => $subscription->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            toastr()->success(admin_lang('Updated successfully'));
            return back();
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Subscription  $subscription
     * @return \Illuminate\Http\Response
     */
    public function destroy(Subscription $subscription)
    {
        $userId = $subscription->user_id;
        
        $subscription->delete();
        
        // Synchronize script access after subscription deletion
        try {
            $this->scriptAccessService->synchronizeWithSubscription($userId);
        } catch (\Exception $e) {
            \Log::error('Failed to synchronize script access after subscription deletion', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);
        }
        
        toastr()->success(admin_lang('Deleted successfully'));
        return back();
    }
}
