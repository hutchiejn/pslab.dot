<?php

namespace App\Services;

use App\Http\Controllers\User\CheckoutController;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\AdminNotification;
use App\Models\StripeSetupIntentUsage;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use App\Services\PendingFeatureChangeService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stripe\BillingPortal\Session as BillingPortalSession;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Coupon as StripeCoupon;
use Stripe\Customer as StripeCustomer;
use Stripe\Event as StripeEvent;
use Stripe\Invoice as StripeInvoice;
use Stripe\PaymentMethod as StripePaymentMethod;
use Stripe\SetupIntent as StripeSetupIntent;
use Stripe\Stripe;
use Stripe\Subscription as StripeSubscriptionApi;
use Stripe\TestHelpers\TestClock as StripeTestClock;
use Stripe\TaxRate as StripeTaxRate;
use Stripe\Webhook;

class StripeBillingService
{
    public const TRIAL_BROWSER_COOKIE = 'psl_trial_browser';

    private const TRIAL_CHECKOUT_PURPOSE = 'subscription_trial';
    private const HOSTED_TRIAL_CHECKOUT_PURPOSE = 'hosted_subscription_trial';

    protected ?PaymentGateway $gateway = null;

    public function __construct(protected StripeTrustedUrlService $trustedUrlService)
    {
    }

    public function getGateway(): PaymentGateway
    {
        if ($this->gateway) {
            return $this->gateway;
        }

        $gateway = PaymentGateway::where('alias', 'stripe_checkout')->first();

        if (!$gateway) {
            throw new \RuntimeException('Stripe payment gateway is not configured.');
        }

        $this->gateway = $gateway;

        return $this->gateway;
    }

    public function configure(): void
    {
        $secretKey = data_get($this->getGateway()->credentials, 'secret_key');

        if (empty($secretKey)) {
            throw new \RuntimeException('Stripe secret key is not configured.');
        }

        Stripe::setApiKey($secretKey);
    }

    public function getPublishableKey(): string
    {
        $publishableKey = data_get($this->getGateway()->credentials, 'publishable_key');

        if (empty($publishableKey)) {
            throw new \RuntimeException('Stripe publishable key is not configured.');
        }

        return $publishableKey;
    }

    public function constructWebhookEvent(string $payload, ?string $signatureHeader): StripeEvent
    {
        $this->configure();

        $webhookSecret = data_get($this->getGateway()->credentials, 'webhook_secret');

        if (empty($webhookSecret)) {
            throw new \RuntimeException('Stripe webhook secret is not configured.');
        }

        return Webhook::constructEvent($payload, $signatureHeader, $webhookSecret);
    }

    public function ensureCustomer(User $user): string
    {
        $this->configure();

        if (!empty($user->stripe_customer_id)) {
            try {
                $customer = StripeCustomer::retrieve($user->stripe_customer_id);

                if (!empty($customer->id) && empty($customer->deleted)) {
                    return $customer->id;
                }
            } catch (\Exception $e) {
                Log::warning('Failed to retrieve stored Stripe customer, creating a new one instead.', [
                    'user_id' => $user->id,
                    'stripe_customer_id' => $user->stripe_customer_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $customer = StripeCustomer::create([
            'email' => $user->email,
            'name' => trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? '')) ?: $user->email,
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]);

        $user->update([
            'stripe_customer_id' => $customer->id,
        ]);

        return $customer->id;
    }

    public function createCheckoutSession(Transaction $transaction, mixed $browserToken = null, mixed $browserFingerprint = null): StripeCheckoutSession
    {
        $this->configure();

        if ($transaction->trial_days > 0) {
            if (!is_string($browserToken) || !preg_match('/\A[a-f0-9]{64}\z/', $browserToken)) {
                throw new \RuntimeException('Enable cookies and reload checkout to start your trial.');
            }
            $tokenHash = $this->trialFingerprintHash('browser-token', $browserToken);
            $browserHash = is_string($browserFingerprint) && preg_match('/\A[a-f0-9]{32}\z/i', $browserFingerprint)
                ? $this->trialFingerprintHash('browser', strtolower($browserFingerprint))
                : $tokenHash;

            return DB::transaction(function () use ($transaction, $browserHash, $tokenHash) {
                $user = User::query()->lockForUpdate()->findOrFail($transaction->user_id);
                $transaction = $transaction->fresh()->setRelation('user', $user);

                if (!$this->trialOfferIsCurrent($transaction) || $transaction->isCancelled()) {
                    throw new \RuntimeException('This trial is no longer available. Return to Pricing to select a plan.');
                }
                if (DB::table('stripe_trial_claims')->where('browser_hash', $browserHash)->orWhere('browser_token_hash', $tokenHash)->exists()) {
                    throw new \RuntimeException('This browser has already used a free trial.');
                }

                $previous = $user->transactions()
                    ->where('trial_days', '>', 0)
                    ->whereNotNull('stripe_checkout_session_id')
                    ->whereIn('status', [Transaction::STATUS_UNPAID, Transaction::STATUS_PENDING])
                    ->latest('id')
                    ->first();

                if ($previous) {
                    $session = StripeCheckoutSession::retrieve($previous->stripe_checkout_session_id);
                    if ($session->status === 'open' && $previous->is($transaction)) {
                        if ($previous->trial_browser_token_hash && $previous->trial_browser_token_hash !== $tokenHash) {
                            throw new \RuntimeException('Start a new checkout to continue from this browser.');
                        }
                        return $session;
                    }
                    if ($session->status === 'complete' || $previous->is($transaction)) {
                        throw new \RuntimeException('This trial checkout cannot be restarted. Return to Pricing to continue.');
                    }
                    if ($session->status === 'open') {
                        $session->expire();
                    }
                    $previous->update(['status' => Transaction::STATUS_CANCELLED]);
                }

                return $this->startCheckoutSession($transaction, $browserHash, $tokenHash);
            });
        }

        return $this->startCheckoutSession($transaction);
    }

    public function isEligibleForTrial(User $user): bool
    {
        $subscription = $user->subscription;

        return (!$subscription || $subscription->isFree())
            && !DB::table('stripe_trial_claims')->where('user_id', $user->id)->exists()
            && !$user->transactions()->paid()->where(function ($query) {
                $query->where('trial_days', '>', 0)
                    ->orWhereHas('plan', fn ($plan) => $plan->notFree());
            })->exists();
    }

    private function trialFingerprintHash(string $kind, string $fingerprint): string
    {
        return hash_hmac('sha256', 'stripe-trial:' . $kind . ':' . $fingerprint, config('app.key'));
    }

    public function availableTrialDays(Plan $plan): int
    {
        $days = $plan->stripeTrialDays();
        if ($days <= 0 || (float) $plan->price <= 0) {
            return 0;
        }

        try {
            $gateway = $this->getGateway();
        } catch (\RuntimeException) {
            return 0;
        }

        return $gateway->status == 1
            && filled(data_get($gateway->credentials, 'secret_key'))
            && in_array(settings('currency')->code ?? '', $gateway->supported_currencies ?? [], true)
            && (float) $plan->price >= (float) $gateway->min
            ? $days : 0;
    }

    public function trialOfferIsCurrent(Transaction $transaction): bool
    {
        return $transaction->trial_days > 0
            && $this->isEligibleForTrial($transaction->user)
            && ($transaction->stripe_checkout_session_id
                || $this->availableTrialDays($transaction->plan) === (int) $transaction->trial_days);
    }

    protected function startCheckoutSession(Transaction $transaction, ?string $browserHash = null, ?string $tokenHash = null): StripeCheckoutSession
    {
        if (!$transaction->plan->supportsStripeBilling()) {
            throw new \RuntimeException('The selected plan does not have a Stripe recurring price configured.');
        }

        $customerId = $this->ensureCustomer($transaction->user);
        $isTrial = $browserHash !== null;
        $key = $isTrial ? 'plan-trial-hosted-' . $transaction->checkout_id : null;
        $gatewayFees = $isTrial ? 0 : ($transaction->total * $this->getGateway()->fees) / 100;
        $taxRateId = $this->createTaxRateForUser($transaction->user, $key ? $key . '-tax' : null);
        $metadata = $this->buildTransactionMetadata($transaction);
        $subscriptionData = [];

        if ($isTrial) {
            $metadata['checkout_purpose'] = self::HOSTED_TRIAL_CHECKOUT_PURPOSE;
            $subscriptionData = [
                'trial_period_days' => (int) $transaction->trial_days,
                'trial_settings' => ['end_behavior' => ['missing_payment_method' => 'cancel']],
            ];
        }

        $lineItems = [[
            'price' => $transaction->plan->stripe_price_id,
            'quantity' => 1,
        ]];

        if ($taxRateId) {
            $lineItems[0]['tax_rates'] = [$taxRateId];
        }

        if ($gatewayFees > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => settings('currency')->code,
                    'unit_amount' => (int) round($gatewayFees * 100),
                    'product_data' => [
                        'name' => settings('general')->site_name . ' Processing Fee',
                    ],
                ],
                'quantity' => 1,
            ];
        }

        $session = StripeCheckoutSession::create(array_filter([
            'customer' => $customerId,
            'client_reference_id' => (string) $transaction->id,
            'payment_method_types' => ['card'],
            'payment_method_collection' => $isTrial ? 'always' : null,
            'line_items' => $lineItems,
            'mode' => 'subscription',
            'metadata' => $metadata,
            'subscription_data' => $subscriptionData + ['metadata' => $metadata],
            'discounts' => $this->buildCheckoutDiscounts($transaction, $key ? $key . '-coupon' : null),
            'cancel_url' => route('user.settings.subscription'),
            'success_url' => route('ipn.stripe_checkout') . '?session_id={CHECKOUT_SESSION_ID}',
        ], static fn ($value) => !is_null($value) && $value !== []), $key ? ['idempotency_key' => $key] : null);

        $transaction->fill([
            'fees' => $gatewayFees,
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => $session->id,
            'stripe_checkout_session_id' => $session->id,
            'payer_id' => $customerId,
            'payer_email' => $transaction->user->email,
        ])->forceFill($isTrial ? [
            'trial_browser_hash' => $browserHash,
            'trial_browser_token_hash' => $tokenHash,
        ] : [])->save();

        return $session;
    }

    public function shouldStartFreshCheckout(?Subscription $subscription, int $transactionType): bool
    {
        if (!$subscription || !$subscription->isStripeManaged()) {
            return false;
        }

        if (!in_array($transactionType, [1, 2], true)) {
            return false;
        }

        if ($subscription->isExpired() || $subscription->isCancelled()) {
            return true;
        }

        if (!is_null($subscription->ended_at)) {
            return true;
        }

        return in_array($subscription->stripe_status, ['canceled', 'unpaid', 'incomplete_expired'], true);
    }

    public function synchronizeCheckoutSessionById(string $sessionId, ?int $fallbackUserId = null): ?Subscription
    {
        $this->configure();

        return $this->synchronizeCompletedCheckoutSession(StripeCheckoutSession::retrieve($sessionId), $fallbackUserId);
    }

    public function handleCheckoutSessionWebhook($session): void
    {
        if (data_get($session, 'metadata.checkout_purpose') === self::HOSTED_TRIAL_CHECKOUT_PURPOSE) {
            $this->synchronizeCompletedCheckoutSession($session);
            return;
        }

        $this->handleCheckoutSessionCompleted($session);
    }

    public function reconcileTrialCheckoutForCleanup(Transaction $transaction): bool
    {
        $this->configure();
        $session = StripeCheckoutSession::retrieve($transaction->stripe_checkout_session_id);

        if ($session->status === 'complete') {
            $this->synchronizeCompletedCheckoutSession($session, $transaction->user_id);
        }

        return $session->status === 'expired';
    }

    private function synchronizeCompletedCheckoutSession($session, ?int $fallbackUserId = null): ?Subscription
    {
        if (data_get($session, 'status') !== 'complete') {
            return null;
        }

        $stripeSubscriptionId = $this->handleCheckoutSessionCompleted($session);

        if (empty($stripeSubscriptionId)) {
            return null;
        }

        $stripeSubscription = $this->retrieveStripeSubscription($stripeSubscriptionId);
        $localSubscription = $this->syncLocalSubscription($stripeSubscription, $fallbackUserId);

        if (!$localSubscription) {
            return null;
        }

        $invoiceId = data_get($stripeSubscription, 'latest_invoice');

        if (empty($invoiceId)) {
            $invoiceId = data_get($session, 'invoice');
        }

        if (!empty($invoiceId)) {
            try {
                $invoice = StripeInvoice::retrieve($invoiceId);

                if ((bool) data_get($invoice, 'paid') || data_get($invoice, 'status') === 'paid') {
                    $this->handleInvoicePaid($invoice);
                    $localSubscription = $localSubscription->fresh(['user', 'plan']);
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to finalize Stripe checkout session sync from browser return path.', [
                    'session_id' => data_get($session, 'id'),
                    'stripe_subscription_id' => $stripeSubscriptionId,
                    'stripe_invoice_id' => $invoiceId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $localSubscription;
    }

    public function createPortalSession(User $user, string $returnUrl): string
    {
        $customerId = $this->requireBillingCustomerId($user);
        $session = $this->createStripeBillingPortalSession([
            'customer' => $customerId,
            'return_url' => $returnUrl,
        ]);

        $safeUrl = $this->trustedUrlService->sanitize((string) data_get($session, 'url'), 'billing_portal', [
            'user_id' => $user->id,
            'stripe_customer_id' => $customerId,
        ]);

        if (empty($safeUrl)) {
            throw new \RuntimeException('Stripe returned an invalid billing portal URL.');
        }

        return $safeUrl;
    }

    public function getBillingOverview(User $user): array
    {
        $subscription = $user->subscription;
        $gateway = $this->getGateway();
        $overview = [
            'mode' => $gateway->test_mode ? 'test' : 'live',
            'customer' => [
                'name' => $user->name,
                'email' => $user->email,
                'country' => $user->country_name,
            ],
            'subscription' => null,
            'payment_method' => null,
            'payment_method_count' => 0,
            'action_required_invoice' => null,
            'invoices' => [],
        ];

        if (!$subscription || !$subscription->isStripeManaged()) {
            return $overview;
        }

        $customerId = $this->requireBillingCustomerId($user);
        $stripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);
        $stripeCustomer = $this->retrieveStripeCustomer($customerId);
        $paymentMethods = $this->listStripePaymentMethods([
            'customer' => $customerId,
            'type' => 'card',
            'limit' => 8,
        ]);
        $paymentMethodItems = data_get($paymentMethods, 'data', []);
        $defaultPaymentMethodId = $subscription->default_payment_method_id
            ?: $this->extractDefaultPaymentMethodId($stripeSubscription)
            ?: data_get($stripeCustomer, 'invoice_settings.default_payment_method');
        $defaultPaymentMethod = $this->resolveDefaultPaymentMethod($defaultPaymentMethodId, $paymentMethodItems);
        $invoices = $this->listStripeInvoices([
            'customer' => $customerId,
            'limit' => 12,
        ]);
        $actionRequiredInvoice = $this->resolveActionRequiredInvoice($subscription);
        $actionRequiredInvoiceId = data_get($actionRequiredInvoice, 'id');

        return array_merge($overview, [
            'customer' => [
                'name' => data_get($stripeCustomer, 'name') ?: $user->name,
                'email' => data_get($stripeCustomer, 'email') ?: $user->email,
                'country' => data_get($stripeCustomer, 'address.country') ?: $user->country_name,
            ],
            'subscription' => [
                'id' => $subscription->stripe_subscription_id,
                'plan_name' => optional($subscription->plan)->name,
                'plan_interval' => optional($subscription->plan)->interval_unit ?: 'month',
                'price' => (float) optional($subscription->plan)->price,
                'formatted_price' => priceFormat((float) optional($subscription->plan)->price),
                'currency' => strtoupper(settings('currency')->code),
                'status' => $subscription->stripe_status,
                'next_billing_at' => $subscription->current_period_end_at ?: $subscription->expiry_at,
                'cancel_at_period_end' => $subscription->isCancelScheduled(),
                'cancel_at' => $subscription->cancel_at,
                'payment_action_required' => $subscription->isPaymentActionRequired(),
            ],
            'payment_method' => $defaultPaymentMethod,
            'payment_method_count' => count($paymentMethodItems),
            'action_required_invoice' => $actionRequiredInvoice
                ? $this->formatStripeInvoice($actionRequiredInvoice, true)
                : null,
            'invoices' => collect(data_get($invoices, 'data', []))
                ->map(fn ($invoice) => $this->formatStripeInvoice(
                    $invoice,
                    !empty($actionRequiredInvoiceId) && data_get($invoice, 'id') === $actionRequiredInvoiceId
                ))
                ->all(),
        ]);
    }

    public function createSetupIntent(User $user): StripeSetupIntent
    {
        $subscription = $this->requireStripeManagedSubscription($user);
        $customerId = $this->requireBillingCustomerId($user);
        $setupIntent = $this->createStripeSetupIntent([
            'customer' => $customerId,
            'usage' => 'off_session',
            'payment_method_types' => ['card'],
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]);

        Log::info('Stripe billing setup intent created.', [
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'stripe_customer_id' => $customerId,
            'setup_intent_id' => data_get($setupIntent, 'id'),
        ]);

        return $setupIntent;
    }

    public function updateDefaultPaymentMethodFromSetupIntent(User $user, string $setupIntentId): ?Subscription
    {
        $subscription = $this->requireStripeManagedSubscription($user);
        $customerId = $this->requireBillingCustomerId($user);

        Log::info('Stripe billing payment method update requested.', [
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'stripe_customer_id' => $customerId,
            'setup_intent_id' => $setupIntentId,
        ]);

        if (StripeSetupIntentUsage::where('setup_intent_id', $setupIntentId)->exists()) {
            Log::warning('Rejected reused Stripe setup intent for billing update.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
            ]);

            throw new \RuntimeException('This Stripe payment method setup request has already been used.');
        }

        try {
            $setupIntent = $this->retrieveStripeSetupIntent($setupIntentId);
        } catch (\Throwable $e) {
            Log::warning('Rejected Stripe setup intent that could not be retrieved for billing update.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException('We could not verify the Stripe payment method setup request.');
        }

        if (data_get($setupIntent, 'customer') !== $customerId) {
            Log::warning('Rejected Stripe setup intent with mismatched customer ownership.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'setup_intent_customer' => data_get($setupIntent, 'customer'),
                'expected_customer' => $customerId,
            ]);

            throw new \RuntimeException('This Stripe card setup does not belong to your billing account.');
        }

        if ((string) data_get($setupIntent, 'metadata.user_id') !== (string) $user->id) {
            Log::warning('Rejected Stripe setup intent with mismatched user metadata.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'metadata_user_id' => data_get($setupIntent, 'metadata.user_id'),
            ]);

            throw new \RuntimeException('This Stripe card setup cannot be used for this account.');
        }

        if (data_get($setupIntent, 'status') !== 'succeeded') {
            Log::warning('Rejected Stripe setup intent with invalid status for billing update.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'status' => data_get($setupIntent, 'status'),
            ]);

            throw new \RuntimeException('Stripe has not securely finished saving this payment method yet.');
        }

        $paymentMethodId = trim((string) data_get($setupIntent, 'payment_method'));

        if ($paymentMethodId === '') {
            Log::warning('Rejected Stripe setup intent without a payment method for billing update.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
            ]);

            throw new \RuntimeException('Stripe did not return a reusable payment method for this setup.');
        }

        try {
            $paymentMethod = $this->retrieveStripePaymentMethod($paymentMethodId);
        } catch (\Throwable $e) {
            Log::warning('Rejected Stripe setup intent because the payment method could not be retrieved.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'payment_method_id' => $paymentMethodId,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException('Stripe did not return a reusable payment method for this setup.');
        }

        if (data_get($paymentMethod, 'type') !== 'card') {
            Log::warning('Rejected non-card Stripe payment method for billing update.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'payment_method_id' => $paymentMethodId,
                'payment_method_type' => data_get($paymentMethod, 'type'),
            ]);

            throw new \RuntimeException('Stripe returned an unsupported payment method for this setup.');
        }

        $paymentMethodCustomerId = (string) data_get($paymentMethod, 'customer');

        if ($paymentMethodCustomerId !== '' && $paymentMethodCustomerId !== $customerId) {
            Log::warning('Rejected Stripe payment method with mismatched customer ownership.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'payment_method_id' => $paymentMethodId,
                'payment_method_customer' => $paymentMethodCustomerId,
                'expected_customer' => $customerId,
            ]);

            throw new \RuntimeException('This payment method does not belong to your Stripe billing account.');
        }

        $updatedSubscription = $this->updateDefaultPaymentMethod($user, $paymentMethodId);

        try {
            StripeSetupIntentUsage::create([
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'setup_intent_id' => $setupIntentId,
                'payment_method_id' => $paymentMethodId,
                'processed_at' => now(),
            ]);
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                Log::warning('Rejected duplicate Stripe setup intent usage while recording billing update.', [
                    'user_id' => $user->id,
                    'subscription_id' => $subscription->id,
                    'setup_intent_id' => $setupIntentId,
                ]);

                throw new \RuntimeException('This Stripe payment method setup request has already been used.');
            }

            throw $e;
        }

        Log::info('Stripe billing payment method updated securely.', [
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'setup_intent_id' => $setupIntentId,
            'payment_method_id' => $paymentMethodId,
        ]);

        return $updatedSubscription;
    }

    public function updateDefaultPaymentMethod(User $user, string $paymentMethodId): ?Subscription
    {
        $subscription = $this->requireStripeManagedSubscription($user);
        $customerId = $this->requireBillingCustomerId($user);
        $paymentMethod = $this->retrieveStripePaymentMethod($paymentMethodId);
        $attachedCustomerId = (string) data_get($paymentMethod, 'customer');

        if ($attachedCustomerId !== '' && $attachedCustomerId !== $customerId) {
            Log::warning('Rejected Stripe payment method update because the payment method belongs to another customer.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'payment_method_id' => $paymentMethodId,
                'payment_method_customer' => $attachedCustomerId,
                'expected_customer' => $customerId,
            ]);

            throw new \RuntimeException('This payment method does not belong to your Stripe billing account.');
        }

        if ($attachedCustomerId === '') {
            $this->attachStripePaymentMethod($paymentMethodId, [
                'customer' => $customerId,
            ]);
        }

        $this->updateStripeCustomer($customerId, [
            'name' => $user->name ?: $user->email,
            'email' => $user->email,
            'invoice_settings' => [
                'default_payment_method' => $paymentMethodId,
            ],
        ]);

        $stripeSubscription = $this->updateStripeSubscription($subscription->stripe_subscription_id, [
            'default_payment_method' => $paymentMethodId,
        ]);

        if ($subscription->isBillingRecoveryRequired() || !empty($subscription->latest_invoice_id)) {
            $this->attemptOutstandingInvoiceRecovery($subscription, $paymentMethodId);
        }

        $latestStripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);

        return $this->syncLocalSubscription($latestStripeSubscription, $user->id) ?? $subscription->fresh();
    }

    public function cancelSubscriptionAtPeriodEnd(Subscription $subscription): Subscription
    {
        $this->configure();

        if (!$subscription->isStripeManaged()) {
            throw new \RuntimeException('Only Stripe-managed subscriptions can be cancelled here.');
        }

        Log::info('Stripe billing cancellation requested.', [
            'user_id' => $subscription->user_id,
            'subscription_id' => $subscription->id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id,
        ]);

        $stripeSubscription = $this->updateStripeSubscription($subscription->stripe_subscription_id, [
            'cancel_at_period_end' => true,
        ]);

        $updatedSubscription = $this->syncLocalSubscription($stripeSubscription, $subscription->user_id)
            ?? $subscription->fresh();

        Log::info('Stripe billing cancellation scheduled.', [
            'user_id' => $subscription->user_id,
            'subscription_id' => $subscription->id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id,
        ]);

        return $updatedSubscription;
    }

    public function resumeSubscription(Subscription $subscription): Subscription
    {
        $this->configure();

        if (!$subscription->isStripeManaged()) {
            throw new \RuntimeException('Only Stripe-managed subscriptions can be resumed.');
        }

        Log::info('Stripe billing resume requested.', [
            'user_id' => $subscription->user_id,
            'subscription_id' => $subscription->id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id,
        ]);

        $stripeSubscription = $this->updateStripeSubscription($subscription->stripe_subscription_id, [
            'cancel_at_period_end' => false,
        ]);

        $updatedSubscription = $this->syncLocalSubscription($stripeSubscription, $subscription->user_id)
            ?? $subscription->fresh();

        Log::info('Stripe billing resume completed.', [
            'user_id' => $subscription->user_id,
            'subscription_id' => $subscription->id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id,
        ]);

        return $updatedSubscription;
    }

    public function resolveLifecycleNowForSubscription(Subscription $subscription): Carbon
    {
        if (!$subscription->isStripeManaged() || empty($subscription->stripe_subscription_id)) {
            return now();
        }

        try {
            $stripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);

            return $this->resolveLifecycleNowFromStripeSubscription($stripeSubscription);
        } catch (\Throwable $e) {
            Log::warning('Falling back to local time while resolving Stripe lifecycle timestamp.', [
                'subscription_id' => $subscription->id,
                'stripe_subscription_id' => $subscription->stripe_subscription_id,
                'error' => $e->getMessage(),
            ]);
        }

        return now();
    }

    public function refreshLocalSubscriptionState(Subscription $subscription, bool $force = false): Subscription
    {
        if (!$subscription->isStripeManaged() || empty($subscription->stripe_subscription_id)) {
            return $subscription;
        }

        if (!$force && !$this->shouldRefreshLocalSubscriptionState($subscription)) {
            return $subscription;
        }

        try {
            $stripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);

            return $this->syncLocalSubscription($stripeSubscription, $subscription->user_id)
                ?? $subscription->fresh(['user', 'plan'])
                ?? $subscription;
        } catch (\Throwable $e) {
            Log::warning('Failed to refresh local Stripe subscription state from the API.', [
                'subscription_id' => $subscription->id,
                'stripe_subscription_id' => $subscription->stripe_subscription_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $subscription->fresh(['user', 'plan']) ?? $subscription;
    }

    public function resolveEarliestOpenInvoiceTimestamp(Subscription $subscription): ?Carbon
    {
        if (!$subscription->isStripeManaged() || empty($subscription->stripe_subscription_id)) {
            return null;
        }

        try {
            $stripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);

            return $this->resolveOverdueStartedAtFromStripeSubscription($stripeSubscription);
        } catch (\Throwable $e) {
            Log::warning('Failed to resolve earliest open invoice timestamp for Stripe subscription.', [
                'subscription_id' => $subscription->id,
                'stripe_subscription_id' => $subscription->stripe_subscription_id,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    public function changeSubscriptionPlan(Transaction $transaction): array
    {
        $this->configure();

        if ($this->shouldStartFreshCheckout($transaction->user?->subscription, (int) $transaction->type)) {
            throw new \RuntimeException('This Stripe subscription has already ended. Please start a new checkout to subscribe again.');
        }

        $subscription = $transaction->user->subscription;

        if (!$subscription || !$subscription->isStripeManaged()) {
            throw new \RuntimeException('This user does not have a Stripe-managed subscription.');
        }

        if (!$transaction->plan->supportsStripeBilling()) {
            throw new \RuntimeException('The selected plan does not have a Stripe recurring price configured.');
        }

        $stripeItemId = $subscription->stripe_subscription_item_id ?: $this->resolveStripeSubscriptionItemId($subscription);
        $taxRateId = $this->createTaxRateForUser($transaction->user);
        $updatePayload = [
            'cancel_at_period_end' => false,
            'metadata' => $this->buildTransactionMetadata($transaction),
            'items' => [[
                'id' => $stripeItemId,
                'price' => $transaction->plan->stripe_price_id,
                'quantity' => 1,
            ]],
            'proration_behavior' => $transaction->type == 3 ? 'always_invoice' : 'none',
        ];

        if ($taxRateId) {
            $updatePayload['items'][0]['tax_rates'] = [$taxRateId];
        }

        $stripeSubscription = StripeSubscriptionApi::update($subscription->stripe_subscription_id, $updatePayload);

        $transaction->update([
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => $subscription->stripe_subscription_id,
            'payer_id' => $transaction->user->stripe_customer_id,
            'payer_email' => $transaction->user->email,
            'status' => $transaction->type == 4 ? Transaction::STATUS_PAID : Transaction::STATUS_PENDING,
        ]);

        $localSubscription = $this->syncLocalSubscription($stripeSubscription, $transaction->user_id);

        return [
            'subscription' => $stripeSubscription,
            'local_subscription' => $localSubscription ?? null,
        ];
    }

    public function handleCheckoutSessionCompleted($session): ?string
    {
        $transaction = $this->resolveCheckoutTransaction($session);

        if (!$transaction) {
            return null;
        }

        if (data_get($session, 'mode') === 'setup') {
            return data_get($session, 'metadata.checkout_purpose') === self::TRIAL_CHECKOUT_PURPOSE
                ? $this->completeTrialCheckout($transaction, $session) : null;
        }
        if (data_get($session, 'mode') === 'subscription'
            && data_get($session, 'metadata.checkout_purpose') === self::HOSTED_TRIAL_CHECKOUT_PURPOSE) {
            return $this->completeHostedTrialCheckout($transaction, $session);
        }
        if ($transaction->trial_browser_hash) {
            return null;
        }

        $customerId = data_get($session, 'customer');

        if ($customerId && empty($transaction->user->stripe_customer_id)) {
            $transaction->user->update([
                'stripe_customer_id' => $customerId,
            ]);
        }

        $transaction->update([
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => data_get($session, 'id'),
            'stripe_checkout_session_id' => data_get($session, 'id'),
            'payer_id' => $customerId,
            'payer_email' => data_get($session, 'customer_details.email') ?: $transaction->user->email,
        ]);
        Transaction::whereKey($transaction->id)->unpaid()->update(['status' => Transaction::STATUS_PENDING]);

        $subscription = data_get($session, 'subscription');
        return is_string($subscription) ? $subscription : data_get($subscription, 'id');
    }

    private function completeHostedTrialCheckout(Transaction $transaction, $session): ?string
    {
        $customer = data_get($session, 'customer');
        $subscriptionId = data_get($session, 'subscription');
        if (data_get($session, 'status') !== 'complete' || $transaction->trial_days <= 0 || !$transaction->trial_browser_hash
            || $transaction->stripe_checkout_session_id !== data_get($session, 'id')
            || !$customer || $customer !== $transaction->payer_id || !is_string($subscriptionId) || $subscriptionId === '') {
            return null;
        }

        $stripeSubscription = $this->retrieveStripeSubscription($subscriptionId);
        if (data_get($stripeSubscription, 'id') !== $subscriptionId
            || data_get($stripeSubscription, 'customer') !== $customer
            || (int) data_get($stripeSubscription, 'metadata.transaction_id') !== $transaction->id
            || data_get($stripeSubscription, 'metadata.checkout_id') !== $transaction->checkout_id
            || data_get($stripeSubscription, 'metadata.checkout_purpose') !== self::HOSTED_TRIAL_CHECKOUT_PURPOSE) {
            throw new \RuntimeException('Stripe did not confirm the subscription for this trial checkout.');
        }

        if ($this->hasHostedTrialClaim($stripeSubscription)) {
            return $subscriptionId;
        }

        if (!$transaction->isCancelled() && in_array($stripeSubscription->status, ['trialing', 'active'], true)) {
            $paymentMethodId = data_get($stripeSubscription, 'default_payment_method');
            if (is_string($paymentMethodId) && $paymentMethodId !== '' && !data_get($stripeSubscription, 'pending_setup_intent')) {
                $method = $this->retrieveStripePaymentMethod($paymentMethodId);
                $fingerprint = data_get($method, 'card.fingerprint');
                if (data_get($method, 'type') === 'card' && data_get($method, 'customer') === $customer
                    && is_string($fingerprint) && $fingerprint !== '') {
                    $claim = $this->reserveTrialClaim($transaction, $this->trialFingerprintHash('card', $fingerprint), $subscriptionId);
                    if ($claim?->stripe_subscription_id === $subscriptionId) {
                        return $subscriptionId;
                    }
                }
            }
        }

        return DB::transaction(function () use ($transaction, $stripeSubscription, $subscriptionId) {
            User::query()->lockForUpdate()->findOrFail($transaction->user_id);
            if ($this->hasHostedTrialClaim($stripeSubscription)) {
                return $subscriptionId;
            }
            if ($stripeSubscription->status !== 'canceled') {
                $stripeSubscription->cancel(['invoice_now' => false, 'prorate' => false]);
            }
            $transaction->update(['status' => Transaction::STATUS_CANCELLED]);

            return null;
        });
    }

    private function hasHostedTrialClaim($stripeSubscription): bool
    {
        $subscriptionId = data_get($stripeSubscription, 'id');

        return is_string($subscriptionId) && $subscriptionId !== '' && DB::table('stripe_trial_claims')
            ->where('transaction_id', (int) data_get($stripeSubscription, 'metadata.transaction_id'))
            ->where('stripe_subscription_id', $subscriptionId)
            ->exists();
    }

    private function completeTrialCheckout(Transaction $transaction, $session): ?string
    {
        $customer = data_get($session, 'customer');
        if (data_get($session, 'status') !== 'complete' || $transaction->isCancelled()
            || $transaction->trial_days <= 0 || !$transaction->trial_browser_hash
            || $transaction->stripe_checkout_session_id !== data_get($session, 'id')
            || !$customer || $customer !== $transaction->payer_id) {
            return null;
        }

        $claims = DB::table('stripe_trial_claims');
        $claim = (clone $claims)->where('transaction_id', $transaction->id)->first();
        if ($claim?->stripe_subscription_id) {
            return $claim->stripe_subscription_id;
        }

        $price = data_get($session, 'metadata.trial_price_id');
        if (!is_string($price) || $price === '') {
            throw new \RuntimeException('Stripe did not confirm the price for this trial.');
        }

        $setupId = data_get($session, 'setup_intent');
        if (!is_string($setupId) || $setupId === '') {
            throw new \RuntimeException('Stripe did not confirm card setup for this trial.');
        }
        $setup = $this->retrieveStripeSetupIntent($setupId);
        $paymentMethodId = data_get($setup, 'payment_method');
        if (data_get($setup, 'status') !== 'succeeded' || data_get($setup, 'customer') !== $customer
            || !is_string($paymentMethodId) || $paymentMethodId === '') {
            throw new \RuntimeException('Stripe did not confirm card setup for this trial.');
        }
        $paymentMethod = $this->retrieveStripePaymentMethod($paymentMethodId);
        $fingerprint = data_get($paymentMethod, 'card.fingerprint');
        if (data_get($paymentMethod, 'type') !== 'card' || data_get($paymentMethod, 'customer') !== $customer
            || !is_string($fingerprint) || $fingerprint === '') {
            $transaction->update(['status' => Transaction::STATUS_CANCELLED]);
            return null;
        }
        $cardHash = $this->trialFingerprintHash('card', $fingerprint);

        $claim = $this->reserveTrialClaim($transaction, $cardHash);

        if (!$claim || $claim->card_hash !== $cardHash || $claim->browser_hash !== $transaction->trial_browser_hash
            || $claim->browser_token_hash !== $transaction->trial_browser_token_hash) {
            return null;
        }
        if ($claim->stripe_subscription_id) {
            return $claim->stripe_subscription_id;
        }

        $metadata = $this->buildTransactionMetadata($transaction);
        $taxRate = data_get($session, 'metadata.trial_tax_rate_id');
        $coupon = data_get($session, 'metadata.trial_coupon_id');
        $subscriptionId = null;
        // Stripe may prune idempotency keys after 24 hours. Recover an old result without creating a second subscription.
        if (Carbon::parse($claim->created_at)->lte(now()->subHours(23))) {
            foreach (StripeSubscriptionApi::all(['customer' => $customer, 'status' => 'all'])->autoPagingIterator() as $subscription) {
                if (data_get($subscription, 'metadata.checkout_id') === $transaction->checkout_id) {
                    $subscriptionId = $subscription->id;
                    break;
                }
            }
            if (!$subscriptionId) {
                throw new \RuntimeException('This verified trial could not be recovered.');
            }
        } else {
            $subscriptionId = StripeSubscriptionApi::create(array_filter([
                'customer' => $customer,
                'items' => [['price' => $price, 'quantity' => 1]],
                'default_payment_method' => $paymentMethodId,
                'default_tax_rates' => $taxRate ? [$taxRate] : [],
                'discounts' => $coupon ? [['coupon' => $coupon]] : [],
                'trial_period_days' => (int) $transaction->trial_days,
                'trial_settings' => ['end_behavior' => ['missing_payment_method' => 'cancel']],
                'metadata' => $metadata,
            ]), ['idempotency_key' => 'plan-trial-subscription-' . $transaction->checkout_id])->id;
        }

        (clone $claims)->where('transaction_id', $transaction->id)->update(['stripe_subscription_id' => $subscriptionId]);

        return $subscriptionId;
    }

    private function reserveTrialClaim(Transaction $transaction, string $cardHash, ?string $stripeSubscriptionId = null): ?object
    {
        return DB::transaction(function () use ($transaction, $cardHash, $stripeSubscriptionId) {
            $user = User::query()->lockForUpdate()->findOrFail($transaction->user_id);
            $current = $transaction->fresh();
            $claims = DB::table('stripe_trial_claims');
            $existing = (clone $claims)->where('transaction_id', $current->id)->first();
            if ($existing || $current->isCancelled()) {
                return $existing;
            }
            if (!$this->isEligibleForTrial($user) || !(clone $claims)->insertOrIgnore([
                'transaction_id' => $current->id,
                'user_id' => $user->id,
                'browser_hash' => $current->trial_browser_hash,
                'browser_token_hash' => $current->trial_browser_token_hash,
                'card_hash' => $cardHash,
                'stripe_subscription_id' => $stripeSubscriptionId,
                'created_at' => now(),
            ])) {
                if ($stripeSubscriptionId === null) {
                    $current->update(['status' => Transaction::STATUS_CANCELLED]);
                }
                return null;
            }

            Transaction::whereKey($current->id)->unpaid()->update(['status' => Transaction::STATUS_PENDING]);
            return $claims->where('transaction_id', $current->id)->first();
        });
    }

    public function handleInvoicePaid(StripeInvoice $invoice): void
    {
        $stripeSubscriptionId = $this->invoiceSubscriptionId($invoice);

        if (empty($stripeSubscriptionId)) {
            return;
        }

        $stripeSubscription = $this->retrieveStripeSubscription($stripeSubscriptionId);
        $localSubscription = $this->syncLocalSubscription($stripeSubscription, null, $invoice);

        if (!$localSubscription) {
            return;
        }

        $this->clearLocalBillingActionRequired($localSubscription);

        if (!$localSubscription->isBillingRecoveryRequired()) {
            $localSubscription->clearBillingRecoveryReminderState();
            $localSubscription->save();
        }

        $transaction = $this->resolveTransactionForInvoice($invoice, $stripeSubscription, $localSubscription);

        if ($transaction) {
            $this->markTransactionPaid($transaction, $invoice, $stripeSubscription, $localSubscription);
            return;
        }

        if (data_get($invoice, 'billing_reason') === 'subscription_cycle') {
            $this->createRenewalTransaction($localSubscription, $invoice, $stripeSubscription);
        }
    }

    public function handleInvoicePaymentFailed(StripeInvoice $invoice): void
    {
        $stripeSubscriptionId = $this->invoiceSubscriptionId($invoice);

        if (empty($stripeSubscriptionId)) {
            return;
        }

        $stripeSubscription = $this->retrieveStripeSubscription($stripeSubscriptionId);
        $localSubscription = $this->syncLocalSubscription($stripeSubscription, null, $invoice);

        if ($localSubscription?->stripe_status === 'past_due') {
            $failedAt = $this->resolveOverdueStartedAtFromFailedInvoice($invoice, $stripeSubscription)
                ?: $this->timestampToCarbon(data_get($invoice, 'created'))
                ?: $this->resolveLifecycleNowFromStripeSubscription($stripeSubscription);

            $localSubscription->markOverdue($failedAt);

            if (
                $localSubscription->grace_ends_at
                && $failedAt->greaterThanOrEqualTo($localSubscription->grace_ends_at)
            ) {
                $localSubscription->markLocallyExpired(
                    Subscription::EXPIRED_REASON_PAYMENT_GRACE,
                    $failedAt
                );
            }

            $localSubscription->save();
            $localSubscription = $localSubscription->fresh(['user', 'plan']);
            $this->ensureExpiredAdminNotification($localSubscription, $failedAt);
            $this->sendImmediateBillingRecoveryReminder($localSubscription, $failedAt);
        }

        $this->clearLocalBillingActionRequired($localSubscription);
        $transaction = $this->resolveTransactionForInvoice($invoice, $stripeSubscription, $localSubscription, false);

        $this->markInvoiceTransactionPending($transaction, $invoice);
    }

    public function handleInvoicePaymentActionRequired(StripeInvoice $invoice): void
    {
        $stripeSubscriptionId = $this->invoiceSubscriptionId($invoice);

        if (empty($stripeSubscriptionId)) {
            return;
        }

        $stripeSubscription = $this->retrieveStripeSubscription($stripeSubscriptionId);
        $localSubscription = $this->syncLocalSubscription($stripeSubscription, null, $invoice);

        if ($localSubscription) {
            $actionRequiredAt = $this->timestampToCarbon(data_get($invoice, 'created'))
                ?: $this->resolveLifecycleNowFromStripeSubscription($stripeSubscription);

            $localSubscription->markBillingActionRequired(
                $invoice->id,
                $actionRequiredAt
            );
            $localSubscription->save();
            $localSubscription = $localSubscription->fresh(['user', 'plan']);
            $this->sendImmediateBillingRecoveryReminder($localSubscription, $actionRequiredAt);
        }

        $transaction = $this->resolveTransactionForInvoice($invoice, $stripeSubscription, $localSubscription, false);
        $this->markInvoiceTransactionPending($transaction, $invoice);
    }

    public function handleSubscriptionCreated($stripeSubscription): void
    {
        $this->handleSubscriptionUpdated($stripeSubscription);
    }

    public function handleSubscriptionUpdated($stripeSubscription): void
    {
        if (data_get($stripeSubscription, 'status') === 'incomplete') {
            return;
        }

        $existingSubscription = Subscription::where('stripe_subscription_id', data_get($stripeSubscription, 'id'))->first();

        $localSubscription = $this->syncLocalSubscription($stripeSubscription, optional($existingSubscription)->user_id);

        if (!$localSubscription) {
            return;
        }

        $this->sendImmediateBillingRecoveryReminder($localSubscription);

        $transactionId = (int) data_get($stripeSubscription, 'metadata.transaction_id');

        if ($transactionId < 1) {
            return;
        }

        $transaction = Transaction::find($transactionId);

        if ($transaction && $transaction->type == 4 && !$transaction->isPaid()) {
            $this->markTransactionPaid($transaction, null, $stripeSubscription, $localSubscription);
        }
    }

    public function handleSubscriptionDeleted($stripeSubscription): void
    {
        $this->syncLocalSubscription($stripeSubscription);
    }

    public function syncLocalSubscription($stripeSubscription, ?int $fallbackUserId = null, ?StripeInvoice $invoice = null): ?Subscription
    {
        if (data_get($stripeSubscription, 'metadata.checkout_purpose') === self::HOSTED_TRIAL_CHECKOUT_PURPOSE
            && !$this->hasHostedTrialClaim($stripeSubscription)) {
            return null;
        }

        $user = $this->resolveUserForStripeSubscription($stripeSubscription, $fallbackUserId);

        if (!$user) {
            Log::warning('Unable to synchronize Stripe subscription locally because user could not be resolved.', [
                'stripe_subscription_id' => data_get($stripeSubscription, 'id'),
                'user_id' => null,
            ]);

            return null;
        }

        if (empty($user->stripe_customer_id) && data_get($stripeSubscription, 'customer')) {
            $user->update([
                'stripe_customer_id' => data_get($stripeSubscription, 'customer'),
            ]);
        }

        $localSubscription = Subscription::where('stripe_subscription_id', data_get($stripeSubscription, 'id'))
            ->first();

        if (!$localSubscription) {
            $localSubscription = Subscription::where('user_id', $user->id)
                ->latest('id')
                ->first();
        }

        if (!$localSubscription && data_get($stripeSubscription, 'status') === 'incomplete') {
            return null;
        }

        if (
            $localSubscription
            && $localSubscription->isActive()
            && !empty($localSubscription->stripe_subscription_id)
            && $localSubscription->stripe_subscription_id !== data_get($stripeSubscription, 'id')
        ) {
            $localSubscription = null;
        }

        $plan = $this->resolvePlanForStripeSubscription($stripeSubscription, $invoice);

        if (!$plan && $localSubscription && $localSubscription->plan_id) {
            $plan = Plan::find((int) $localSubscription->plan_id);
        }

        if (!$plan) {
            Log::warning('Unable to synchronize Stripe subscription locally because plan could not be resolved.', [
                'stripe_subscription_id' => data_get($stripeSubscription, 'id'),
                'user_id' => $user->id,
                'stripe_price_id' => data_get($stripeSubscription, 'items.data.0.price.id'),
                'metadata_plan_id' => data_get($stripeSubscription, 'metadata.plan_id'),
                'invoice_id' => data_get($invoice, 'id'),
            ]);

            return null;
        }

        $localSubscription = $localSubscription ?: new Subscription([
            'user_id' => $user->id,
        ]);

        $stripeStatus = (string) data_get($stripeSubscription, 'status');
        $sameStripeSubscription = $localSubscription->stripe_subscription_id === data_get($stripeSubscription, 'id');
        $trialStart = $this->timestampToCarbon(data_get($stripeSubscription, 'trial_start'));
        $trialEnd = $this->timestampToCarbon(data_get($stripeSubscription, 'trial_end'));
        if ($sameStripeSubscription) {
            $trialStart ??= $localSubscription->stripe_trial_start_at;
            $trialEnd ??= $localSubscription->stripe_trial_end_at;
        }
        // A retried subscription.created event can arrive after the first paid invoice.
        if ($sameStripeSubscription && $stripeStatus === 'trialing' && $localSubscription->stripe_status !== 'trialing'
            && ($localSubscription->ended_at || ($trialEnd && $localSubscription->current_period_start_at?->gte($trialEnd)))) {
            return $localSubscription;
        }
        if (Subscription::hasLifecycleColumn('stripe_trial_start_at')) {
            $localSubscription->forceFill([
                'stripe_trial_start_at' => $trialStart,
                'stripe_trial_end_at' => $trialEnd,
            ]);
        }
        $localStatus = $this->mapStripeStatusToLocalStatus($stripeStatus);
        $periodEnd = $this->timestampToCarbon(
            data_get($stripeSubscription, 'current_period_end')
                ?? data_get($stripeSubscription, 'items.data.0.current_period_end')
                ?? ($stripeStatus === 'canceled' ? data_get($stripeSubscription, 'ended_at') : null)
        );
        if ($stripeStatus === 'trialing' && $trialEnd) {
            $periodEnd = $trialEnd;
        }
        $planChanged = $localSubscription->exists
            && !is_null($localSubscription->plan_id)
            && (int) $localSubscription->plan_id !== (int) $plan->id;
        $localSubscription->fill([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => $localStatus,
            'expiry_at' => $periodEnd,
            'stripe_subscription_id' => data_get($stripeSubscription, 'id'),
            'stripe_subscription_item_id' => data_get($stripeSubscription, 'items.data.0.id'),
            'stripe_price_id' => $plan->stripe_price_id ?: data_get($stripeSubscription, 'items.data.0.price.id'),
            'stripe_status' => $stripeStatus,
            'current_period_start_at' => $this->timestampToCarbon(
                data_get($stripeSubscription, 'current_period_start') ?? data_get($stripeSubscription, 'items.data.0.current_period_start')
            ) ?? ($stripeStatus === 'trialing' ? $trialStart : null),
            'current_period_end_at' => $periodEnd,
            'cancel_at_period_end' => (bool) data_get($stripeSubscription, 'cancel_at_period_end', false),
            'cancel_at' => $this->timestampToCarbon(data_get($stripeSubscription, 'cancel_at')),
            'canceled_at' => $this->timestampToCarbon(data_get($stripeSubscription, 'canceled_at')),
            'ended_at' => $this->timestampToCarbon(data_get($stripeSubscription, 'ended_at')),
            'latest_invoice_id' => is_string(data_get($stripeSubscription, 'latest_invoice'))
                ? data_get($stripeSubscription, 'latest_invoice')
                : data_get($stripeSubscription, 'latest_invoice.id'),
            'default_payment_method_id' => $this->extractDefaultPaymentMethodId($stripeSubscription),
        ]);

        if ($planChanged) {
            $localSubscription->forceFill([
                'bot_limits_enforce_after' => null,
                'bot_limits_enforced_at' => null,
                'bot_limits_blocked_due_to_open_positions_at' => null,
            ]);
        }

        $stripeLifecycleNow = $this->resolveLifecycleNowFromStripeSubscription($stripeSubscription);

        if ($stripeStatus === 'past_due') {
            $localSubscription->markOverdue($stripeLifecycleNow);

            if (
                $localSubscription->grace_ends_at
                && $stripeLifecycleNow->greaterThanOrEqualTo($localSubscription->grace_ends_at)
            ) {
                $localSubscription->markLocallyExpired(
                    Subscription::EXPIRED_REASON_PAYMENT_GRACE,
                    $stripeLifecycleNow
                );
            }
        } elseif (in_array($stripeStatus, ['active', 'trialing'], true)) {
            $localSubscription->clearOverdueLifecycle();
            $localSubscription->clearBillingActionRequired();
            $localSubscription->clearBillingRecoveryReminderState();
        } elseif (in_array($stripeStatus, ['unpaid', 'incomplete_expired'], true) && !$localSubscription->isExpired()) {
            $localSubscription->clearBillingActionRequired();
            $localSubscription->markLocallyExpired(
                Subscription::EXPIRED_REASON_STRIPE_UNPAID,
                $stripeLifecycleNow
            );
        } elseif ($stripeStatus === 'canceled' && !$localSubscription->isExpired()) {
            $localSubscription->clearBillingActionRequired();
            $endedAt = $localSubscription->ended_at ?: $stripeLifecycleNow;
            $localSubscription->markLocallyExpired(
                $trialEnd && $endedAt->lte($trialEnd)
                    ? Subscription::EXPIRED_REASON_STRIPE_TRIAL_ENDED
                    : Subscription::EXPIRED_REASON_STRIPE_CANCELED,
                $endedAt
            );
        } elseif ($stripeStatus !== 'past_due') {
            $localSubscription->clearBillingActionRequired();
        }

        if (
            $localStatus == Subscription::STATUS_ACTIVE
            && $this->shouldResetLifecycleReminderFlags($localSubscription)
        ) {
            $localSubscription->about_to_expire_reminder = false;
            $localSubscription->expired_reminder = false;
        }

        $localSubscription->save();

        if (in_array($stripeStatus, ['active', 'trialing'], true)) {
            deleteAdminNotification(route('admin.subscriptions.edit', $localSubscription->id));
        }

        $localSubscription = $localSubscription->fresh(['user', 'plan']);
        $this->enforceBotPlanLimitsAfterStripeSync($localSubscription, $planChanged, $stripeLifecycleNow);
        $this->enforcePendingFeatureChangesAfterStripeSync($localSubscription, $stripeLifecycleNow);
        $this->ensureExpiredAdminNotification($localSubscription, $stripeLifecycleNow);

        return $localSubscription;
    }

    protected function enforceBotPlanLimitsAfterStripeSync(
        Subscription $subscription,
        bool $planChanged,
        Carbon $stripeLifecycleNow
    ): void
    {
        if (!$subscription->isActive()) {
            return;
        }

        if (!Schema::hasTable('bots')) {
            return;
        }

        $scheduledLimitsAreDue = $subscription->bot_limits_enforce_after
            && is_null($subscription->bot_limits_enforced_at)
            && $stripeLifecycleNow->greaterThanOrEqualTo($subscription->bot_limits_enforce_after);

        $planChangeLimitsAreDue = $planChanged && $subscription->shouldEnforceBotPlanLimitsNow();

        if (!$scheduledLimitsAreDue && !$planChangeLimitsAreDue) {
            return;
        }

        try {
            app(BotPlanPolicyEnforcementService::class)->enforceForSubscription(
                $subscription->fresh(['plan', 'user']) ?? $subscription->loadMissing(['plan', 'user'])
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to enforce bot plan limits after Stripe subscription sync.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function enforcePendingFeatureChangesAfterStripeSync(
        Subscription $subscription,
        Carbon $stripeLifecycleNow
    ): void
    {
        if (!$subscription->isActive()) {
            return;
        }

        if (!$subscription->hasPendingFeatureChanges()) {
            return;
        }

        $applyAt = $subscription->getPendingFeatureChangeApplyMoment();

        if (!$applyAt instanceof Carbon || $stripeLifecycleNow->lessThan($applyAt)) {
            return;
        }

        try {
            app(PendingFeatureChangeService::class)->applyForSubscription(
                $subscription->fresh(['plan', 'user']) ?? $subscription->loadMissing(['plan', 'user'])
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to apply pending feature changes after Stripe subscription sync.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function shouldResetLifecycleReminderFlags(Subscription $subscription): bool
    {
        if (!$subscription->exists) {
            return false;
        }

        return $subscription->isDirty([
            'plan_id',
            'status',
            'expiry_at',
            'stripe_subscription_id',
            'current_period_start_at',
            'current_period_end_at',
            'cancel_at_period_end',
            'cancel_at',
            'canceled_at',
            'ended_at',
            'expired_at',
            'expired_reason',
        ]);
    }

    protected function resolveCheckoutTransaction($session): ?Transaction
    {
        $transactionId = (int) data_get($session, 'metadata.transaction_id');

        if ($transactionId > 0) {
            return Transaction::with(['user', 'plan', 'coupon'])->find($transactionId);
        }

        $checkoutSessionId = data_get($session, 'id');

        if ($checkoutSessionId) {
            return Transaction::with(['user', 'plan', 'coupon'])
                ->where('stripe_checkout_session_id', $checkoutSessionId)
                ->first();
        }

        return null;
    }

    private function invoiceSubscriptionId(StripeInvoice $invoice): ?string
    {
        $subscription = data_get($invoice, 'subscription');
        if (!$subscription && data_get($invoice, 'parent.type') === 'subscription_details') {
            $subscription = data_get($invoice, 'parent.subscription_details.subscription');
        }

        return is_string($subscription) ? $subscription : data_get($subscription, 'id');
    }

    protected function resolveTransactionForInvoice(
        StripeInvoice $invoice,
        $stripeSubscription,
        ?Subscription $localSubscription,
        bool $allowPendingFallback = true
    ): ?Transaction {
        $existingTransaction = Transaction::where('stripe_invoice_id', $invoice->id)->first();

        if ($existingTransaction) {
            return $existingTransaction;
        }

        $billingReason = data_get($invoice, 'billing_reason');
        $transactionId = (int) data_get($stripeSubscription, 'metadata.transaction_id');

        if ($transactionId > 0 && $billingReason !== 'subscription_cycle') {
            return Transaction::find($transactionId);
        }

        if (!$allowPendingFallback || $billingReason === 'subscription_cycle' || !$localSubscription) {
            return null;
        }

        return Transaction::where('user_id', $localSubscription->user_id)
            ->where('plan_id', $localSubscription->plan_id)
            ->whereIn('status', [Transaction::STATUS_UNPAID, Transaction::STATUS_PENDING])
            ->orderByDesc('id')
            ->first();
    }

    protected function markTransactionPaid(
        Transaction $transaction,
        ?StripeInvoice $invoice = null,
        $stripeSubscription = null,
        ?Subscription $localSubscription = null
    ): void {
        $wasPaid = $transaction->isPaid();
        $amountUpdates = [];

        if ($invoice) {
            [$priceAmount, $taxAmount, $totalAmount] = $this->extractInvoiceAmounts($invoice);
            $amountUpdates = [
                'details_before_discount' => [
                    'price' => priceFormat($priceAmount),
                    'tax' => priceFormat($taxAmount),
                    'total' => priceFormat($totalAmount),
                ],
                'price' => $priceAmount,
                'tax' => $taxAmount,
                'total' => $totalAmount,
            ];
        }

        $transactionOccurredAt = $invoice ? $this->resolveInvoiceTransactionAt($invoice) : null;

        $transaction->update(array_merge($amountUpdates, [
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => data_get($invoice, 'payment_intent')
                ?: data_get($invoice, 'id')
                ?: data_get($stripeSubscription, 'id')
                ?: $transaction->payment_id,
            'stripe_invoice_id' => data_get($invoice, 'id') ?: $transaction->stripe_invoice_id,
            'stripe_payment_intent_id' => data_get($invoice, 'payment_intent') ?: $transaction->stripe_payment_intent_id,
            'payer_id' => data_get($invoice, 'customer')
                ?: data_get($stripeSubscription, 'customer')
                ?: $transaction->payer_id,
            'payer_email' => data_get($invoice, 'customer_email')
                ?: optional($transaction->user)->email
                ?: $transaction->payer_email,
            'status' => Transaction::STATUS_PAID,
        ]));

        if (!$wasPaid && $transactionOccurredAt) {
            $transaction->forceFill([
                'created_at' => $transactionOccurredAt,
                'updated_at' => $transactionOccurredAt,
            ])->saveQuietly();
        }

        if (!$wasPaid) {
            app(AffiliateCommissionService::class)->createForTransaction(
                $transaction->fresh(['user.subscription']),
                $localSubscription ?: optional($transaction->user)->subscription
            );
        }

        if (!$wasPaid && $localSubscription) {
            CheckoutController::sendSubscriptionSuccessNotification($localSubscription->fresh(['user', 'plan']));
        }
    }

    protected function createRenewalTransaction(Subscription $subscription, StripeInvoice $invoice, $stripeSubscription): void
    {
        if (Transaction::where('stripe_invoice_id', $invoice->id)->exists()) {
            return;
        }

        [$priceAmount, $taxAmount, $totalAmount] = $this->extractInvoiceAmounts($invoice);
        $transactionOccurredAt = $this->resolveInvoiceTransactionAt($invoice);

        $transaction = Transaction::create([
            'checkout_id' => sha1(Str::random(40) . microtime(true)),
            'user_id' => $subscription->user_id,
            'plan_id' => $subscription->plan_id,
            'details_before_discount' => [
                'price' => priceFormat($priceAmount),
                'tax' => priceFormat($taxAmount),
                'total' => priceFormat($totalAmount),
            ],
            'price' => $priceAmount,
            'tax' => $taxAmount,
            'fees' => 0,
            'total' => $totalAmount,
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => data_get($invoice, 'payment_intent') ?: $invoice->id,
            'stripe_invoice_id' => $invoice->id,
            'stripe_payment_intent_id' => data_get($invoice, 'payment_intent'),
            'payer_id' => data_get($invoice, 'customer') ?: data_get($stripeSubscription, 'customer'),
            'payer_email' => data_get($invoice, 'customer_email') ?: optional($subscription->user)->email,
            'type' => 2,
            'status' => Transaction::STATUS_PAID,
        ]);

        if ($transactionOccurredAt) {
            $transaction->forceFill([
                'created_at' => $transactionOccurredAt,
                'updated_at' => $transactionOccurredAt,
            ])->saveQuietly();
        }

        app(AffiliateCommissionService::class)->createForTransaction(
            $transaction->fresh(['user.subscription']),
            $subscription
        );
    }

    protected function resolveUserForStripeSubscription($stripeSubscription, ?int $fallbackUserId = null): ?User
    {
        $userId = (int) data_get($stripeSubscription, 'metadata.user_id');

        if ($userId > 0) {
            return User::find($userId);
        }

        if ($fallbackUserId) {
            return User::find($fallbackUserId);
        }

        $stripeCustomerId = data_get($stripeSubscription, 'customer');

        if ($stripeCustomerId) {
            return User::where('stripe_customer_id', $stripeCustomerId)->first();
        }

        return null;
    }

    protected function resolvePlanForStripeSubscription($stripeSubscription, ?StripeInvoice $invoice = null): ?Plan
    {
        $stripePriceCandidates = array_filter(array_values(array_unique(array_merge(
            $this->extractStripePriceIdsFromInvoice($invoice),
            [data_get($stripeSubscription, 'items.data.0.price.id')]
        ))));

        foreach ($stripePriceCandidates as $stripePriceId) {
            $plan = Plan::where('stripe_price_id', $stripePriceId)->first();

            if ($plan) {
                return $plan;
            }
        }

        $planId = (int) data_get($stripeSubscription, 'metadata.plan_id');

        if ($planId > 0) {
            $plan = Plan::find($planId);

            if ($plan) {
                return $plan;
            }
        }

        $invoiceMetadataPlanId = (int) data_get($invoice, 'parent.subscription_details.metadata.plan_id');

        return $invoiceMetadataPlanId > 0 ? Plan::find($invoiceMetadataPlanId) : null;
    }

    protected function extractStripePriceIdsFromInvoice(?StripeInvoice $invoice): array
    {
        if (!$invoice) {
            return [];
        }

        return collect(data_get($invoice, 'lines.data', []))
            ->flatMap(function ($line) {
                return [
                    data_get($line, 'price.id'),
                    data_get($line, 'pricing.price_details.price'),
                    data_get($line, 'parent.subscription_item_details.price.id'),
                ];
            })
            ->filter(fn ($priceId) => is_string($priceId) && $priceId !== '')
            ->unique()
            ->values()
            ->all();
    }

    protected function retrieveStripeSubscription(string $subscriptionId)
    {
        $this->configure();

        return StripeSubscriptionApi::retrieve($subscriptionId);
    }

    protected function resolveLifecycleNowFromStripeSubscription($stripeSubscription): Carbon
    {
        $testClockId = data_get($stripeSubscription, 'test_clock');

        if (empty($testClockId)) {
            $currentPeriodStart = $this->timestampToCarbon(data_get($stripeSubscription, 'current_period_start'));

            if ($currentPeriodStart && $currentPeriodStart->greaterThan(now())) {
                return $currentPeriodStart;
            }

            return now();
        }

        try {
            $this->configure();

            $testClock = StripeTestClock::retrieve($testClockId);
            $frozenTime = $this->timestampToCarbon(data_get($testClock, 'frozen_time'));

            if ($frozenTime) {
                return $frozenTime;
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to resolve Stripe test clock time for subscription lifecycle.', [
                'stripe_subscription_id' => data_get($stripeSubscription, 'id'),
                'stripe_test_clock_id' => $testClockId,
                'error' => $e->getMessage(),
            ]);
        }

        return now();
    }

    protected function shouldRefreshLocalSubscriptionState(Subscription $subscription): bool
    {
        // Stripe can end a trial early or advance its test clock independently of Laravel.
        if ($subscription->stripe_status === 'trialing' || $subscription->cancel_at_period_end) {
            return true;
        }

        if ($subscription->isBillingRecoveryRequired()) {
            return true;
        }

        if (
            in_array($subscription->stripe_status, ['unpaid', 'incomplete_expired'], true)
            || !is_null($subscription->billing_action_required_at)
        ) {
            return true;
        }

        return !is_null($subscription->current_period_end_at)
            && $subscription->current_period_end_at->isPast();
    }

    public function ensureExpiredAdminNotification(Subscription $subscription, ?Carbon $notifiedAt = null): void
    {
        if (
            !Subscription::hasLifecycleColumn('expired_admin_notified_at')
            || !$subscription->isExpired()
        ) {
            return;
        }

        $notificationLink = route('admin.subscriptions.edit', $subscription->id);
        $existingNotification = AdminNotification::where('link', $notificationLink)
            ->where('title', 'Expired Stripe subscription')
            ->exists();

        if (!$existingNotification) {
            adminNotify(
                'Expired Stripe subscription',
                asset('images/notifications/comment.png'),
                $notificationLink
            );
        }

        if (is_null($subscription->expired_admin_notified_at) || !$existingNotification) {
            $subscription->forceFill([
                'expired_admin_notified_at' => $notifiedAt ?: now(),
            ])->saveQuietly();
        }
    }

    protected function clearLocalBillingActionRequired(?Subscription $subscription): void
    {
        if (
            !$subscription
            || !Subscription::hasLifecycleColumn('billing_action_required_at')
            || is_null($subscription->billing_action_required_at)
        ) {
            return;
        }

        $subscription->clearBillingActionRequired();
        $subscription->save();
    }

    protected function sendImmediateBillingRecoveryReminder(?Subscription $subscription, ?Carbon $now = null): void
    {
        if (!$subscription) {
            return;
        }

        try {
            app(SubscriptionBillingRecoveryReminderService::class)
                ->sendReminderIfDue($subscription, $now);
        } catch (\Throwable $e) {
            Log::warning('Failed to send immediate billing recovery reminder.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function markInvoiceTransactionPending(?Transaction $transaction, StripeInvoice $invoice): void
    {
        if (!$transaction || $transaction->isPaid()) {
            return;
        }

        $transaction->update([
            'payment_gateway_id' => $this->getGateway()->id,
            'payment_id' => data_get($invoice, 'payment_intent') ?: $transaction->payment_id,
            'stripe_invoice_id' => $invoice->id,
            'stripe_payment_intent_id' => data_get($invoice, 'payment_intent'),
            'payer_id' => data_get($invoice, 'customer'),
            'payer_email' => data_get($invoice, 'customer_email') ?: $transaction->payer_email,
            'status' => Transaction::STATUS_PENDING,
        ]);
    }

    protected function attemptOutstandingInvoiceRecovery(Subscription $subscription, string $paymentMethodId): void
    {
        if (!$subscription->isStripeManaged() || empty($subscription->stripe_subscription_id)) {
            return;
        }

        try {
            $openInvoices = StripeInvoice::all([
                'subscription' => $subscription->stripe_subscription_id,
                'status' => 'open',
                'limit' => 100,
            ]);

            $invoicesToPay = collect(data_get($openInvoices, 'data', []))
                ->filter(function ($invoice) {
                    return !empty(data_get($invoice, 'id'));
                })
                ->sortBy(function ($invoice) {
                    return (int) data_get($invoice, 'created');
                })
                ->values();

            foreach ($invoicesToPay as $openInvoice) {
                $invoiceId = data_get($openInvoice, 'id');

                try {
                    $invoice = StripeInvoice::retrieve($invoiceId);

                    $invoice->pay([
                        'payment_method' => $paymentMethodId,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Failed to recover overdue Stripe invoice after payment method update.', [
                        'subscription_id' => $subscription->id,
                        'stripe_subscription_id' => $subscription->stripe_subscription_id,
                        'stripe_invoice_id' => $invoiceId,
                        'error' => $e->getMessage(),
                    ]);

                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list open Stripe invoices during payment method recovery.', [
                'subscription_id' => $subscription->id,
                'stripe_subscription_id' => $subscription->stripe_subscription_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function resolveActionRequiredInvoice(Subscription $subscription)
    {
        $invoiceId = $subscription->billing_action_required_invoice_id ?: $subscription->latest_invoice_id;

        if (
            !Subscription::hasLifecycleColumn('billing_action_required_at')
            || is_null($subscription->billing_action_required_at)
            || empty($invoiceId)
        ) {
            return null;
        }

        try {
            return StripeInvoice::retrieve($invoiceId);
        } catch (\Throwable $e) {
            Log::warning('Failed to retrieve Stripe invoice that requires customer action.', [
                'subscription_id' => $subscription->id,
                'stripe_invoice_id' => $invoiceId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    protected function resolveOverdueStartedAtFromFailedInvoice(StripeInvoice $invoice, $stripeSubscription): ?Carbon
    {
        $oldestOpenInvoiceAt = $this->resolveOverdueStartedAtFromStripeSubscription($stripeSubscription);

        if ($oldestOpenInvoiceAt) {
            return $oldestOpenInvoiceAt;
        }

        return $this->timestampToCarbon(data_get($invoice, 'created'));
    }

    protected function resolveOverdueStartedAtFromStripeSubscription($stripeSubscription): ?Carbon
    {
        $subscriptionId = data_get($stripeSubscription, 'id');

        if (empty($subscriptionId)) {
            return null;
        }

        try {
            $openInvoices = StripeInvoice::all([
                'subscription' => $subscriptionId,
                'status' => 'open',
                'limit' => 100,
            ]);

            $oldestOpenInvoice = collect(data_get($openInvoices, 'data', []))
                ->filter(function ($openInvoice) {
                    return !empty(data_get($openInvoice, 'created'));
                })
                ->sortBy(function ($openInvoice) {
                    return (int) data_get($openInvoice, 'created');
                })
                ->first();

            if ($oldestOpenInvoice) {
                return $this->timestampToCarbon(data_get($oldestOpenInvoice, 'created'));
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to resolve earliest open Stripe invoice while calculating overdue start.', [
                'stripe_subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    protected function resolveStripeSubscriptionItemId(Subscription $subscription): string
    {
        $stripeSubscription = $this->retrieveStripeSubscription($subscription->stripe_subscription_id);
        $itemId = data_get($stripeSubscription, 'items.data.0.id');

        if (empty($itemId)) {
            throw new \RuntimeException('Unable to resolve the active Stripe subscription item.');
        }

        return $itemId;
    }

    protected function createTaxRateForUser(User $user, ?string $idempotencyKey = null): ?string
    {
        $countryName = data_get($user->address, 'country');

        if (empty($countryName)) {
            return null;
        }

        $taxPercentage = (float) countryTax($countryName);

        if ($taxPercentage <= 0) {
            return null;
        }

        $this->configure();

        $taxRate = StripeTaxRate::create([
            'display_name' => 'Tax',
            'description' => 'Local recurring subscription tax',
            'jurisdiction' => $countryName,
            'percentage' => $taxPercentage,
            'inclusive' => false,
        ], $idempotencyKey ? ['idempotency_key' => $idempotencyKey] : null);

        return $taxRate->id;
    }

    protected function buildCheckoutDiscounts(Transaction $transaction, ?string $idempotencyKey = null): array
    {
        if (!$transaction->coupon || (float) $transaction->coupon->percentage <= 0) {
            return [];
        }

        $this->configure();

        $coupon = StripeCoupon::create([
            'duration' => 'once',
            'percent_off' => (float) $transaction->coupon->percentage,
            'name' => sprintf('Local coupon %s', $transaction->coupon->code),
            'metadata' => [
                'local_coupon_id' => (string) $transaction->coupon->id,
                'checkout_id' => $transaction->checkout_id,
            ],
        ], $idempotencyKey ? ['idempotency_key' => $idempotencyKey] : null);

        return [[
            'coupon' => $coupon->id,
        ]];
    }

    protected function buildTransactionMetadata(Transaction $transaction): array
    {
        return [
            'transaction_id' => (string) $transaction->id,
            'checkout_id' => (string) $transaction->checkout_id,
            'user_id' => (string) $transaction->user_id,
            'plan_id' => (string) $transaction->plan_id,
            'transaction_type' => (string) $transaction->type,
        ];
    }

    protected function mapStripeStatusToLocalStatus(?string $stripeStatus): int
    {
        return in_array($stripeStatus, ['active', 'trialing', 'past_due'], true)
            ? Subscription::STATUS_ACTIVE
            : Subscription::STATUS_CANCELLED;
    }

    protected function timestampToCarbon($timestamp): ?Carbon
    {
        if (empty($timestamp)) {
            return null;
        }

        return Carbon::createFromTimestamp($timestamp, date_default_timezone_get());
    }

    protected function resolveInvoiceTransactionAt(StripeInvoice $invoice): ?Carbon
    {
        return $this->timestampToCarbon(data_get($invoice, 'status_transitions.paid_at'))
            ?: $this->timestampToCarbon(data_get($invoice, 'lines.data.0.period.start'))
            ?: $this->timestampToCarbon(data_get($invoice, 'period_start'))
            ?: $this->timestampToCarbon(data_get($invoice, 'created'));
    }

    protected function extractDefaultPaymentMethodId($stripeSubscription): ?string
    {
        $defaultPaymentMethod = data_get($stripeSubscription, 'default_payment_method');

        if (is_string($defaultPaymentMethod) && !empty($defaultPaymentMethod)) {
            return $defaultPaymentMethod;
        }

        return data_get($stripeSubscription, 'default_payment_method.id');
    }

    protected function extractInvoiceAmounts(StripeInvoice $invoice): array
    {
        $taxAmountCents = collect(data_get($invoice, 'total_tax_amounts', []))->sum('amount');
        $subtotalExcludingTax = data_get($invoice, 'subtotal_excluding_tax');

        if (is_null($subtotalExcludingTax)) {
            $subtotalExcludingTax = max(0, (int) data_get($invoice, 'subtotal', 0) - (int) $taxAmountCents);
        }

        return [
            round($subtotalExcludingTax / 100, 2),
            round($taxAmountCents / 100, 2),
            round(((int) data_get($invoice, 'total', 0)) / 100, 2),
        ];
    }

    protected function resolveDefaultPaymentMethod(?string $paymentMethodId, array $paymentMethods): ?array
    {
        if (empty($paymentMethodId)) {
            return null;
        }

        foreach ($paymentMethods as $paymentMethod) {
            if (data_get($paymentMethod, 'id') === $paymentMethodId) {
                return $this->formatStripePaymentMethod($paymentMethod);
            }
        }

        try {
            return $this->formatStripePaymentMethod($this->retrieveStripePaymentMethod($paymentMethodId));
        } catch (\Throwable $e) {
            Log::warning('Failed to retrieve Stripe payment method for billing overview.', [
                'payment_method_id' => $paymentMethodId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    protected function formatStripePaymentMethod($paymentMethod): ?array
    {
        if (data_get($paymentMethod, 'type') !== 'card') {
            return null;
        }

        return [
            'id' => data_get($paymentMethod, 'id'),
            'brand' => Str::title((string) data_get($paymentMethod, 'card.brand', 'card')),
            'last4' => data_get($paymentMethod, 'card.last4'),
            'exp_month' => data_get($paymentMethod, 'card.exp_month'),
            'exp_year' => data_get($paymentMethod, 'card.exp_year'),
            'display_expiry' => sprintf(
                '%02d/%s',
                (int) data_get($paymentMethod, 'card.exp_month'),
                data_get($paymentMethod, 'card.exp_year')
            ),
        ];
    }

    protected function formatStripeInvoice($invoice, bool $forceActionRequired = false): array
    {
        $invoiceAmount = (int) data_get($invoice, 'total', data_get($invoice, 'amount_paid', 0));
        $status = $forceActionRequired
            ? 'Action Required'
            : Str::title(str_replace('_', ' ', (string) data_get($invoice, 'status', 'open')));
        $invoiceId = data_get($invoice, 'id');

        return [
            'id' => data_get($invoice, 'id'),
            'number' => data_get($invoice, 'number') ?: Str::upper((string) data_get($invoice, 'id')),
            'status' => $status,
            'amount' => round($invoiceAmount / 100, 2),
            'formatted_amount' => priceFormat(round($invoiceAmount / 100, 2)),
            'currency' => strtoupper((string) data_get($invoice, 'currency', settings('currency')->code)),
            'description' => data_get($invoice, 'lines.data.0.description')
                ?: data_get($invoice, 'description')
                ?: 'Subscription charge',
            'date' => $this->timestampToCarbon(data_get($invoice, 'created')),
            'hosted_invoice_url' => $this->trustedUrlService->sanitize(
                data_get($invoice, 'hosted_invoice_url'),
                'hosted_invoice_url',
                ['invoice_id' => $invoiceId]
            ),
            'invoice_pdf' => $this->trustedUrlService->sanitize(
                data_get($invoice, 'invoice_pdf'),
                'invoice_pdf',
                ['invoice_id' => $invoiceId]
            ),
        ];
    }

    protected function requireStripeManagedSubscription(User $user): Subscription
    {
        $subscription = $user->subscription;

        if (!$subscription || !$subscription->isStripeManaged()) {
            throw new \RuntimeException('Only Stripe-managed subscriptions can be managed here.');
        }

        return $subscription;
    }

    protected function requireBillingCustomerId(User $user): string
    {
        $this->configure();

        if (!$user->hasStripeCustomer()) {
            Log::warning('Stripe billing action rejected because the user has no stored Stripe customer.', [
                'user_id' => $user->id,
            ]);

            throw new \RuntimeException('No valid Stripe billing customer is available for this account.');
        }

        try {
            $customer = $this->retrieveStripeCustomer($user->stripe_customer_id);
        } catch (\Throwable $e) {
            Log::warning('Stripe billing action rejected because the stored Stripe customer could not be retrieved.', [
                'user_id' => $user->id,
                'stripe_customer_id' => $user->stripe_customer_id,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException('No valid Stripe billing customer is available for this account.');
        }

        if (empty($customer->id) || !empty($customer->deleted)) {
            Log::warning('Stripe billing action rejected because the stored Stripe customer is invalid.', [
                'user_id' => $user->id,
                'stripe_customer_id' => $user->stripe_customer_id,
            ]);

            throw new \RuntimeException('No valid Stripe billing customer is available for this account.');
        }

        $metadataUserId = (string) data_get($customer, 'metadata.user_id');

        if ($metadataUserId !== '' && $metadataUserId !== (string) $user->id) {
            Log::warning('Stripe billing action rejected because the stored Stripe customer belongs to another user.', [
                'user_id' => $user->id,
                'stripe_customer_id' => $user->stripe_customer_id,
                'metadata_user_id' => $metadataUserId,
            ]);

            throw new \RuntimeException('This Stripe billing customer does not belong to your account.');
        }

        return (string) $customer->id;
    }

    protected function createStripeBillingPortalSession(array $payload)
    {
        $this->configure();

        return BillingPortalSession::create($payload);
    }

    protected function listStripeInvoices(array $payload)
    {
        $this->configure();

        return StripeInvoice::all($payload);
    }

    protected function listStripePaymentMethods(array $payload)
    {
        $this->configure();

        return StripePaymentMethod::all($payload);
    }

    protected function createStripeSetupIntent(array $payload): StripeSetupIntent
    {
        $this->configure();

        return StripeSetupIntent::create($payload);
    }

    protected function retrieveStripeSetupIntent(string $setupIntentId): StripeSetupIntent
    {
        $this->configure();

        return StripeSetupIntent::retrieve($setupIntentId);
    }

    protected function retrieveStripeCustomer(string $customerId)
    {
        $this->configure();

        return StripeCustomer::retrieve($customerId);
    }

    protected function retrieveStripePaymentMethod(string $paymentMethodId)
    {
        $this->configure();

        return StripePaymentMethod::retrieve($paymentMethodId);
    }

    protected function attachStripePaymentMethod(string $paymentMethodId, array $payload): void
    {
        $this->configure();

        StripePaymentMethod::attach($paymentMethodId, $payload);
    }

    protected function updateStripeCustomer(string $customerId, array $payload)
    {
        $this->configure();

        return StripeCustomer::update($customerId, $payload);
    }

    protected function updateStripeSubscription(string $subscriptionId, array $payload)
    {
        $this->configure();

        return StripeSubscriptionApi::update($subscriptionId, $payload);
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return in_array($sqlState, ['23000', '23505', '19'], true);
    }
}
