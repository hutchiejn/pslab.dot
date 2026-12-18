<?php

namespace App\Http\Controllers\Gateways;

use App\Http\Controllers\Controller;
use App\Services\StripeBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;

class StripeWebhookController extends Controller
{
    public function handle(Request $request, StripeBillingService $stripeBillingService)
    {
        try {
            $event = $stripeBillingService->constructWebhookEvent(
                $request->getContent(),
                $request->header('Stripe-Signature')
            );
        } catch (SignatureVerificationException $e) {
            Log::warning('Stripe webhook signature verification failed.', [
                'error' => $e->getMessage(),
            ]);

            return response('Invalid signature.', 400);
        } catch (\UnexpectedValueException $e) {
            Log::warning('Stripe webhook payload was invalid.', [
                'error' => $e->getMessage(),
            ]);

            return response('Invalid payload.', 400);
        } catch (\Throwable $e) {
            Log::error('Stripe webhook could not be initialized.', [
                'error' => $e->getMessage(),
            ]);

            return response('Webhook configuration error.', 500);
        }

        try {
            switch ($event->type) {
                case 'checkout.session.completed':
                    $stripeBillingService->handleCheckoutSessionWebhook($event->data->object);
                    break;

                case 'invoice.paid':
                    $stripeBillingService->handleInvoicePaid($event->data->object);
                    break;

                case 'invoice.payment_failed':
                    $stripeBillingService->handleInvoicePaymentFailed($event->data->object);
                    break;

                case 'invoice.payment_action_required':
                    $stripeBillingService->handleInvoicePaymentActionRequired($event->data->object);
                    break;

                case 'customer.subscription.created':
                    $stripeBillingService->handleSubscriptionCreated($event->data->object);
                    break;

                case 'customer.subscription.updated':
                    $stripeBillingService->handleSubscriptionUpdated($event->data->object);
                    break;

                case 'customer.subscription.deleted':
                    $stripeBillingService->handleSubscriptionDeleted($event->data->object);
                    break;
            }
        } catch (\Throwable $e) {
            Log::error('Stripe webhook handling failed.', [
                'event_type' => $event->type,
                'error' => $e->getMessage(),
            ]);

            return response('Webhook handling failed.', 500);
        }

        return response('Webhook handled.', 200);
    }
}
