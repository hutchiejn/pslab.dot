<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Engine;
use App\Models\GeneratedImage;
use App\Models\Script;
use App\Services\UserActivationService;

class HomeController extends Controller
{
    public function __construct(
        protected UserActivationService $userActivationService
    ) {
    }

    public function index()
    {
        $generatedImages = GeneratedImage::public()
            ->notExpired()
            ->limit(settings('limits')->home_page_images)
            ->orderbyDesc('id')->get();

        // Get initial scripts for homepage showcase (first batch)
        $scripts = Script::with('category')
            ->enabled()
            ->orderBy('created_at', 'desc')
            ->paginate(12); // Load 12 scripts per page for lazy loading
        
        // Eager load plans for all scripts to avoid N+1 queries
        Script::withIncludedPlans($scripts);
        $this->userActivationService->appendScriptAccessStates(
            $scripts,
            auth()->check() ? auth()->user() : null
        );

        return view('home', [
            'generatedImages' => $generatedImages,
            'scripts' => $scripts,
        ]);
    }

    public function loadMoreScripts()
    {
        $scripts = Script::with('category')
            ->enabled()
            ->orderBy('created_at', 'desc')
            ->paginate(12);
        
        // Eager load plans for all scripts to avoid N+1 queries
        Script::withIncludedPlans($scripts);
        $this->userActivationService->appendScriptAccessStates(
            $scripts,
            auth()->check() ? auth()->user() : null
        );

        return response()->json([
            'html' => view('scripts.partials.script-cards', compact('scripts'))->render(),
            'hasMore' => $scripts->hasMorePages(),
            'nextPage' => $scripts->currentPage() + 1
        ]);
    }
}
