<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Access Status API Controller
 * 
 * Provides authenticated users with their TradingView username approval status
 * and script access information.
 * 
 * Security:
 * - Authentication: Required via 'auth:web' middleware
 * - Rate Limiting: 60 requests per minute via 'throttle:60,1' middleware
 * - CSRF Protection: Automatically applied by web middleware group for POST/PUT/PATCH/DELETE
 * - User Isolation: Only returns data for authenticated user
 */
class AccessStatusController extends Controller
{
    private AccessStatusService $accessStatusService;

    /**
     * Constructor
     *
     * @param AccessStatusService $accessStatusService
     */
    public function __construct(AccessStatusService $accessStatusService)
    {
        $this->middleware(['auth:web', 'throttle:60,1']);
        $this->accessStatusService = $accessStatusService;
    }

    /**
     * Get access status for authenticated user
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'error' => 'Unauthenticated',
                    'message' => 'You must be logged in to access this resource.'
                ], 401);
            }

            $statusData = $this->accessStatusService->getUserAccessStatus($user);

            return response()->json($statusData, 200);
        } catch (\Exception $e) {
            Log::error('Failed to retrieve access status', [
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'error' => 'Internal Server Error',
                'message' => 'Unable to retrieve access status. Please try again later.'
            ], 500);
        }
    }
}
