<?php

namespace App\Console\Commands;

use App\Services\AffiliateTestDataResetService;
use Illuminate\Console\Command;

class ResetAffiliateTestData extends Command
{
    protected $signature = 'affiliates:reset-test-data {--force : Run without confirmation}';

    protected $description = 'Delete all non-demo users and clear affiliate commission test data';

    public function handle(AffiliateTestDataResetService $resetService): int
    {
        $summary = $resetService->summary();

        $this->newLine();
        $this->info('Affiliate test data reset summary');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Users before', $summary['users_before']],
                ['Non-demo users before', $summary['non_demo_users_before']],
                ['Affiliate commissions before', $summary['affiliate_commissions_before']],
                ['Affiliate payout requests before', $summary['affiliate_payout_requests_before']],
                ['Affiliate payout details before', $summary['affiliate_payout_details_before']],
            ]
        );

        if (!$this->option('force')) {
            if (!$this->confirm('Delete all non-demo users and clear affiliate test data?', false)) {
                $this->warn('Reset cancelled.');

                return self::SUCCESS;
            }
        }

        $result = $resetService->reset();

        $this->newLine();
        $this->info('Affiliate test data reset complete.');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Deleted non-demo users', $result['deleted_non_demo_users']],
                ['Deleted affiliate commissions', $result['deleted_affiliate_commissions']],
                ['Deleted affiliate payout requests', $result['deleted_affiliate_payout_requests']],
                ['Deleted affiliate payout details', $result['deleted_affiliate_payout_details']],
                ['Users after', $result['users_after']],
                ['Non-demo users after', $result['non_demo_users_after']],
                ['Affiliate commissions after', $result['affiliate_commissions_after']],
                ['Affiliate payout requests after', $result['affiliate_payout_requests_after']],
                ['Affiliate payout details after', $result['affiliate_payout_details_after']],
            ]
        );

        $this->line('Remaining demo users: ' . implode(', ', $result['remaining_demo_users']));

        return self::SUCCESS;
    }
}
