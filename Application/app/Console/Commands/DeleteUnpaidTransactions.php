<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\StripeBillingService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DeleteUnpaidTransactions extends Command
{
    protected $signature = 'transactions:unpaid-delete';

    protected $description = 'Delete unpaid transactions';

    public function handle(StripeBillingService $stripeBillingService)
    {
        $transactions = Transaction::where('created_at', '<=', Carbon::now()->subHour())->whereIn('status', [0, 1])->get();
        foreach ($transactions as $transaction) {
            if ($transaction->trial_days > 0 && $transaction->trial_browser_hash && $transaction->stripe_checkout_session_id) {
                try {
                    if (!$stripeBillingService->reconcileTrialCheckoutForCleanup($transaction)) {
                        continue;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    continue;
                }
            }

            $transaction->delete();
        }
    }
}
