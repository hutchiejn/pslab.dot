<?php

namespace App\Http\Controllers;

use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\ScriptView;
use App\Services\RichTextSanitizerService;
use App\Services\UserActivationService;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ScriptController extends Controller
{
    public function __construct(
        protected UserActivationService $userActivationService,
        protected RichTextSanitizerService $richTextSanitizer
    ) {
    }

    /**
     * Display a listing of scripts
     */
    public function index(Request $request)
    {
        $scripts = Script::query()->enabled()->with('market');

        // Search functionality
        if ($request->filled('search')) {
            $searchTerm = '%' . $request->search . '%';
            $scripts->where(function ($query) use ($searchTerm) {
                $query->where('name', 'like', $searchTerm)
                    ->orWhere('short_description', 'like', $searchTerm)
                    ->orWhere('description', 'like', $searchTerm);
            });
        }

        // Filter by category
        if ($request->filled('category')) {
            $scripts->where('category_id', $request->category);
        }

        // Filter by market
        if ($request->filled('market')) {
            $scripts->where('market_id', $request->market);
        }

        // Filter by type
        if ($request->filled('type')) {
            $scripts->where('type', $request->type);
        }

        // Filter by paid/free
        if ($request->filled('free')) {
            $scripts->free();
        }

        if ($request->filled('paid')) {
            $scripts->paid();
        }

        $scripts = $scripts->orderByDesc('id')->paginate(12);
        
        // Eager load plans for all scripts to avoid N+1 queries
        Script::withIncludedPlans($scripts);
        $this->userActivationService->appendScriptAccessStates(
            $scripts,
            auth()->check() ? auth()->user() : null
        );

        $categories = ScriptCategory::all();
        $markets = \App\Models\Market::all();

        return view('scripts.index', compact('scripts', 'categories', 'markets'));
    }

    /**
     * Display the specified script
     */
    public function show($slug)
    {
        $script = Script::where('slug', $slug)->enabled()->firstOrFail();
        
        // Refresh the model to ensure we have the latest data from database
        // This prevents stale data issues when pros/cons are recently updated
        $script->refresh();

        // Refresh older saved performance payloads so script pages use the
        // current net-P&L calculation logic and include trade breakdown data.
        $this->ensureCurrentDefaultPerformance($script);

        $script->description = $this->richTextSanitizer->sanitize($script->description);
        $availablePlans = $script->getIncludedPlans();

        // Track unique view by IP per day
        $ipAddress = request()->ip();
        ScriptView::recordView($script->id, $ipAddress);

        // Get related scripts from the same category
        $relatedScripts = Script::where('category_id', $script->category_id)
            ->where('id', '!=', $script->id)
            ->enabled()
            ->inRandomOrder()
            ->limit(6)
            ->get();
        
        // Eager load plans for related scripts to avoid N+1 queries
        Script::withIncludedPlans($relatedScripts);
        $this->userActivationService->appendScriptAccessStates(
            $relatedScripts,
            auth()->check() ? auth()->user() : null
        );

        // Get FAQs from config
        $faqs = config('landing.faqs', []);
        $scriptAccessState = $this->userActivationService->getScriptAccessState(
            $script,
            auth()->check() ? auth()->user() : null
        );

        return view('scripts.view', compact('script', 'relatedScripts', 'faqs', 'scriptAccessState', 'availablePlans'));
    }

    /**
     * Refresh older saved default_performance payloads from the source XLSX.
     */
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

            $rawTempPath = tempnam(sys_get_temp_dir(), 'trade_breakdown_');
            if ($rawTempPath === false) {
                return;
            }

            $extension = pathinfo($script->upload_path, PATHINFO_EXTENSION) ?: 'xlsx';
            $tempPath = $rawTempPath . '.' . $extension;
            @unlink($rawTempPath);

            file_put_contents($tempPath, $disk->get($script->upload_path));

            $file = new UploadedFile(
                $tempPath,
                basename($script->upload_path),
                mime_content_type($tempPath),
                null,
                true
            );

            $orderSize = (float) ($config['order_size'] ?? $script->order_size ?? 100);
            $leverage = (float) ($config['leverage'] ?? $script->leverage ?? 1);

            $metricsUpdater = app(ScriptMetricsUpdater::class);
            $metricsUpdater->updateMetricsFromFile($script, $file, $orderSize, $leverage);
            $script->refresh();
        } catch (\Throwable $e) {
            \Log::warning('Unable to refresh default performance for script', [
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
     * Calculate performance metrics with custom order size and leverage
     */
    public function calculatePerformance(Request $request, $slug)
    {
        $request->validate([
            'order_size' => 'required|numeric|min:0.01',
            'leverage' => 'required|numeric|min:1|max:125',
        ]);

        $script = Script::where('slug', $slug)->enabled()->firstOrFail();
        $user = auth()->check() ? auth()->user() : null;

        if (!$user) {
            return response()->json([
                'success' => false,
                'state' => 'guest',
                'message' => 'Please sign in to recalculate performance metrics for this script.',
            ], 401);
        }

        if (!$script->upload_path) {
            return response()->json([
                'success' => false,
                'message' => 'No trading data file available for this script.'
            ], 404);
        }

        try {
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
            $rawTempPath = tempnam(sys_get_temp_dir(), 'script_perf_');
            if ($rawTempPath === false) {
                throw new \Exception('Unable to create a temporary analysis file.');
            }

            $extension = pathinfo($script->upload_path, PATHINFO_EXTENSION) ?: 'xlsx';
            $tempPath = $rawTempPath . '.' . $extension;
            @unlink($rawTempPath);
            file_put_contents($tempPath, $fileContent);
            
            // Create UploadedFile instance from temporary file
            $file = new UploadedFile(
                $tempPath,
                basename($script->upload_path),
                mime_content_type($tempPath),
                null,
                true // test mode - don't validate
            );
            
            // Calculate metrics with user-provided parameters WITHOUT saving to database
            $metricsUpdater = app(ScriptMetricsUpdater::class);
            $result = $metricsUpdater->calculateMetricsOnly(
                $script, 
                $file, 
                $request->order_size, 
                $request->leverage
            );
            
            // Clean up temporary file
            if (isset($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }
            
            // Get the calculated metrics (NOT saved to database)
            $metrics = $result['metrics'] ?? null;
            $config = $result['config'] ?? null;
            
            if (!$metrics) {
                throw new \Exception('Failed to calculate metrics.');
            }

            // Render the HTML partials
            $html = view('scripts.partials.performance.results', [
                'metrics' => $metrics,
                'config' => $config
            ])->render();

            return response()->json([
                'success' => true,
                'data' => [
                    'metrics' => $metrics,
                    'config' => $config,
                    'html' => $html
                ]
            ]);
        } catch (\Exception $e) {
            // Clean up temporary file on error
            if (isset($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }
            
            \Log::error('Performance calculation error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate performance metrics. Please try again later.'
            ], 500);
        }
    }
}
