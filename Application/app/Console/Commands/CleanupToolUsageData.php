<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\FingerprintService;

class CleanupToolUsageData extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'tools:cleanup-usage-data {--days=90 : Number of days to keep}';

    /**
     * The console command description.
     */
    protected $description = 'Clean up old tool usage tracking data';

    /**
     * Execute the console command.
     */
    public function handle(FingerprintService $fingerprintService): int
    {
        $days = (int) $this->option('days');
        
        $this->info("Cleaning up tool usage data older than {$days} days...");
        
        try {
            $fingerprintService->cleanupOldData($days);
            if (\Illuminate\Support\Facades\Schema::hasTable('tool_analytics_daily')) {
                \Illuminate\Support\Facades\DB::table('tool_analytics_daily')
                    ->where('usage_date', '<', now()->subDays($days)->toDateString())->delete();
            }
            
            $this->info('Cleanup completed successfully!');
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Cleanup failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
