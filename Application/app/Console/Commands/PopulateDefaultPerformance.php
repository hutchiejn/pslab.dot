<?php

namespace App\Console\Commands;

use App\Models\Script;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PopulateDefaultPerformance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scripts:populate-default-performance {--script-id=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Populate default_performance data for scripts with Excel files';

    /**
     * Execute the console command.
     */
    public function handle(ScriptMetricsUpdater $updater)
    {
        $scriptId = $this->option('script-id');
        
        if ($scriptId) {
            $scripts = Script::where('id', $scriptId)->whereNotNull('upload_path')->get();
        } else {
            $scripts = Script::whereNotNull('upload_path')->get();
        }
        
        if ($scripts->isEmpty()) {
            $this->error('No scripts found with Excel files.');
            return 1;
        }
        
        $this->info("Found {$scripts->count()} script(s) to process.");
        
        foreach ($scripts as $script) {
            $this->info("Processing: {$script->name} (ID: {$script->id})");
            
            try {
                $storageProvider = storageProvider();
                
                if (!$storageProvider) {
                    $this->error("  ✗ Storage provider not configured");
                    continue;
                }
                
                $disk = Storage::disk($storageProvider->alias);
                
                if (!$disk->exists($script->upload_path)) {
                    $this->error("  ✗ File not found: {$script->upload_path}");
                    continue;
                }
                
                // Get file content from storage
                $fileContent = $disk->get($script->upload_path);
                
                // Create temporary file
                $tempFilePath = sys_get_temp_dir() . '/' . uniqid('populate_') . '_' . basename($script->upload_path);
                file_put_contents($tempFilePath, $fileContent);
                
                // Create UploadedFile instance
                $file = new UploadedFile(
                    $tempFilePath,
                    basename($script->upload_path),
                    $disk->mimeType($script->upload_path),
                    null,
                    true
                );
                
                // Update metrics
                $updater->updateMetricsFromFile($script, $file);
                
                // Clean up temp file
                @unlink($tempFilePath);
                
                $this->info("  ✓ Successfully updated default_performance");
                
            } catch (\Exception $e) {
                $this->error("  ✗ Error: " . $e->getMessage());
            }
        }
        
        $this->info("\nDone!");
        return 0;
    }
}
