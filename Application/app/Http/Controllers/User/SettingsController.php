<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\Billing\BillingSetupIntentRequest;
use App\Http\Requests\User\Billing\BillingSubscriptionActionRequest;
use App\Http\Requests\User\Billing\BillingUpdatePaymentMethodRequest;
use App\Models\Country;
use App\Models\Script;
use App\Models\TradingviewUsername;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TwoFactorTrustedDeviceService;
use App\Services\TwoFactorOtpService;
use App\Models\UserPlanPinescriptAccess;
use App\Services\AccountSubscriptionDisplayService;
use App\Services\PurchaseTrackingService;
use App\Services\StripeBillingService;
use App\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Session;

class SettingsController extends Controller
{
    public function __construct(
        protected TwoFactorOtpService $otpService,
        protected TwoFactorTrustedDeviceService $trustedDeviceService,
    ) {
    }
    public function index(UserTimezoneService $userTimezoneService)
    {
        $user = $this->user();

        return view('user.settings.index', [
            'user' => $user,
            'selectedTimezone' => $userTimezoneService->resolveForUser($user),
            'countryTimezoneMap' => $userTimezoneService->countryTimezoneMap(),
        ]);
    }

    public function detailsUpdate(Request $request, UserTimezoneService $userTimezoneService)
    {
        $validator = Validator::make($request->all(), [
            'avatar' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'firstname' => ['required', 'string', 'max:50'],
            'lastname' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users,email,' . $this->user()->id],
            'address_1' => ['required', 'string', 'max:255'],
            'address_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:150'],
            'state' => ['required', 'string', 'max:150'],
            'zip' => ['required', 'string', 'max:100'],
            'country' => ['required', 'integer', 'exists:countries,id'],
            'timezone' => ['nullable', 'string', 'timezone'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }
        $verify = (settings('actions')->email_verification_status && $this->user()->email != $request->email) ? 1 : 0;
        $country = Country::find($request->country);
        $address = [
            'address_1' => $request->address_1,
            'address_2' => $request->address_2,
            'city' => $request->city,
            'state' => $request->state,
            'zip' => $request->zip,
            'country' => $country->name,
        ];
        if ($request->has('avatar')) {
            if ($this->user()->avatar == 'images/avatars/default.png') {
                $avatar = imageUpload($request->file('avatar'), 'images/avatars/users/', '110x110');
            } else {
                $avatar = imageUpload($request->file('avatar'), 'images/avatars/users/', '110x110', null, $this->user()->avatar);
            }
        } else {
            $avatar = $this->user()->avatar;
        }
        $updateUser = $this->user()->update([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'email' => $request->email,
            'address' => $address,
            'timezone' => $userTimezoneService->resolveForCountry($country, $request->timezone),
            'avatar' => $avatar,
        ]);
        if ($updateUser) {
            if ($verify) {
                $this->user()->forceFill(['email_verified_at' => null])->save();
                $this->user()->sendEmailVerificationNotification();
            }
            toastr()->success(lang('Account details has been updated successfully', 'account'));
            return back();
        }
    }

    public function subscription(AccountSubscriptionDisplayService $accountSubscriptionDisplayService)
    {
        $user = $this->user();
        $accountSubscription = $accountSubscriptionDisplayService->buildForUser($user);

        return view('user.settings.subscription', [
            'user' => $user->fresh('subscription.plan'),
            'accountSubscriptionDisplay' => $accountSubscription['display'],
        ]);
    }

    public function billing(
        StripeBillingService $stripeBillingService,
        AccountSubscriptionDisplayService $accountSubscriptionDisplayService
    )
    {
        $user = $this->user();
        $billing = null;
        $billingError = null;
        $billingPublishableKey = null;
        $accountSubscription = $accountSubscriptionDisplayService->buildForUser($user);

        try {
            $billing = $stripeBillingService->getBillingOverview($user);
            if ($user->subscription && $user->subscription->isStripeManaged()) {
                $billingPublishableKey = $stripeBillingService->getPublishableKey();
            }
        } catch (\Throwable $e) {
            $billingError = $e->getMessage();
        }

        $recentTransactions = Transaction::where('user_id', $user->id)
            ->whereIn('status', [Transaction::STATUS_PAID, Transaction::STATUS_CANCELLED])
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        return view('user.settings.billing', [
            'user' => $user->fresh('subscription.plan'),
            'billing' => $billing,
            'billingError' => $billingError,
            'billingPublishableKey' => $billingPublishableKey,
            'recentTransactions' => $recentTransactions,
            'accountSubscriptionDisplay' => $accountSubscription['display'],
        ]);
    }

    public function manageBilling(Request $request, StripeBillingService $stripeBillingService)
    {
        $user = $this->user();
        $returnTo = (string) $request->input('return_to', 'billing');
        $returnRoute = match ($returnTo) {
            'dashboard' => 'user.dashboard.index',
            'subscription' => 'user.settings.subscription',
            'pricing' => 'pricing',
            default => 'user.settings.billing',
        };

        if (!$user->subscription || !$user->subscription->isStripeManaged()) {
            return redirect()->route($returnRoute);
        }

        try {
            $portalUrl = $stripeBillingService->createPortalSession($user, route($returnRoute));

            return redirect()->away($portalUrl);
        } catch (\Throwable $e) {
            toastr()->error($e->getMessage());

            return redirect()->route($returnRoute);
        }
    }

    public function billingSetupIntent(BillingSetupIntentRequest $request, StripeBillingService $stripeBillingService)
    {
        try {
            $setupIntent = $stripeBillingService->createSetupIntent($request->user());

            return response()->json([
                'clientSecret' => $setupIntent->client_secret,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function billingUpdatePaymentMethod(BillingUpdatePaymentMethodRequest $request, StripeBillingService $stripeBillingService)
    {
        try {
            $stripeBillingService->updateDefaultPaymentMethodFromSetupIntent($request->user(), $request->validated('setup_intent_id'));
            toastr()->success('Your payment method has been updated securely through Stripe.');
        } catch (\Throwable $e) {
            toastr()->error($e->getMessage());
        }

        return redirect()->route('user.settings.billing');
    }

    public function billingCancel(BillingSubscriptionActionRequest $request, StripeBillingService $stripeBillingService)
    {
        try {
            $stripeBillingService->cancelSubscriptionAtPeriodEnd($request->user()->subscription);
            toastr()->success('Your subscription will stay active until the end of the current billing period.');
        } catch (\Throwable $e) {
            toastr()->error($e->getMessage());
        }

        return redirect()->route('user.settings.billing');
    }

    public function billingResume(BillingSubscriptionActionRequest $request, StripeBillingService $stripeBillingService)
    {
        try {
            $stripeBillingService->resumeSubscription($request->user()->subscription);
            toastr()->success('Auto-renew has been restored successfully.');
        } catch (\Throwable $e) {
            toastr()->error($e->getMessage());
        }

        return redirect()->route('user.settings.billing');
    }

    public function access()
    {
        $user = $this->user();

        if (!($user->isSubscribed() && $user->subscription->isActive())) {
            abort(401);
        }

        $scripts = Script::whereIn('id', $user->subscription->getEffectivePlanFeatureIds('scripts'))->enabled()->orderBy('id', 'desc')->get();
        $tradingviewUsernames = TradingviewUsername::where('user_id', $user->id)->orderBy('id', 'desc')->get();
        
        // Calculate username limit variables
        $canAddUsername = $user->canAddUsername();
        $activeCount = $user->getActiveUsernameCount();
        $usernameLimit = $user->subscription->plan->getUsernameLimit();
        
        return view('user.settings.request-access', [
            'user' => $user,
            'tradingviewUsernames' => $tradingviewUsernames,
            'scripts' => $scripts,
            'canAddUsername' => $canAddUsername,
            'activeCount' => $activeCount,
            'usernameLimit' => $usernameLimit,
        ]);
    }

    public function getScriptAccess(Request $request)
    {
        $user = $this->user();

        if (!($user->isSubscribed() && $user->subscription->isActive())) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $usernameId = $request->get('username_id');
        
        $tradingviewUsername = TradingviewUsername::where('id', $usernameId)
            ->where('user_id', $user->id)
            ->first();

        if (!$tradingviewUsername) {
            return response()->json(['error' => 'Username not found'], 404);
        }

        // Get all scripts from user's plan
        $planScripts = Script::whereIn('id', $user->subscription->getEffectivePlanFeatureIds('scripts'))->enabled()->get();
        
        $scripts = [];
        foreach ($planScripts as $script) {
            // Check if there's an access record for this script
            $access = UserPlanPinescriptAccess::where('tradingview_username_id', $tradingviewUsername->id)
                ->where('script_id', $script->id)
                ->first();
            
            $status = 'pending';
            if ($access) {
                if ($access->isGranted()) {
                    $status = 'granted';
                } elseif ($access->isDeclined()) {
                    $status = 'declined';
                } elseif ($access->isRemoved()) {
                    $status = 'removed';
                }
            }
            
            $scripts[] = [
                'id' => $script->id,
                'name' => $script->name,
                'type_label' => $script->getTypeLabel(),
                'type_badge_class' => $script->getTypeBadgeClass(),
                'status' => $status,
                'view_url' => route('scripts.show', $script->slug),
                'chart_url' => tradingviewAffiliateUrl($script->chart_url),
                'tradingview_script_url' => tradingviewAffiliateUrl($script->tradingview_script_url)
            ];
        }

        return response()->json(['scripts' => $scripts]);
    }

    public function subscriptionSuccess($checkoutId, PurchaseTrackingService $purchaseTracking)
    {
        $user = $this->user();

        $transaction = Transaction::with(['gateway', 'plan'])
            ->where('checkout_id', $checkoutId)
            ->where('user_id', $user->id)
            ->first();

        if (is_null($transaction) || $transaction->isUnpaid() || $transaction->isCancelled()) {
            abort(404);
        }

        if (
            optional($transaction->gateway)->alias === 'stripe_checkout'
            && (!$transaction->isPaid() || !$user->isSubscribed() || !$user->subscription->isActive())
        ) {
            $sessionId = $transaction->stripe_checkout_session_id ?: $transaction->payment_id;

            if (!empty($sessionId) && str_starts_with($sessionId, 'cs_')) {
                try {
                    app(StripeBillingService::class)->synchronizeCheckoutSessionById($sessionId, $user->id);
                    $user->refresh();
                    $transaction->refresh();
                    $transaction->loadMissing(['gateway', 'plan']);
                } catch (\Throwable $e) {
                    \Log::warning('Stripe checkout success page fallback sync failed.', [
                        'checkout_id' => $checkoutId,
                        'transaction_id' => $transaction->id,
                        'session_id' => $sessionId,
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        abort_if($transaction->isCancelled(), 404);

        return response()->view('user.settings.subscription-success', [
            'user' => $user,
            'transaction' => $transaction,
            'confirmed' => $transaction->isPaid(),
            'purchase' => $purchaseTracking->payload($transaction),
            'trial' => $purchaseTracking->trialPayload($transaction),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function paymentHistory()
    {
        $transactions = Transaction::where('user_id', $this->user()->id)->whereIn('status', [2, 3])->orderbyDesc('id')->paginate(20);
        return view('user.settings.payment-history', ['transactions' => $transactions, 'user' => $this->user()]);
    }

    public function password()
    {
        return view('user.settings.password', ['user' => $this->user()]);
    }

    public function passwordUpdate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current-password' => ['required'],
            'new-password' => ['required', 'string', 'min:8', 'confirmed'],
            'new-password_confirmation' => ['required'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }
        if (!(Hash::check($request->get('current-password'), $this->user()->password))) {
            toastr()->error(lang('Your current password does not matches with the password you provided', 'passwords'));
            return back();
        }
        if (strcmp($request->get('current-password'), $request->get('new-password')) == 0) {
            toastr()->error(lang('New Password cannot be same as your current password. Please choose a different password', 'passwords'));
            return back();
        }
        $update = $this->user()->update([
            'password' => bcrypt($request->get('new-password')),
        ]);
        if ($update) {
            toastr()->success(lang('Account password has been changed successfully', 'account'));
            return back();
        }
    }

    public function towFactor()
    {
        $QR_Image = null;
        if (!$this->user()->google2fa_status) {
            $google2fa = app('pragmarx.google2fa');
            $secret = $this->user()->google2fa_secret;

            // Avoid regenerating the secret on every page load; that makes OTP verification
            // flaky (especially if the user refreshes/back() after an error).
            if (!$secret) {
                $secretKey = encrypt($google2fa->generateSecretKey());
                $this->user()->update(['google2fa_secret' => $secretKey]);
                $secret = $this->user()->google2fa_secret;
            }

            $QR_Image = $secret
                ? $google2fa->getQRCodeInline(settings('general')->site_name, $this->user()->email, $secret)
                : null;
        }
        return view('user.settings.2fa', ['user' => $this->user(), 'QR_Image' => $QR_Image]);
    }

    public function towFactorEnable(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                return $this->toastrResponse($request, 'error', $error);
            }
        }
        $result = $this->otpService->verify($this->user()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? lang('2FA needs to be reset. Please re-scan the QR code.', 'account')
                : lang('Invalid OTP code', 'account');
            return $this->toastrResponse($request, 'error', $message);
        }
        $update2FaStatus = User::where('id', $this->user()->id)->update(['google2fa_status' => true]);
        if ($update2FaStatus) {
            Session::put('2fa', $this->user()->id);
            $this->trustedDeviceService->trust($this->user());
            return $this->toastrResponse($request, 'success', lang('2FA Authentication has been enabled successfully', 'account'));
        }

    }

    public function towFactorDisable(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                return $this->toastrResponse($request, 'error', $error);
            }
        }
        $result = $this->otpService->verify($this->user()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? lang('2FA needs to be reset. Please contact support.', 'account')
                : lang('Invalid OTP code', 'account');
            return $this->toastrResponse($request, 'error', $message);
        }
        $update2FaStatus = User::where('id', $this->user()->id)->update(['google2fa_status' => false]);
        if ($update2FaStatus) {
            if ($request->session()->has('2fa')) {
                Session::forget('2fa');
            }
            $this->trustedDeviceService->forget();
            return $this->toastrResponse($request, 'success', lang('2FA Authentication has been disabled successfully', 'account'));
        }
    }

    public function setTradingViewUsername(Request $request) 
    {
        $validator = Validator::make($request->all(), [
            'tradingview_username' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{3,30}$/', 'unique:tradingview_usernames,username', 'max:100'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                return $this->toastrResponse($request, 'error', $error);
            }
        }

        $user = $this->user();

        if (!($user->isSubscribed() && $user->subscription->isActive())) {
            return $this->toastrResponse($request, 'error', lang('You must be subscribed before you can set TradingView username.', 'account'));
        }

        // Check username limit
        if (!$user->canAddUsername()) {
            return $this->toastrResponse($request, 'error', lang('You have reached the maximum number of usernames for this plan.', 'account'));
        }

        // Check if this username was previously used by this user
        $existingUsername = TradingviewUsername::where('user_id', $user->id)
            ->where('username', $request->tradingview_username)
            ->first();

        if ($existingUsername) {
            // If username already exists for this user, reactivate it
            if ($existingUsername->isApproved()) {
                return $this->toastrResponse($request, 'info', lang('This TradingView username is already active.', 'account'));
            }

            // Reactivate with pending status
            $existingUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
            return $this->toastrResponse($request, 'success', lang('TradingView username reactivated successfully.', 'account'));
        }

        TradingviewUsername::create([
            'username' => $request->tradingview_username,
            'user_id' => $user->id,
            'status' => TradingviewUsername::STATUS_PENDING
        ]);

        return $this->toastrResponse($request, 'success', lang('TradingView username added successfully.', 'account'));
    }

    protected function toastrResponse(Request $request, string $type, string $message)
    {
        if ($request->wantsJson()) {
            return response()->json([
                'status' => $type === 'info' ? 'ignored' : $type,
                'message' => $message,
            ]);
        }

        toastr()->{$type}($message);

        return back();
    }

    private function user()
    {
        return authUser();
    }
}
