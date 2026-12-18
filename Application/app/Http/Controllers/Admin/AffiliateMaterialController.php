<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateMaterial;
use App\Services\AffiliateMaterialService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AffiliateMaterialController extends Controller
{
    public function index()
    {
        return view('admin.affiliates.materials.index', ['materials' => AffiliateMaterial::latest()->paginate(20)]);
    }

    public function create()
    {
        return view('admin.affiliates.materials.form', ['material' => new AffiliateMaterial]);
    }

    public function edit(AffiliateMaterial $material)
    {
        return view('admin.affiliates.materials.form', compact('material'));
    }

    public function store(Request $request, AffiliateMaterialService $service)
    {
        return $this->persist($request, new AffiliateMaterial, $service);
    }

    public function update(Request $request, AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        return $this->persist($request, $material, $service);
    }

    private function persist(Request $request, AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(array_keys(AffiliateMaterial::CATEGORIES))],
            'is_published' => ['required', 'boolean'],
            'creative' => [$material->exists ? 'nullable' : 'required', 'file', 'mimes:png,jpg,jpeg,webp,pdf', 'extensions:png,jpg,jpeg,webp,pdf', 'max:20480'],
            'thumbnail' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
        ]);
        $service->save($material, $data, $request->file('creative'), $request->file('thumbnail'));

        return redirect()->route('admin.affiliates.materials.index')->with('status', 'Marketing material saved successfully.');
    }

    public function preview(AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        return $service->fileResponse($material, true);
    }

    public function destroy(AffiliateMaterial $material, AffiliateMaterialService $service)
    {
        $service->delete($material);

        return redirect()->route('admin.affiliates.materials.index')->with('status', 'Marketing material deleted.');
    }
}
