<?php

namespace App\Console\Commands;

use App\Models\Script;
use Illuminate\Console\Command;

class UpdateProfitFactorInMetrics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scripts:update-profit-factor-metrics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update default_performance metrics to include profit_factor from script column';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Updating profit_factor in default_performance metrics...');
        
        $scripts = Script::whereNotNull('default_performance')
            ->whereNotNull('profit_factor')
            ->get();
        
        if ($scripts->isEmpty()) {
            $this->warn('No scripts found with both default_performance and profit_factor.');
            return 0;
        }
        
        $updated = 0;
        $bar = $this->output->createProgressBar($scripts->count());
        $bar->start();
        
        foreach ($scripts as $script) {
            $defaultPerformance = $script->default_performance;
            
            if (is_array($defaultPerformance) && isset($defaultPerformance['metrics'])) {
                // Add profit_factor to metrics if not already present
                if (!isset($defaultPerformance['metrics']['profit_factor']) && $script->profit_factor !== null) {
                    $defaultPerformance['metrics']['profit_factor'] = $script->profit_factor;
                    
                    // Also add max_drawdown_percent if available
                    if (!isset($defaultPerformance['metrics']['max_drawdown_percent']) && $script->max_drawdown_percent !== null) {
                        $defaultPerformance['metrics']['max_drawdown_percent'] = $script->max_drawdown_percent;
                    }
                    
                    $script->update(['default_performance' => $defaultPerformance]);
                    $updated++;
                }
            }
            
            $bar->advance();
        }
        
        $bar->finish();
        $this->newLine(2);
        $this->info("Successfully updated {$updated} script(s).");
        
        return 0;
    }
}
