<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Scripts;

use App\Http\Controllers\Controller;
use App\Models\Market;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Http\Request;
use Validator;

class MarketController extends Controller
{
    /**
     * Display a listing of markets.
     */
    public function index(Request $request)
    {
        $markets = Market::all();
        return view('admin.scripts.markets.index', ['markets' => $markets]);
    }

    /**
     * Generate slug for market name.
     */
    public function slug(Request $request)
    {
        $slug = null;
        if ($request->content !== null) {
            $slug = SlugService::createSlug(Market::class, 'slug', $request->content);
        }
        return response()->json(['slug' => $slug]);
    }

    /**
     * Show the form for creating a new market.
     */
    public function create()
    {
        return view('admin.scripts.markets.create');
    }

    /**
     * Store a newly created market in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', 'min:2'],
            'slug' => ['required', 'string', 'unique:markets', 'alpha_dash'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }

        $market = Market::create([
            'name' => $request->name,
            'slug' => $request->slug,
            'description' => $request->description,
        ]);

        if ($market) {
            toastr()->success(admin_lang('Created Successfully'));
            return redirect()->route('admin.scripts.markets.edit', $market->id);
        }
    }

    /**
     * Show the form for editing the specified market.
     */
    public function edit(Market $market)
    {
        return view('admin.scripts.markets.edit', ['market' => $market]);
    }

    /**
     * Update the specified market in storage.
     */
    public function update(Request $request, Market $market)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', 'min:2'],
            'slug' => ['required', 'string', 'alpha_dash', 'unique:markets,slug,' . $market->id],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        $market->update([
            'name' => $request->name,
            'slug' => $request->slug,
            'description' => $request->description,
        ]);

        toastr()->success(admin_lang('Updated Successfully'));
        return back();
    }

    /**
     * Remove the specified market from storage.
     */
    public function destroy(Market $market)
    {
        if ($market->scripts()->count() > 0) {
            toastr()->error(admin_lang('The selected market has scripts, it cannot be deleted'));
            return back();
        }

        $market->delete();
        toastr()->success(admin_lang('Deleted Successfully'));
        return back();
    }
}
