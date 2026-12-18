<?php

namespace App\Http\Controllers\Admin\Scripts;

use App\Http\Controllers\Controller;
use App\Models\Engine;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\UploadedFile;
use App\Services\PlanScriptChangeService;
use App\Services\RichTextSanitizerService;
use App\Services\Trading\ScriptMetricsUpdater;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Http\Request;
use Validator;
use Exception;

class ScriptController extends Controller
{
    private $imageMimeTypes = ['image/png', 'image/jpg', 'image/jpeg'];

    public function __construct(
        protected PlanScriptChangeService $planScriptChangeService,
        protected RichTextSanitizerService $richTextSanitizer
    ) {
    }

    public function index()
    {
        $scripts = Script::query()
            ->select([
                'id',
                'name',
                'type',
                'is_enabled',
                'is_paid',
                'instrument',
                'timeframe',
                'category_id',
                'created_at',
                'slug',
            ])
            ->with(['category:id,name'])
            ->withCount('views')
            ->get();

        Script::withIncludedPlans($scripts);

        return view('admin.scripts.index', [
            'scripts' => $scripts
        ]);
    }

    public function create()
    {
        $categories = ScriptCategory::all();
        $categoryId = $categories->first()->id;
        $markets = \App\Models\Market::all();
        $plans = Plan::all();

        $uploadedFiles = UploadedFile::notExpired()->get();
        return view('admin.scripts.create', [
            'uploadedFiles' => $uploadedFiles,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'markets' => $markets,
            'plans' => $plans
        ]);
    }

    public function slug(Request $request)
    {
        $slug = null;
        if ($request->content != null) {
            $slug = SlugService::createSlug(Script::class, 'slug', $request->content);
        }
        return response()->json(['slug' => $slug]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'block_patterns', 'unique:scripts', 'max:255'],
            'slug' => ['required', 'string', 'block_patterns', 'unique:scripts', 'max:255'],
            'content' => ['required'],
            'short_description' => ['required', 'string', 'max:150'],
            'instrument' => ['required'],
            'market' => ['required', 'integer', 'exists:markets,id'],
            'timeframe' => ['required'],
            'category' => ['required'],
            'preview_image' => ['required'],
            'thumbnail' => ['required']
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        $itemFiles = $this->handleItemFiles($request);
        $thumbnail = $itemFiles->thumbnail;
        $previewImage = $itemFiles->preview_image;
        $screenshots = $itemFiles->screenshots;

        $itemFilesValues = collect([
            $itemFiles->thumbnail,
            $itemFiles->preview_image
        ])->filter();

        if ($itemFilesValues->unique()->count() !== $itemFilesValues->count()) {
            toastr()->error(admin_lang('You cannot use the same file in two different fields'));
            return back()->withInput();
        }

        // Handle Excel file upload
        $uploadPath = null;
        $originalFilename = null;
        
        if ($request->hasFile('trading_file')) {
            $file = $request->file('trading_file');
            $originalFilename = $file->getClientOriginalName();
            
            // Store the file using storage provider helper
            $uploadPath = storageFileUpload($file, 'scripts/excel');
        }

        // Auto-generate settings from leverage and timeframe
        $autoSettings = $this->generateSettingsFromParams($request->timeframe, $request->leverage, $request->setting);

        $script = Script::create([
            'name' => $request->name,
            'slug' => $request->slug,
            'type' => $request->type,
            'description' => $this->richTextSanitizer->sanitize($request->content),
            'short_description' => $request->short_description,
            'category_id' => $request->category,
            'market_id' => $request->market,
            'thumbnail' => $thumbnail,
            'preview_image' => $previewImage,
            'screenshots' => $screenshots,
            'instrument' => $request->instrument,
            'timeframe' => $request->timeframe,
            'backtesting_info' => $request->backtesting_info,
            'tradingview_script_url' => $request->tradingview_script_url,
            'pros' => array_filter($request->input('pros', [])),
            'cons' => array_filter($request->input('cons', [])),
            'who_its_for' => array_filter($request->input('who_its_for', [])),
            'not_for' => array_filter($request->input('not_for', [])),
            'important_note' => $request->important_note,
            'analysis_data' => $request->analysis_data ? json_decode($request->analysis_data, true) : null,
            'chart_url' => $request->chart_url,
            'features' => $request->features,
            'performance_summary' => $request->performance,
            'settings' => $autoSettings,
            'order_size' => $request->order_size ?? 100,
            'leverage' => $request->leverage ?? 1,
            'upload_path' => $uploadPath,
            'original_filename' => $originalFilename,
            'backtest_data_updated_at' => $uploadPath ? now() : null,
        ]);

        // Calculate metrics if file was uploaded
        if ($uploadPath) {
            try {
                $metricsUpdater = app(\App\Services\Trading\ScriptMetricsUpdater::class);
                // Pass the order_size and leverage values that were just saved
                $metricsUpdater->updateMetricsFromFile(
                    $script->fresh(), 
                    $file,
                    $request->order_size ?? 100,
                    $request->leverage ?? 1
                );
            } catch (\Exception $e) {
                \Log::error('Failed to calculate metrics: ' . $e->getMessage());
            }
        }

        // Handle plan assignments
        $this->updatePlanAssignments($script, $request->input('plans', []));

        $this->handleFileDeletionAfterInsert($request);

        if ($script) {
            toastr()->success(admin_lang('Created Successfully'));
            return redirect()->route('admin.scripts.index');
        }
    }

    public function edit(Script $script)
    {
        $this->ensureCurrentDefaultPerformance($script);

        $categories = ScriptCategory::all();
        $categoryId = $categories->first()->id;
        $markets = \App\Models\Market::all();
        $uploadedFiles = UploadedFile::notExpired()->get();
        $plans = Plan::all();
        
        // Get plans that currently include this script
        // Try both integer and string versions for JSON compatibility
        $assignedPlans = Plan::where(function($query) use ($script) {
            $query->whereJsonContains('scripts', $script->id)
                  ->orWhereJsonContains('scripts', (string)$script->id);
        })->pluck('id')->toArray();

        return view('admin.scripts.edit', [
            'script' => $script,
            'uploadedFiles' => $uploadedFiles,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'markets' => $markets,
            'plans' => $plans,
            'assignedPlans' => $assignedPlans
        ]);
    }

    public function update(Request $request, Script $script)
    {
        $originalOrderSize = (float) ($script->order_size ?? 0);
        $originalLeverage = (float) ($script->leverage ?? 0);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'block_patterns', 'max:255', 'unique:scripts,name,' . $script->id],
            'slug' => ['required', 'alpha_dash', 'unique:scripts,slug,' . $script->id],
            'content' => ['required'],
            'short_description' => ['required', 'string', 'max:150'],
            'instrument' => ['required'],
            'timeframe' => ['required'],
            'market' => ['required', 'integer', 'exists:markets,id'],
            'category' => ['required'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        $itemFiles = $this->handleItemFiles($request, false, $script);
        $thumbnail = $itemFiles->thumbnail;
        $previewImage = $itemFiles->preview_image;
        $screenshots = $itemFiles->screenshots;

        $itemFilesValues = collect([
            $itemFiles->thumbnail,
            $itemFiles->preview_image
        ])->filter();

        if ($itemFilesValues->unique()->count() !== $itemFilesValues->count()) {
            toastr()->error(admin_lang('You cannot use the same file in two different fields'));
            return back()->withInput();
        }

        // Handle Excel file upload
        $uploadPath = $script->upload_path; // Keep existing if no new file
        $originalFilename = $script->original_filename;
        
        if ($request->hasFile('trading_file')) {
            $file = $request->file('trading_file');
            $originalFilename = $file->getClientOriginalName();
            
            // Store the file using storage provider helper
            $uploadPath = storageFileUpload($file, 'scripts/excel');
        }

        // Auto-generate settings from leverage and timeframe
        $autoSettings = $this->generateSettingsFromParams($request->timeframe, $request->leverage, $request->setting);

        // Prepare update data
        $updateData = [
            'name' => $request->name,
            'slug' => $request->slug,
            'type' => $request->type,
            'description' => $this->richTextSanitizer->sanitize($request->content),
            'short_description' => $request->short_description,
            'category_id' => $request->category,
            'market_id' => $request->market,
            'thumbnail' => $thumbnail,
            'preview_image' => $previewImage,
            'screenshots' => $screenshots,
            'instrument' => $request->instrument,
            'timeframe' => $request->timeframe,
            'backtesting_info' => $request->backtesting_info,
            'tradingview_script_url' => $request->tradingview_script_url,
            'who_its_for' => array_filter($request->input('who_its_for', [])),
            'important_note' => $request->important_note,
            'analysis_data' => $request->analysis_data ? json_decode($request->analysis_data, true) : $script->analysis_data,
            'chart_url' => $request->chart_url,
            'features' => $request->features,
            'performance_summary' => $request->performance,
            'settings' => $autoSettings,
            'order_size' => $request->order_size,
            'leverage' => $request->leverage,
            'upload_path' => $uploadPath,
            'original_filename' => $originalFilename,
            'backtest_data_updated_at' => $request->hasFile('trading_file') ? now() : $script->backtest_data_updated_at,
        ];

        // Only update classifier-generated fields if they are explicitly provided in the request
        // This prevents clearing auto-generated pros/cons when editing other fields
        if ($request->has('pros')) {
            $updateData['pros'] = array_filter($request->input('pros', []));
        }
        if ($request->has('cons')) {
            $updateData['cons'] = array_filter($request->input('cons', []));
        }
        if ($request->has('not_for')) {
            $updateData['not_for'] = array_filter($request->input('not_for', []));
        }

        $script->update($updateData);

        $newOrderSize = (float) ($request->order_size ?? $script->order_size ?? 100);
        $newLeverage = (float) ($request->leverage ?? $script->leverage ?? 1);
        $settingsChanged = $newOrderSize !== $originalOrderSize || $newLeverage !== $originalLeverage;

        // Recalculate metrics when a new file is uploaded or when the
        // stored order size / leverage changes against the same XLSX.
        if ($request->hasFile('trading_file')) {
            try {
                $metricsUpdater = app(\App\Services\Trading\ScriptMetricsUpdater::class);
                $metricsUpdater->updateMetricsFromFile(
                    $script->fresh(), 
                    $file,
                    $newOrderSize,
                    $newLeverage
                );
            } catch (\Exception $e) {
                \Log::error('Failed to calculate metrics: ' . $e->getMessage());
            }
        } elseif ($settingsChanged && $script->upload_path) {
            $this->refreshDefaultPerformanceFromStoredFile($script->fresh(), $newOrderSize, $newLeverage);
        }

        // Handle plan assignments
        $this->updatePlanAssignments($script, $request->input('plans', []));

        $this->handleFileDeletionAfterInsert($request);

        toastr()->success(admin_lang('Updated Successfully'));
        return back();
    }

    public function toggleStatus(Script $script)
    {
        $script->update([
            'is_enabled' => $script->isEnabled() ? 0 : 1,
        ]);

        toastr()->success(
            $script->isEnabled()
                ? admin_lang('Script enabled successfully')
                : admin_lang('Script disabled successfully')
        );

        return back();
    }

    public function destroy(Script $script)
    {
        // Remove this script from all plan JSON lists before deleting.
        $scriptId = (int) $script->id;
        $plans = Plan::all();

        foreach ($plans as $plan) {
            $oldScriptIds = array_map('intval', $plan->scripts ?? []);
            if (in_array($scriptId, $oldScriptIds, true)) {
                $newScriptIds = array_values(array_diff($oldScriptIds, [$scriptId]));
                $plan->update(['scripts' => $newScriptIds]);
                $this->planScriptChangeService->handle($plan, $oldScriptIds, $newScriptIds);
            }
        }

        $script->delete();

        toastr()->success(admin_lang('Deleted successfully'));
        return back();
    }

    public function planItems() 
    {
        return [
            ['id' => 1, 'name' => 'Fast setup'],
            ['id' => 2, 'name' => 'Responsive UI'],
        ];
    }

    private function handleItemFiles($request, $required = true, $existingScript = null)
    {
        $response['thumbnail'] = null;
        $response['preview_type'] = 'image';
        $response['preview_image'] = null;
        $response['screenshots'] = null;

        // Handle thumbnail
        if ($request->filled('thumbnail')) {
            // Check if keeping current file
            if ($request->thumbnail === 'current' && $existingScript && $existingScript->thumbnail) {
                $response['thumbnail'] = $existingScript->thumbnail;
            } else {
                $thumbnail = UploadedFile::where('id', $request->thumbnail)->notExpired()->first();
                if (!$thumbnail) {
                    throw new Exception(admin_lang('One or more of the selected files are expired or not exist'));
                }
                if (!in_array($thumbnail->mime_type, $this->imageMimeTypes)) {
                    throw new Exception(admin_lang('Thumbnail must be the type of JPG or PNG'));
                }
                $response['thumbnail'] = $thumbnail->path;
            }
        } else {
            if ($required) {
                throw new Exception(admin_lang(':field Cannot be empty', ['field' => 'Thumbnail']));
            } elseif ($existingScript && $existingScript->thumbnail) {
                // Keep existing thumbnail if not updating
                $response['thumbnail'] = $existingScript->thumbnail;
            }
        }

        // Handle preview image
        if ($request->filled('preview_image')) {
            // Check if keeping current file
            if ($request->preview_image === 'current' && $existingScript && $existingScript->preview_image) {
                $response['preview_image'] = $existingScript->preview_image;
            } else {
                $previewImage = UploadedFile::where('id', $request->preview_image)->notExpired()->first();
                if (!$previewImage) {
                    throw new Exception(admin_lang('One or more of the selected files are expired or not exist'));
                }
                if (!in_array($previewImage->mime_type, $this->imageMimeTypes)) {
                    throw new Exception(admin_lang('Preview image must be the type of JPG or PNG'));
                }
                $response['preview_image'] = $previewImage->path;
            }
        } else {
            if ($required) {
                throw new Exception(admin_lang(':field Cannot be empty', ['field' => 'Preview image']));
            } elseif ($existingScript && $existingScript->preview_image) {
                // Keep existing preview image if not updating
                $response['preview_image'] = $existingScript->preview_image;
            }
        }

        // Handle screenshots
        if ($request->filled('screenshots')) {
            if ($required && count($request->screenshots) < 0) {
                throw new Exception(admin_lang(':field Cannot be empty', ['field' => 'Screenshots']));
            }
            $screenshots = [];
            foreach ($request->screenshots as $screenshot) {
                // Check if it's a current screenshot
                if (strpos($screenshot, 'current_') === 0 && $existingScript && $existingScript->screenshots) {
                    $index = (int) str_replace('current_', '', $screenshot);
                    $existingScreenshots = is_array($existingScript->screenshots) ? $existingScript->screenshots : (array) $existingScript->screenshots;
                    if (isset($existingScreenshots[$index])) {
                        $screenshots[] = $existingScreenshots[$index];
                    }
                } else {
                    $screenshotFile = UploadedFile::where('id', $screenshot)->notExpired()->first();
                    if (!$screenshotFile) {
                        throw new Exception(admin_lang('One or more of the selected files are expired or not exist'));
                    }
                    if (!in_array($screenshotFile->mime_type, $this->imageMimeTypes)) {
                        throw new Exception(admin_lang('Screenshots must be the type of JPG or PNG'));
                    }
                    $screenshots[] = $screenshotFile->path;
                }
            }
            $response['screenshots'] = $screenshots;
        } elseif ($existingScript && $existingScript->screenshots) {
            // Keep existing screenshots if not updating
            $response['screenshots'] = $existingScript->screenshots;
        }

        return (object) $response;
    }

    private function handleFileDeletionAfterInsert($request, $item = null)
    {
        if ($request->filled('thumbnail')) {
            if ($item) {
                $item->deleteThumbnail();
            }
            $this->deleteUploadedFile($request->thumbnail);
        }

        if ($request->filled('preview_image')) {
            if ($item) {
                $item->deletePreviewImage();
            }
            $this->deleteUploadedFile($request->preview_image);
        }

        if ($request->filled('screenshots')) {
            if ($item) {
                $item->deleteScreenshots();
            }
            foreach ($request->screenshots as $screenshot) {
                $this->deleteUploadedFile($screenshot);
            }
        }
    }

    private function deleteUploadedFile($fileId)
    {
        $uploadedFile = UploadedFile::where('id', $fileId)->notExpired()->first();
        if ($uploadedFile) {
            $uploadedFile->delete();
        }
    }

    private function ensureCurrentDefaultPerformance(Script $script): void
    {
        if (!$script->upload_path) {
            return;
        }

        $defaultPerformance = $script->default_performance;
        $config = is_array($defaultPerformance) ? ($defaultPerformance['config'] ?? []) : [];
        $metrics = is_array($defaultPerformance) ? ($defaultPerformance['metrics'] ?? []) : [];
        $defaultPerformanceVersion = is_array($config) ? (int) ($config['default_performance_version'] ?? 0) : 0;
        $hasCurrentNetPnlConfig = is_array($config) && !empty($config['pnl_values_are_net']);
        $aggregateMetricsUseConfigValues = is_array($config) && !empty($config['aggregate_metrics_use_config_values']);
        $usesConfigScaledTradeBreakdown = is_array($config)
            && array_key_exists('trade_breakdown_uses_source_values', $config)
            && $config['trade_breakdown_uses_source_values'] === false;
        $hasTradeBreakdown = is_array($metrics) && !empty($metrics['trade_breakdown']);
        $hasCurrentDefaultPerformanceVersion = $defaultPerformanceVersion >= ScriptMetricsUpdater::DEFAULT_PERFORMANCE_SCHEMA_VERSION;

        if ($hasCurrentNetPnlConfig && $aggregateMetricsUseConfigValues && $usesConfigScaledTradeBreakdown && $hasTradeBreakdown && $hasCurrentDefaultPerformanceVersion) {
            return;
        }

        $orderSize = (float) ($config['order_size'] ?? $script->order_size ?? 100);
        $leverage = (float) ($config['leverage'] ?? $script->leverage ?? 1);

        $this->refreshDefaultPerformanceFromStoredFile($script, $orderSize, $leverage);
    }

    private function refreshDefaultPerformanceFromStoredFile(Script $script, float $orderSize, float $leverage): void
    {
        if (!$script->upload_path) {
            return;
        }

        $tempPath = null;

        try {
            $storageProvider = storageProvider();
            if (!$storageProvider) {
                return;
            }

            $disk = \Storage::disk($storageProvider->alias);
            if (!$disk->exists($script->upload_path)) {
                return;
            }

            $rawTempPath = tempnam(sys_get_temp_dir(), 'admin_script_perf_');
            if ($rawTempPath === false) {
                return;
            }

            $extension = pathinfo($script->upload_path, PATHINFO_EXTENSION) ?: 'xlsx';
            $tempPath = $rawTempPath . '.' . $extension;
            @unlink($rawTempPath);

            file_put_contents($tempPath, $disk->get($script->upload_path));

            $file = new \Illuminate\Http\UploadedFile(
                $tempPath,
                basename($script->upload_path),
                mime_content_type($tempPath),
                null,
                true
            );

            $metricsUpdater = app(\App\Services\Trading\ScriptMetricsUpdater::class);
            $metricsUpdater->updateMetricsFromFile($script, $file, $orderSize, $leverage);
            $script->refresh();
        } catch (\Throwable $e) {
            \Log::warning('Unable to refresh admin script performance from stored file', [
                'script_id' => $script->id,
                'error' => $e->getMessage(),
            ]);
        } finally {
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Generate settings object from timeframe and leverage parameters
     * 
     * @param string|null $timeframe
     * @param float|null $leverage
     * @param array|null $existingSettings
     * @return array|null
     */
    private function generateSettingsFromParams(?string $timeframe, ?float $leverage, ?array $existingSettings): ?array
    {
        $names = [];
        $values = [];
        
        // Add timeframe if provided
        if (!empty($timeframe)) {
            $names[] = 'Timeframe';
            $values[] = $timeframe;
        }
        
        // Add leverage if provided
        if (!empty($leverage)) {
            $names[] = 'Leverage (Maximum Recommendation)';
            $values[] = $leverage . 'x';
        }
        
        // Merge with existing manual settings if provided
        if (!empty($existingSettings)) {
            if (isset($existingSettings['name']) && is_array($existingSettings['name'])) {
                foreach ($existingSettings['name'] as $index => $name) {
                    // Skip if it's a timeframe or leverage setting (we already added them)
                    $nameLower = strtolower(trim($name));
                    if ($nameLower === 'timeframe' || strpos($nameLower, 'leverage') !== false) {
                        continue;
                    }
                    
                    $names[] = $name;
                    $values[] = $existingSettings['value'][$index] ?? '';
                }
            }
        }
        
        return !empty($names) ? ['name' => $names, 'value' => $values] : null;
    }

    /**
     * Update plan assignments for a script
     * Adds script to selected plans and removes from unselected plans
     * 
     * @param Script $script
     * @param array $selectedPlanIds
     * @return void
     */
    private function updatePlanAssignments(Script $script, array $selectedPlanIds): void
    {
        // Convert to integers for consistency
        $selectedPlanIds = array_map('intval', array_filter($selectedPlanIds));
        
        // Get all plans
        $allPlans = Plan::all();

        foreach ($allPlans as $plan) {
            $oldScriptIds = $plan->scripts ?? [];
            
            // Ensure we're working with integers
            $oldScriptIds = array_map('intval', $oldScriptIds);
            
            $scriptId = (int) $script->id;
            $isCurrentlyInPlan = in_array($scriptId, $oldScriptIds, true);
            $shouldBeInPlan = in_array($plan->id, $selectedPlanIds, true);
            
            if ($shouldBeInPlan && !$isCurrentlyInPlan) {
                // Add script to plan
                $newScriptIds = $oldScriptIds;
                $newScriptIds[] = $scriptId;
                $newScriptIds = array_values(array_unique($newScriptIds));
                $plan->update(['scripts' => $newScriptIds]);
                $this->planScriptChangeService->handle($plan, $oldScriptIds, $newScriptIds);
            } elseif (!$shouldBeInPlan && $isCurrentlyInPlan) {
                // Remove script from plan
                $newScriptIds = array_values(array_diff($oldScriptIds, [$scriptId]));
                $plan->update(['scripts' => $newScriptIds]);
                $this->planScriptChangeService->handle($plan, $oldScriptIds, $newScriptIds);
            }
        }
    }
}
