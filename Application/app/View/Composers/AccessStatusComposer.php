<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\AccessStatusService;
use Illuminate\View\View;

class AccessStatusComposer
{
    protected AccessStatusService $accessStatusService;

    public function __construct(AccessStatusService $accessStatusService)
    {
        $this->accessStatusService = $accessStatusService;
    }

    /**
     * Bind data to the view.
     *
     * @param View $view
     * @return void
     */
    public function compose(View $view): void
    {
        $user = auth()->user();
        
        if (!$user) {
            $view->with([
                'accessStatus' => 'not-submitted',
                'accessStatusText' => __('Not Submitted'),
            ]);
            return;
        }

        try {
            // Get comprehensive access status from service
            $statusData = $this->accessStatusService->getUserAccessStatus($user);
            
            // Map overall_status to display format
            $statusMap = [
                'not-submitted' => __('Not Submitted'),
                'pending' => __('Pending'),
                'approved' => __('Approved'),
                'declined' => __('Declined'),
                'partial' => __('Partial'),
            ];
            
            $overallStatus = $statusData['overall_status'];
            $statusText = $statusMap[$overallStatus] ?? __('Unknown');
            
            $view->with([
                'accessStatus' => $overallStatus,
                'accessStatusText' => $statusText,
            ]);
        } catch (\Exception $e) {
            // Fallback to safe defaults on error
            \Log::error('AccessStatusComposer failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);
            
            $view->with([
                'accessStatus' => 'not-submitted',
                'accessStatusText' => __('Not Submitted'),
            ]);
        }
    }
}
