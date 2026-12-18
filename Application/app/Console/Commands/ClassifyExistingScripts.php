<?php

namespace App\Console\Commands;

use App\Models\Script;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

class ClassifyExistingScripts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scripts:classify {--script-id= : Specific script ID to classify}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run classifier on existing scripts that have Excel files but no classifier data';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $scriptId = $this->option('script-id');
        
        if ($scriptId) {
            $scripts = Script::where('id', $scriptId)->get();
            if ($scripts->isEmpty()) {
                $this->error("Script with ID {$scriptId} not found.");
                return 1;
            }
        } else {
            // Get scripts that have upload_path but no classifier data
            $scripts = Script::whereNotNull('upload_path')
                ->where(function($query) {
                    $query->whereNull('marketplace_status')
                          ->orWhereNull('pros')
                          ->orWhereNull('cons');
                })
                ->get();
        }

        if ($scripts->isEmpty()) {
            $this->info('No scripts found that need classification.');
            return 0;
        }

        $this->info("Found {$scripts->count()} script(s) to classify.");
        $bar = $this->output->createProgressBar($scripts->count());
        $bar->start();

        $metricsUpdater = app(ScriptMetricsUpdater::class);
        $successCount = 0;
        $errorCount = 0;

        foreach ($scripts as $script) {
            try {
                $this->newLine();
                $this->info("Processing: {$script->name} (ID: {$script->id})");

                // Get the storage provider
                $storageProvider = storageProvider();
                if (!$storageProvider) {
                    throw new \Exception('Storage provider not configured.');
                }
                
                $disk = \Storage::disk($storageProvider->alias);
                
                // Check if file exists in storage
                if (!$disk->exists($script->upload_path)) {
                    throw new \Exception('Trading data file not found in storage.');
                }
                
                // Get the file content and create a temporary file
                $fileContent = $disk->get($script->upload_path);
                $tempPath = sys_get_temp_dir() . '/' . basename($script->upload_path);
                file_put_contents($tempPath, $fileContent);
                
                // Create UploadedFile instance from temporary file
                $file = new UploadedFile(
                    $tempPath,
                    basename($script->upload_path),
                    mime_content_type($tempPath),
                    null,
                    true // test mode - don't validate
                );
                
                // Update metrics (this will trigger the classifier)
                $metricsUpdater->updateMetricsFromFile(
                    $script, 
                    $file,
                    $script->order_size ?? 100,
                    $script->leverage ?? 1
                );
                
                // Clean up temporary file
                if (file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                
                $successCount++;
                $this->info("✓ Successfully classified: {$script->name}");
                
            } catch (\Exception $e) {
                $errorCount++;
                $this->error("✗ Failed to classify {$script->name}: " . $e->getMessage());
                
                // Clean up temporary file on error
                if (isset($tempPath) && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
            }
            
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        
        $this->info("Classification complete!");
        $this->info("Success: {$successCount}");
        if ($errorCount > 0) {
            $this->warn("Errors: {$errorCount}");
        }

        return 0;
    }
}
