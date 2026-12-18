<?php

namespace App\View\Components;

use App\Models\Script;
use App\Services\PlanDisplayService;
use Illuminate\View\Component;

/**
 * Component for displaying script plan availability indicators
 * Follows Open/Closed Principle - extensible without modification
 */
class ScriptPlanIndicator extends Component
{
    public Script $script;
    public array $planInfo;
    public string $size;
    public bool $showTooltip;
    public bool $showDetails;

    /**
     * Create a new component instance.
     */
    public function __construct(
        Script $script, 
        string $size = 'sm', 
        bool $showTooltip = true,
        bool $showDetails = false
    ) {
        $this->script = $script;
        $this->size = $size;
        $this->showTooltip = $showTooltip;
        $this->showDetails = $showDetails;
        
        $planDisplayService = app(PlanDisplayService::class);
        $this->planInfo = $planDisplayService->getScriptPlanAvailability($script);
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render()
    {
        return view('components.script-plan-indicator');
    }

    /**
     * Get size-specific CSS classes
     */
    public function getSizeClasses(): string
    {
        return match($this->size) {
            'xs' => 'badge-xs',
            'sm' => 'badge-sm',
            'md' => 'badge-md',
            'lg' => 'badge-lg',
            default => 'badge-sm'
        };
    }
}