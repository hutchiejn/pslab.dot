<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AffiliateMaterial;
use App\Services\AffiliateMaterialService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AffiliateMaterialController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', Rule::in(array_keys(AffiliateMaterial::CATEGORIES))],
        ]);
        $materials = AffiliateMaterial::published()
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where('title', 'like', '%' . $search . '%'))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->latest()->paginate(12)->withQueryString();

        return view('user.settings.affiliate-materials', compact('materials'));
    }

    public function preview(AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        abort_unless($material->is_published, 404);

        return $service->fileResponse($material, true);
    }

    public function download(AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        abort_unless($material->is_published, 404);

        return $service->fileResponse($material);
    }
}
