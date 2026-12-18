<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use App\Notifications\Tradingview\TradingviewAccessStatusNotification;
use App\Services\ScriptAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TradingviewController extends Controller
{
    protected $scriptAccessService;

    public function __construct(ScriptAccessService $scriptAccessService)
    {
        $this->scriptAccessService = $scriptAccessService;
    }
    /**
     * Display pending TradingView requests
     */
    public function pending(Request $request)
    {
        $this->syncDueExpiredTradingviewUsernames();

        $query = TradingviewUsername::with('user.subscription.plan')
            ->pending();

        $this->applyAdminVisibilityFilter($query);

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('created_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        return view('admin.tradingview.pending', compact('tradingviewUsernames'));
    }

    /**
     * Display approved TradingView usernames
     */
    public function approved(Request $request)
    {
        $this->syncDueExpiredTradingviewUsernames();

        $query = TradingviewUsername::with('user.subscription.plan')
            ->approved();

        $this->applyAdminVisibilityFilter($query);

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        return view('admin.tradingview.approved', compact('tradingviewUsernames'));
    }

    /**
     * Display expired TradingView usernames
     */
    public function expired(Request $request)
    {
        $this->syncDueExpiredTradingviewUsernames();

        $query = TradingviewUsername::with(['user.subscription.plan', 'user.tradingview_usernames'])
            ->expired();

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        return view('admin.tradingview.expired', compact('tradingviewUsernames'));
    }

    /**
     * Display declined TradingView requests
     */
    public function declined(Request $request)
    {
        $query = TradingviewUsername::with('user')->declined();

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        return view('admin.tradingview.declined', compact('tradingviewUsernames'));
    }

    /**
     * Display removed TradingView usernames
     */
    public function removed(Request $request)
    {
        $query = TradingviewUsername::with('user')->removed();

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        return view('admin.tradingview.removed', compact('tradingviewUsernames'));
    }

    /**
     * Display partial TradingView usernames (some scripts granted, not all)
     */
    public function partial(Request $request)
    {
        $this->syncDueExpiredTradingviewUsernames();

        $query = TradingviewUsername::with('user.subscription.plan')
            ->partial();

        $this->applyAdminVisibilityFilter($query);

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('firstname', 'like', '%' . $search . '%')
                               ->orWhere('lastname', 'like', '%' . $search . '%')
                               ->orWhere('email', 'like', '%' . $search . '%');
                  });
            });
        }

        $tradingviewUsernames = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        if ($request->has('search')) {
            $tradingviewUsernames->appends(['search' => $request->search]);
        }

        // Add access summary to each item
        $tradingviewUsernames->each(function ($item) {
            $item->access_summary = $this->scriptAccessService->getDisplayAccessSummary($item);
        });

        return view('admin.tradingview.partial', compact('tradingviewUsernames'));
    }

    /**
     * Show script access modal data
     */
    public function showScriptAccess(TradingviewUsername $tradingviewUsername)
    {
        try {
            $this->syncDueExpiredTradingviewUsernames();

            // Validate TradingView username exists and is accessible
            $this->validateTradingviewUsernameAccess($tradingviewUsername);
            
            // Load user with subscription and plan
            $user = $tradingviewUsername->user()->with(['subscription.plan'])->first();
            
            if (!$user) {
                return $this->errorResponse('User not found.', 404);
            }

            // For declined or removed usernames, allow viewing without active subscription check
            $isDelayedExpiredVisibility = $this->scriptAccessService->hasTradingviewExpiryDelay($user->subscription);
            $isDeclinedOrRemoved = $tradingviewUsername->isDeclined()
                || $tradingviewUsername->isRemoved()
                || $tradingviewUsername->isExpired()
                || $isDelayedExpiredVisibility;
            
            // Validate user has active subscription (skip for declined/removed)
            if (!$isDeclinedOrRemoved && (!$user->subscription || !$user->subscription->isActive())) {
                return $this->errorResponse('User must have an active subscription to manage script access.', 422, [
                    'user_id' => $user->id,
                    'subscription_status' => $user->subscription ? $user->subscription->status : null
                ]);
            }

            // For declined/removed, we might not have a subscription or plan
            if ($isDeclinedOrRemoved) {
                // Get all scripts that were previously accessible
                $scriptAccess = $tradingviewUsername->scriptAccess()
                    ->with('script.category')
                    ->get()
                    ->keyBy('script_id');
                
                $availableScripts = $scriptAccess->pluck('script')->filter();
                
                // Prepare user data with avatar URL
                $userData = $user->toArray();
                $userData['avatar'] = $user->avatar ? asset($user->avatar) : asset('images/avatars/default.png');
                    
                return $this->successResponse([
                    'user' => $userData,
                    'tradingviewUsername' => $tradingviewUsername,
                    'availableScripts' => $availableScripts,
                    'scriptAccess' => $scriptAccess
                ], 'Script access data loaded successfully.');
            }

            // Validate subscription has a plan
            if (!$user->subscription->plan) {
                return $this->errorResponse('User subscription must have an associated plan.', 422, [
                    'subscription_id' => $user->subscription->id
                ]);
            }

            // Get available scripts from user's plan
            $availableScripts = $user->subscription->plan->getScripts();
            
            if (!$availableScripts || $availableScripts->isEmpty()) {
                // Return empty data instead of error - allow viewing with no scripts
                $userData = $user->toArray();
                $userData['avatar'] = $user->avatar ? asset($user->avatar) : asset('images/avatars/default.png');
                
                return $this->successResponse([
                    'user' => $userData,
                    'tradingviewUsername' => $tradingviewUsername,
                    'availableScripts' => collect([]),
                    'scriptAccess' => collect([])
                ], 'No enabled scripts available in user\'s subscription plan.');
            }

            // Load scripts with their categories
            $availableScripts->load('category');
            
            // Get current access records
            $scriptAccess = $tradingviewUsername->scriptAccess()
                ->with('script.category')
                ->get()
                ->keyBy('script_id');
            
            // Prepare user data with avatar URL
            $userData = $user->toArray();
            $userData['avatar'] = $user->avatar ? asset($user->avatar) : asset('images/avatars/default.png');
                
            return $this->successResponse([
                'user' => $userData,
                'tradingviewUsername' => $tradingviewUsername,
                'availableScripts' => $availableScripts,
                'scriptAccess' => $scriptAccess
            ], 'Script access data loaded successfully.');
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->errorResponse('TradingView username not found.', 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            \Log::error('Error loading script access data', [
                'tradingview_username_id' => $tradingviewUsername->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred while loading script access data.', 500);
        }
    }
    
    /**
     * Update script access permissions
     */
    public function updateScriptAccess(Request $request, TradingviewUsername $tradingviewUsername)
    {
        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Validate TradingView username access
            $this->validateTradingviewUsernameAccess($tradingviewUsername);
            
            // Allow updating script access for any status except removed
            // Admins should be able to modify access even for approved usernames
            if ($tradingviewUsername->isRemoved()) {
                return $this->errorResponse('Cannot update script access for removed TradingView usernames.', 422, [
                    'current_status' => $tradingviewUsername->status,
                    'current_status_label' => $tradingviewUsername->getStatusLabelAttribute()
                ]);
            }
            
            // Validate request data
            $validatedData = $request->validate([
                'script_access' => 'required|array|min:1',
                'script_access.*' => 'required|in:granted,declined,pending'
            ], [
                'script_access.required' => 'Script access data is required.',
                'script_access.array' => 'Script access data must be an array.',
                'script_access.min' => 'At least one script access setting is required.',
                'script_access.*.required' => 'Each script must have an access setting.',
                'script_access.*.in' => 'Script access must be either "granted", "declined", or "pending".'
            ]);
            
            // Validate script IDs exist and belong to user's plan (or previously granted for declined/removed)
            $this->validateScriptAccessData($tradingviewUsername, array_keys($validatedData['script_access']));
            
            // Update script access
            $this->scriptAccessService->updateScriptAccess($tradingviewUsername, $validatedData['script_access']);
            
            // Get access summary to determine status (use display summary to match what's shown in modal)
            $summary = $this->scriptAccessService->getDisplayAccessSummary($tradingviewUsername);
            $totalScripts = $summary['total'];
            $grantedScripts = $summary['granted'];
            $declinedScripts = $summary['declined'];
            $pendingScripts = $summary['pending'];
            
            // Determine and update status based on access summary
            $statusUpdated = false;
            $newStatus = null;
            
            if ($grantedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts granted - full approval
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
                $statusUpdated = true;
                $newStatus = 'Approved';
            } else if ($declinedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts declined
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_DECLINED]);
                $statusUpdated = true;
                $newStatus = 'Declined';
            } else if ($grantedScripts > 0 && $declinedScripts > 0 && $pendingScripts === 0) {
                // Mix of granted and declined, no pending - this is partial access
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
                $statusUpdated = true;
                $newStatus = 'Partial';
            } else if ($pendingScripts > 0) {
                // Has pending scripts - determine if partial or pending
                if ($grantedScripts > 0 || $declinedScripts > 0) {
                    // Some decisions made - partial
                    $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
                    $statusUpdated = true;
                    $newStatus = 'Partial';
                } else {
                    // All pending - keep as pending
                    $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
                    $statusUpdated = true;
                    $newStatus = 'Pending';
                }
            }
            
            $message = 'Script access settings updated successfully.';
            if ($statusUpdated && $newStatus) {
                $message .= ' Status updated to: ' . $newStatus;
            }

            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);
            
            return $this->successResponse([
                'status_updated' => $statusUpdated,
                'new_status' => $tradingviewUsername->fresh()->status,
                'new_status_label' => $newStatus,
                'granted_count' => $grantedScripts,
                'declined_count' => $declinedScripts,
                'pending_count' => $pendingScripts,
                'total_count' => $totalScripts,
                'updated_count' => count($validatedData['script_access'])
            ], $message);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->errorResponse('TradingView username not found.', 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            \Log::error('Error updating script access', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'script_access_data' => $request->input('script_access', []),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred while updating script access.', 500);
        }
    }

    /**
     * Bulk update script access permissions
     */
    public function bulkUpdateScriptAccess(Request $request, TradingviewUsername $tradingviewUsername)
    {
        try {
            // Validate TradingView username access
            $this->validateTradingviewUsernameAccess($tradingviewUsername);
            
            // Validate request data
            $validatedData = $request->validate([
                'action' => 'required|in:grant,decline'
            ], [
                'action.required' => 'Bulk action is required.',
                'action.in' => 'Bulk action must be either "grant" or "decline".'
            ]);
            
            // Validate user has scripts in their plan
            $this->validateUserHasScriptsInPlan($tradingviewUsername);
            
            $updatedCount = $this->scriptAccessService->bulkUpdateScriptAccess($tradingviewUsername, $validatedData['action']);
            
            if ($updatedCount === 0) {
                return $this->errorResponse('No scripts were updated. Please ensure the user has scripts in their subscription plan.', 422);
            }
            
            $actionText = $validatedData['action'] === 'grant' ? 'granted' : 'declined';
            $message = "Successfully {$actionText} access to {$updatedCount} scripts.";
            
            return $this->successResponse([
                'updated_count' => $updatedCount,
                'action' => $validatedData['action']
            ], $message);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->errorResponse('TradingView username not found.', 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            \Log::error('Error in bulk script access update', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'action' => $request->input('action'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred during bulk update.', 500);
        }
    }

    /**
     * Remove specific script access and check for complete removal
     */
    public function removeScriptAccess(Request $request, TradingviewUsername $tradingviewUsername)
    {
        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Validate TradingView username access
            $this->validateTradingviewUsernameAccess($tradingviewUsername);
            
            // Validate request data
            $validatedData = $request->validate([
                'script_ids' => 'required|array|min:1',
                'script_ids.*' => 'required|integer|exists:scripts,id'
            ], [
                'script_ids.required' => 'Script IDs are required.',
                'script_ids.array' => 'Script IDs must be an array.',
                'script_ids.min' => 'At least one script ID is required.',
                'script_ids.*.required' => 'Each script ID is required.',
                'script_ids.*.integer' => 'Script IDs must be integers.',
                'script_ids.*.exists' => 'One or more script IDs do not exist.'
            ]);
            
            // Validate script IDs belong to user's plan
            $this->validateScriptAccessData($tradingviewUsername, $validatedData['script_ids']);
            
            $result = $this->scriptAccessService->removeSpecificScriptAccess($tradingviewUsername, $validatedData['script_ids']);
            
            if ($result['removed_count'] === 0) {
                return $this->errorResponse('No script access records were removed. The specified scripts may not have existing access records.', 422);
            }
            
            $message = "Successfully removed access to {$result['removed_count']} scripts.";
            if ($result['complete_removal']) {
                $message .= " TradingView username status has been updated to 'Removed' as all script access has been removed.";
            }

            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);
            
            return $this->successResponse([
                'removed_count' => $result['removed_count'],
                'complete_removal' => $result['complete_removal'],
                'status_updated' => $result['status_updated']
            ], $message);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->errorResponse('TradingView username not found.', 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (\Exception $e) {
            \Log::error('Error removing script access', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'script_ids' => $request->input('script_ids', []),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred while removing script access.', 500);
        }
    }
    
    /**
     * Enhanced approve method with script access validation
     * This method recalculates and confirms the status based on current script access
     */
    public function approveWithScriptAccess(Request $request, TradingviewUsername $tradingviewUsername)
    {
        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Validate TradingView username access
            $this->validateTradingviewUsernameAccess($tradingviewUsername);
            
            // Only block removed usernames - all other statuses can be processed
            // This allows the method to recalculate status after script access changes
            if ($tradingviewUsername->isRemoved()) {
                return $this->errorResponse('Cannot process removed TradingView usernames.', 422, [
                    'current_status' => $tradingviewUsername->status,
                    'current_status_label' => $tradingviewUsername->getStatusLabelAttribute()
                ]);
            }

            // Check if user has active subscription
            if (!$tradingviewUsername->user->subscription || !$tradingviewUsername->user->subscription->isActive()) {
                return $this->errorResponse('User must have an active subscription to process TradingView access.', 422, [
                    'user_id' => $tradingviewUsername->user->id,
                    'subscription_status' => $tradingviewUsername->user->subscription ? $tradingviewUsername->user->subscription->status : null
                ]);
            }

            // Check if all scripts are declined
            $accessSummary = $this->scriptAccessService->getAccessSummary($tradingviewUsername);
            $allDeclined = $accessSummary['total'] > 0 && 
                          $accessSummary['declined'] === $accessSummary['total'];
            
            if ($allDeclined) {
                // If all scripts are declined, move to declined status
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_DECLINED]);
                $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);
                
                return $this->successResponse([
                    'tradingview_username_id' => $tradingviewUsername->id,
                    'new_status' => TradingviewUsername::STATUS_DECLINED,
                    'new_status_label' => 'Declined'
                ], 'TradingView access declined - all scripts were declined.');
            }
            
            // Check access summary to determine status
            $summary = $this->scriptAccessService->getAccessSummary($tradingviewUsername);
            $totalScripts = $summary['total'];
            $grantedScripts = $summary['granted'];
            $declinedScripts = $summary['declined'];
            $pendingScripts = $summary['pending'];
            
            // Determine status based on granted, declined, and pending scripts
            if ($grantedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts granted - full approval
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
                $statusLabel = 'Approved';
            } else if ($declinedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts declined
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_DECLINED]);
                $statusLabel = 'Declined';
            } else if ($grantedScripts > 0 && $declinedScripts > 0 && $pendingScripts === 0) {
                // Mix of granted and declined, no pending - this is partial access
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
                $statusLabel = 'Partial';
            } else if ($pendingScripts > 0) {
                // Has pending scripts - determine if partial or pending
                if ($grantedScripts > 0 || $declinedScripts > 0) {
                    // Some decisions made - partial
                    $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
                    $statusLabel = 'Partial';
                } else {
                    // All pending - keep as pending
                    $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
                    $statusLabel = 'Pending';
                }
            } else {
                // Fallback - should not happen in normal flow, default to pending
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
                $statusLabel = 'Pending';
            }

            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);
            
            return $this->successResponse([
                'tradingview_username_id' => $tradingviewUsername->id,
                'new_status' => $tradingviewUsername->fresh()->status,
                'new_status_label' => $statusLabel,
                'granted_count' => $grantedScripts,
                'declined_count' => $declinedScripts,
                'pending_count' => $pendingScripts,
                'total_count' => $totalScripts
            ], 'TradingView access processed successfully. Status: ' . $statusLabel);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->errorResponse('TradingView username not found.', 404);
        } catch (\Exception $e) {
            \Log::error('Error approving TradingView access', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred during approval.', 500);
        }
    }

    /**
     * Approve a TradingView request (Legacy method with backward compatibility)
     */
    public function approve(Request $request, TradingviewUsername $tradingviewUsername)
    {
        if (!$tradingviewUsername->isPending()) {
            return back()->with('error', admin_lang('This request cannot be approved. Current status: ' . $tradingviewUsername->getStatusLabelAttribute()));
        }

        // Validate status transition
        if (!$tradingviewUsername->canTransitionTo(TradingviewUsername::STATUS_APPROVED)) {
            return back()->with('error', admin_lang('Invalid status transition. Cannot approve from current status.'));
        }

        // Check if user has active subscription
        if (!$tradingviewUsername->user->subscription || !$tradingviewUsername->user->subscription->isActive()) {
            return back()->with('error', admin_lang('User must have an active subscription to approve TradingView access.'));
        }

        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Ensure script access records exist for this TradingView username
            $this->scriptAccessService->createPendingAccessRecords($tradingviewUsername);
            
            // Check if any scripts are already granted access
            $hasGrantedScripts = $this->scriptAccessService->canApprove($tradingviewUsername);
            
            if (!$hasGrantedScripts) {
                // For backward compatibility, automatically grant access to all scripts in user's plan
                $this->scriptAccessService->grantAllPlanScripts($tradingviewUsername);
                
                // Verify that scripts were granted
                if (!$this->scriptAccessService->canApprove($tradingviewUsername)) {
                    return back()->with('error', admin_lang('Cannot approve TradingView access: No scripts available in user\'s subscription plan. Please contact support or use the "View Pinescripts Access" button to manage individual script permissions.'));
                }
            }
            
            // Check access summary to determine status
            $summary = $this->scriptAccessService->getAccessSummary($tradingviewUsername);
            $totalScripts = $summary['total'];
            $grantedScripts = $summary['granted'];
            $declinedScripts = $summary['declined'];
            $pendingScripts = $summary['pending'];
            
            // Determine status based on granted, declined, and pending scripts
            if ($grantedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts granted - full approval
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
                $message = admin_lang('TradingView access approved successfully. All scripts in the user\'s subscription plan have been granted access.');
            } else if ($declinedScripts === $totalScripts && $totalScripts > 0) {
                // All scripts declined
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_DECLINED]);
                $message = admin_lang('TradingView access declined. All scripts have been declined.');
            } else if ($pendingScripts === 0 && $totalScripts > 0 && ($grantedScripts + $declinedScripts) === $totalScripts) {
                // All scripts have been decided (mix of granted and declined, no pending) - move to approved
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
                $message = admin_lang('TradingView access approved successfully. ' . $grantedScripts . ' scripts granted, ' . $declinedScripts . ' scripts declined out of ' . $totalScripts . ' total.');
            } else if ($pendingScripts > 0 && ($grantedScripts > 0 || $declinedScripts > 0)) {
                // Has some decisions made but not all (has pending) - partial
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
                $message = admin_lang('TradingView access partially processed. ' . $grantedScripts . ' granted, ' . $declinedScripts . ' declined, ' . $pendingScripts . ' pending out of ' . $totalScripts . ' total.');
            } else {
                // Fallback - should not happen in normal flow
                $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
                $message = admin_lang('TradingView access processed successfully.');
            }

            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);

            return back()->with('success', $message);
        } catch (\Exception $e) {
            return back()->with('error', admin_lang('Error approving TradingView access: ' . $e->getMessage()));
        }
    }

    /**
     * Decline a TradingView request (Legacy method with backward compatibility)
     */
    public function decline(Request $request, TradingviewUsername $tradingviewUsername)
    {
        if (!$tradingviewUsername->isPending()) {
            return back()->with('error', admin_lang('This request cannot be declined. Current status: ' . $tradingviewUsername->getStatusLabelAttribute()));
        }

        // Validate status transition
        if (!$tradingviewUsername->canTransitionTo(TradingviewUsername::STATUS_DECLINED)) {
            return back()->with('error', admin_lang('Invalid status transition. Cannot decline from current status.'));
        }

        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Ensure script access records exist for this TradingView username
            $this->scriptAccessService->createPendingAccessRecords($tradingviewUsername);
            
            // Implement decline cascade: update all associated script access records to declined
            $this->scriptAccessService->declineAllAccess($tradingviewUsername);
            
            // Update TradingView username status to declined
            $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_DECLINED]);
            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);

            return back()->with('success', admin_lang('TradingView access declined successfully. All associated script access permissions have been declined.'));
        } catch (\Exception $e) {
            return back()->with('error', admin_lang('Error declining TradingView access: ' . $e->getMessage()));
        }
    }

    /**
     * Remove TradingView access
     */
    public function remove(Request $request, TradingviewUsername $tradingviewUsername)
    {
        if ($tradingviewUsername->isRemoved()) {
            return back()->with('error', admin_lang('This access is already removed.'));
        }

        try {
            $oldStatus = (int) $tradingviewUsername->status;

            // Remove all script access records
            $this->scriptAccessService->removeAllAccess($tradingviewUsername);
            
            $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_REMOVED]);
            $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);

            return back()->with('success', admin_lang('TradingView access removed successfully.'));
        } catch (\Exception $e) {
            return back()->with('error', admin_lang('Error removing TradingView access: ' . $e->getMessage()));
        }
    }

    /**
     * Restore TradingView access (from declined or removed back to pending)
     */
    public function restore(Request $request, TradingviewUsername $tradingviewUsername)
    {
        if ($tradingviewUsername->isPending() || $tradingviewUsername->isApproved()) {
            return back()->with('error', admin_lang('This access cannot be restored.'));
        }

        $oldStatus = (int) $tradingviewUsername->status;
        $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
        $this->sendTradingviewStatusNotificationIfChanged($tradingviewUsername, $oldStatus);

        return back()->with('success', admin_lang('TradingView access restored to pending status.'));
    }

    protected function sendTradingviewStatusNotificationIfChanged(TradingviewUsername $tradingviewUsername, int $oldStatus): void
    {
        $tradingviewUsername->refresh();

        if ($oldStatus === (int) $tradingviewUsername->status) {
            return;
        }

        $template = mailTemplate('tradingview_access_status');

        if (!$template || !$template->status) {
            return;
        }

        $user = $tradingviewUsername->user;

        if (!$user) {
            return;
        }

        $user->notify(new TradingviewAccessStatusNotification($tradingviewUsername));
    }

    public static function getSidebarCounts(): array
    {
        $scriptAccessService = app(ScriptAccessService::class);
        $now = now();
        $scriptAccessService->syncExpiredTradingviewUsernames($now);
        $delayedUserIds = $scriptAccessService->getDelayedExpiredTradingviewUserIds($now);

        $pending = self::applySidebarVisibilityFilter(TradingviewUsername::pending(), $delayedUserIds)->count();
        $partial = self::applySidebarVisibilityFilter(TradingviewUsername::partial(), $delayedUserIds)->count();
        $expired = TradingviewUsername::expired()->count();

        return [
            'manageTradingviewCount' => $pending + $partial + $expired,
            'pendingTradingviewCount' => $pending,
            'partialTradingviewCount' => $partial,
            'expiredTradingviewCount' => $expired,
        ];
    }

    protected function applyAdminVisibilityFilter($query)
    {
        $delayedUserIds = $this->scriptAccessService->getDelayedExpiredTradingviewUserIds();

        return self::applySidebarVisibilityFilter($query, $delayedUserIds);
    }

    protected function syncDueExpiredTradingviewUsernames(): void
    {
        $this->scriptAccessService->syncExpiredTradingviewUsernames(now());
    }

    protected static function applySidebarVisibilityFilter($query, array $delayedUserIds)
    {
        return $query->where(function ($visibilityQuery) use ($delayedUserIds) {
            $visibilityQuery->whereHas('user.subscription', function ($subscriptionQuery) {
                $subscriptionQuery->active();
            });

            if (!empty($delayedUserIds)) {
                $visibilityQuery->orWhereIn('user_id', $delayedUserIds);
            }
        });
    }

    /**
     * Validate TradingView username access permissions
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function validateTradingviewUsernameAccess(TradingviewUsername $tradingviewUsername)
    {
        // Check if the TradingView username exists and is accessible
        if (!$tradingviewUsername->exists) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('TradingView username not found.');
        }

        // Additional access control checks can be added here
        // For example, checking if the current admin has permission to manage this specific username
    }

    /**
     * Validate that script IDs belong to the user's subscription plan
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @param array $scriptIds
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function validateScriptAccessData(TradingviewUsername $tradingviewUsername, array $scriptIds)
    {
        $user = $tradingviewUsername->user;
        
        if (!$user || !$user->subscription || !$user->subscription->plan) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'script_access' => ['User must have an active subscription with a plan to manage script access.']
            ]);
        }

        $availableScripts = $user->subscription->plan->getScripts();
        
        if (!$availableScripts || $availableScripts->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'script_access' => ['No scripts available in user\'s subscription plan.']
            ]);
        }

        $availableScriptIds = $availableScripts->pluck('id')->toArray();
        $invalidScriptIds = array_diff($scriptIds, $availableScriptIds);

        if (!empty($invalidScriptIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'script_access' => [
                    'The following script IDs are not included in the user\'s subscription plan: ' . implode(', ', $invalidScriptIds)
                ]
            ]);
        }
    }

    /**
     * Validate that user has scripts in their subscription plan
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function validateUserHasScriptsInPlan(TradingviewUsername $tradingviewUsername)
    {
        $user = $tradingviewUsername->user;
        
        if (!$user || !$user->subscription || !$user->subscription->plan) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'action' => ['User must have an active subscription with a plan to perform bulk actions.']
            ]);
        }

        $availableScripts = $user->subscription->plan->getScripts();
        
        if (!$availableScripts || $availableScripts->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'action' => ['No scripts available in user\'s subscription plan for bulk action.']
            ]);
        }
    }

    /**
     * Return standardized success response
     * 
     * @param array $data
     * @param string $message
     * @param int $statusCode
     * @return \Illuminate\Http\JsonResponse
     */
    protected function successResponse(array $data = [], string $message = 'Operation completed successfully.', int $statusCode = 200)
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'timestamp' => now()->toISOString()
        ], $statusCode);
    }

    /**
     * Return standardized error response
     * 
     * @param string $message
     * @param int $statusCode
     * @param array $details
     * @return \Illuminate\Http\JsonResponse
     */
    protected function errorResponse(string $message, int $statusCode = 400, array $details = [])
    {
        $response = [
            'success' => false,
            'error' => $message,
            'timestamp' => now()->toISOString()
        ];

        if (!empty($details)) {
            $response['details'] = $details;
        }

        // Add error code for specific status codes
        $errorCodes = [
            400 => 'BAD_REQUEST',
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            422 => 'VALIDATION_ERROR',
            429 => 'TOO_MANY_REQUESTS',
            500 => 'INTERNAL_SERVER_ERROR',
            503 => 'SERVICE_UNAVAILABLE'
        ];

        if (isset($errorCodes[$statusCode])) {
            $response['error_code'] = $errorCodes[$statusCode];
        }

        return response()->json($response, $statusCode);
    }

    /**
     * Return standardized validation error response
     * 
     * @param \Illuminate\Validation\ValidationException $exception
     * @return \Illuminate\Http\JsonResponse
     */
    protected function validationErrorResponse(\Illuminate\Validation\ValidationException $exception)
    {
        return response()->json([
            'success' => false,
            'error' => 'Validation failed.',
            'error_code' => 'VALIDATION_ERROR',
            'errors' => $exception->errors(),
            'timestamp' => now()->toISOString()
        ], 422);
    }
}
