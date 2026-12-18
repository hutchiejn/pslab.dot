<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Script;
use App\Services\Trading\Contracts\TradeAnalyzerInterface;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\MissingColumnsException;
use App\Services\Trading\Exceptions\AnalysisException;
use App\Services\Trading\TradingAnalyzerErrorMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AdminScriptAnalysisController extends Controller
{
    /**
     * Trade analyzer service
     *
     * @var TradeAnalyzerInterface
     */
    public function __construct(
        private TradeAnalyzerInterface $analyzer,
        private TradingAnalyzerErrorMessageService $tradingAnalyzerErrorMessageService
    ) {
    }

    /**
     * Analyze uploaded trading file
     * 
     * POST /api/admin/analyze-trades
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function analyze(Request $request)
    {
        $isAdminRoute = $request->routeIs('admin.api.analyze-trades');

        $validated = $request->validate([
            'file' => $isAdminRoute
                ? 'required_without:script_id|file|mimes:xlsx,xls|max:10240'
                : 'required|file|mimes:xlsx,xls|max:10240',
            'script_id' => $isAdminRoute
                ? 'required_without:file|integer|exists:scripts,id'
                : 'prohibited',
            'saved_file_path' => 'prohibited',
            'order_size' => 'required|numeric|min:0',
            'leverage' => 'required|numeric|min:1',
            'only_closed_trades' => 'boolean'
        ]);

        // Determine file source
        $file = null;
        $fileName = null;
        $tempFilePath = null; // Track temp file for cleanup
        
        if ($request->hasFile('file')) {
            // New uploaded file
            $file = $request->file('file');
            $fileName = $file->getClientOriginalName();
        } elseif ($isAdminRoute && $request->filled('script_id')) {
            $script = Script::findOrFail((int) $validated['script_id']);
            $savedPath = $script->upload_path;

            if (!$this->isAllowedStoredTradeFilePath($savedPath)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Invalid saved file reference',
                    'message' => 'The selected script does not have a valid stored Excel file.',
                ], 422);
            }

            $file = $this->loadStoredScriptFile($savedPath, $script->original_filename, $tempFilePath);
            if (!$file) {
                return response()->json([
                    'success' => false,
                    'error' => 'File retrieval error',
                    'message' => 'The saved file could not be loaded. Please upload a new file.',
                ], 404);
            }

            $fileName = $file->getClientOriginalName();
        }

        // Log analysis attempt
        Log::info('Trade analysis requested', [
            'file_name' => $fileName,
            'order_size' => $validated['order_size'],
            'leverage' => $validated['leverage'],
            'source' => $request->hasFile('file') ? 'upload' : 'saved'
        ]);

        try {
            // Create analysis configuration
            $config = new AnalysisConfig(
                orderSize: (float)$validated['order_size'],
                leverage: (float)$validated['leverage'],
                onlyClosedTrades: $validated['only_closed_trades'] ?? true,
                preserveSourceTradeBreakdown: false
            );

            // Perform analysis
            $result = $this->analyzer->analyze($file, $config);

            // Log success
            Log::info('Trade analysis completed successfully', [
                'file_name' => $fileName,
                'total_trades' => $result->metrics->totalTrades
            ]);

            // Clean up temp file if it was created
            $this->cleanupTempFile($tempFilePath);

            // Return success response
            return response()->json([
                'success' => true,
                'data' => $result->toArray()
            ]);

        } catch (InvalidFileFormatException $e) {
            // Clean up temp file if it was created
            $this->cleanupTempFile($tempFilePath);
            
            // Log error
            Log::warning('Trade analysis failed - Invalid file format', [
                'file_name' => $fileName,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Invalid file format',
                'message' => $this->tradingAnalyzerErrorMessageService->validationMessage(
                    $e,
                    'The selected file could not be read. Please upload the export again.'
                )
            ], 422);

        } catch (MissingColumnsException $e) {
            // Clean up temp file if it was created
            $this->cleanupTempFile($tempFilePath);
            
            // Log error
            Log::warning('Trade analysis failed - Missing columns', [
                'file_name' => $fileName,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Missing required columns',
                'message' => $this->tradingAnalyzerErrorMessageService->validationMessage(
                    $e,
                    'The selected file could not be read. Please upload the export again.'
                )
            ], 422);

        } catch (AnalysisException $e) {
            // Clean up temp file if it was created
            $this->cleanupTempFile($tempFilePath);
            
            // Log error
            Log::warning('Trade analysis failed - Analysis error', [
                'file_name' => $fileName,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Analysis failed',
                'message' => 'Unable to analyze this trading file. Please verify the export and try again.'
            ], 422);

        } catch (\Exception $e) {
            // Clean up temp file if it was created
            $this->cleanupTempFile($tempFilePath);
            
            // Log unexpected error
            Log::error('Trade analysis failed - Unexpected error', [
                'file_name' => $fileName,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'error' => 'An unexpected error occurred',
                'message' => 'Please try again or contact support'
            ], 500);
        }
    }

    private function loadStoredScriptFile(
        string $savedPath,
        ?string $originalFileName,
        ?string &$tempFilePath
    ): ?\Illuminate\Http\UploadedFile {
        try {
            $storageProvider = storageProvider();

            if (!$storageProvider) {
                Log::error('Storage provider not configured for script analysis');
                return null;
            }

            $disk = Storage::disk($storageProvider->alias);

            if (!$disk->exists($savedPath)) {
                Log::warning('Saved script analysis file not found', [
                    'path' => $savedPath,
                    'storage_alias' => $storageProvider->alias,
                ]);

                return null;
            }

            $rawTempPath = tempnam(sys_get_temp_dir(), 'analysis_');
            if ($rawTempPath === false) {
                return null;
            }

            $extension = pathinfo($savedPath, PATHINFO_EXTENSION) ?: 'xlsx';
            $tempFilePath = $rawTempPath . '.' . $extension;
            @unlink($rawTempPath);
            file_put_contents($tempFilePath, $disk->get($savedPath));

            return new \Illuminate\Http\UploadedFile(
                $tempFilePath,
                $originalFileName ?: basename($savedPath),
                $disk->mimeType($savedPath),
                null,
                true
            );
        } catch (\Throwable $e) {
            $this->cleanupTempFile($tempFilePath);

            Log::error('Failed to retrieve stored script analysis file', [
                'path' => $savedPath,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function isAllowedStoredTradeFilePath(?string $savedPath): bool
    {
        return is_string($savedPath)
            && preg_match('/\Ascripts\/excel\/[^\/\\\\]+\.(xlsx|xls)\z/i', $savedPath) === 1;
    }

    private function cleanupTempFile(?string $tempFilePath): void
    {
        if ($tempFilePath && file_exists($tempFilePath)) {
            @unlink($tempFilePath);
        }
    }

}
