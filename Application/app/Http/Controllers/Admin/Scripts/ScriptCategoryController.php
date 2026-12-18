<?php

namespace App\Http\Controllers\Admin\Scripts;

use App\Http\Controllers\Controller;
use App\Models\ScriptCategory;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Http\Request;
use Validator;

class ScriptCategoryController extends Controller
{
    public function index(Request $request)
    {
        $categories = ScriptCategory::all();
        return view('admin.scripts.categories.index', ['categories' => $categories]);
    }

    public function slug(Request $request)
    {
        $slug = null;
        if ($request->content != null) {
            $slug = SlugService::createSlug(ScriptCategory::class, 'slug', $request->content);
        }
        return response()->json(['slug' => $slug]);
    }

    public function create()
    {
        return view('admin.scripts.categories.create');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'max:255', 'min:2'],
            'slug' => ['required', 'unique:script_categories', 'alpha_dash'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        $category = ScriptCategory::create([
            'name' => $request->name,
            'slug' => $request->slug,
        ]);

        if ($category) {
            toastr()->success(admin_lang('Created Successfully'));
            return redirect()->route('admin.scripts.categories.edit', $category->id);
        }
    }

    public function edit(ScriptCategory $category)
    {
        return view('admin.scripts.categories.edit', ['category' => $category]);
    }

    public function update(Request $request, ScriptCategory $category)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'max:255', 'min:2'],
            'slug' => ['required', 'alpha_dash', 'unique:blog_categories,slug,' . $category->id],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        $category->update([
            'name' => $request->name,
            'slug' => $request->slug,
        ]);

        toastr()->success(admin_lang('Updated Successfully'));
        return back();

    }

    public function destroy(ScriptCategory $category)
    {
        if ($category->scripts->count() > 0) {
            toastr()->error(admin_lang('The selected category has scripts, it cannot be deleted'));
            return back();
        }

        $category->delete();
        toastr()->success(admin_lang('Deleted Successfully'));
        return back();
    }
}
