<?php

namespace App\Console\Commands;

use App\Models\Script;
use Illuminate\Console\Command;

class RecalculateAverageProfitCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scripts:recalculate-average-profit';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate average_profit using correct formula (365/12 = 30.4167 days per month)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Recalculating average_profit for all scripts...');
        
        $scripts = Script::whereNotNull('default_performance')->get();
        
        if ($scripts->isEmpty()) {
            $this->warn('No scripts found with default_performance data.');
            return 0;
        }
        
        $updated = 0;
        $bar = $this->output->createProgressBar($scripts->count());
        $bar->start();
        
        foreach ($scripts as $script) {
            $defaultPerformance = $script->default_performance;
            
            if (is_array($defaultPerformance) && isset($defaultPerformance['metrics'])) {
                $metrics = $defaultPerformance['metrics'];
                
                // Get the required values
                $avgRawPnlPerDay = $metrics['avg_raw_pnl_per_day'] ?? null;
                $totalDays = $metrics['total_days'] ?? 0;
                
                if ($avgRawPnlPerDay !== null && $totalDays > 0) {
                    // Recalculate using exact average: 365 days / 12 months = 30.4167 days per month
                    $averageProfit = $avgRawPnlPerDay * 30.4167;
                    
                    $script->update([
                        'average_profit' => round($averageProfit, 2)
                    ]);
                    
                    $updated++;
                }
            }
            
            $bar->advance();
        }
        
        $bar->finish();
        $this->newLine(2);
        $this->info("Successfully recalculated average_profit for {$updated} script(s).");
        
        return 0;
    }
}
