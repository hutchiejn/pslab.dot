<?php

namespace App\Console\Commands;

use App\Models\Script;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class UpdateMaxDrawdownCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scripts:update-max-drawdown';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update max drawdown percentage for all scripts with uploaded Excel files';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(ScriptMetricsUpdater $updater)
    {
        $this->info('Starting max drawdown update for scripts...');
        
        // Get all scripts that have upload_path but no max_drawdown_percent
        $scripts = Script::whereNotNull('upload_path')
            ->whereNull('max_drawdown_percent')
            ->get();
        
        if ($scripts->isEmpty()) {
            $this->info('No scripts found that need max drawdown update.');
            return Command::SUCCESS;
        }
        
        $this->info("Found {$scripts->count()} scripts to update.");
        $progressBar = $this->output->createProgressBar($scripts->count());
        $progressBar->start();
        
        $updated = 0;
        $failed = 0;
        
        foreach ($scripts as $script) {
            try {
                // Get storage provider
                $storageProvider = storageProvider();
                if (!$storageProvider) {
                    $this->error("\nStorage provider not configured for script: {$script->name}");
                    $failed++;
                    $progressBar->advance();
                    continue;
                }
                
                $disk = Storage::disk($storageProvider->alias);
                
                // Check if file exists
                if (!$disk->exists($script->upload_path)) {
                    $this->warn("\nFile not found for script: {$script->name} (Path: {$script->upload_path})");
                    $failed++;
                    $progressBar->advance();
                    continue;
                }
                
                // Get file content
                $fileContent = $disk->get($script->upload_path);
                
                // Create temporary file
                $tempFilePath = sys_get_temp_dir() . '/' . uniqid('max_dd_') . '_' . basename($script->upload_path);
                file_put_contents($tempFilePath, $fileContent);
                
                // Create UploadedFile instance
                $file = new \Illuminate\Http\UploadedFile(
                    $tempFilePath,
                    basename($script->upload_path),
                    $disk->mimeType($script->upload_path),
                    null,
                    true
                );
                
                // Extract max drawdown
                $maxDrawdownPercent = $updater->extractMaxDrawdownPercentFromExcel($file);
                
                // Clean up temp file
                @unlink($tempFilePath);
                
                if ($maxDrawdownPercent !== null) {
                    $script->max_drawdown_percent = $maxDrawdownPercent;
                    $script->save();
                    $updated++;
                } else {
                    $this->warn("\nCould not extract max drawdown for script: {$script->name}");
                    $failed++;
                }
                
            } catch (\Exception $e) {
                $this->error("\nError processing script {$script->name}: " . $e->getMessage());
                $failed++;
            }
            
            $progressBar->advance();
        }
        
        $progressBar->finish();
        $this->newLine(2);
        
        $this->info("Update complete!");
        $this->info("Successfully updated: {$updated} scripts");
        if ($failed > 0) {
            $this->warn("Failed to update: {$failed} scripts");
        }
        
        return Command::SUCCESS;
    }
}
