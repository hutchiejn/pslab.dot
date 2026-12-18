<?php

namespace App\Http\Controllers\Admin\Navigation;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\NavbarMenu;
use App\Services\Navigation\MenuConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Validator;

class NavbarMenuController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->has('lang')) {
            $language = Language::where('code', $request->lang)->firstOrFail();
            $navbarMenuLinks = NavbarMenu::where('lang', $language->code)->whereNull('parent_id')->with(['children' => function ($query) {
                $query->byOrder();
            }])->byOrder()->get();
            return view('admin.navigation.navbarMenu.index', [
                'navbarMenuLinks' => $navbarMenuLinks,
                'active' => $language->name,
                'activeLanguageCode' => $language->code,
                'menuTree' => $navbarMenuLinks->map(fn ($menu) => [
                    'id' => $menu->id,
                    'children' => $menu->children->map(fn ($child) => ['id' => $child->id])->values()->all(),
                ])->values()->all(),
            ]);
        } else {
            return redirect(url()->current() . '?lang=' . env('DEFAULT_LANGUAGE'));
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('admin.navigation.navbarMenu.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'lang' => ['required', 'string', 'max:3', 'exists:languages,code'],
            'name' => ['required', 'string', 'max:100', 'unique:navbar_menu'],
            'link' => ['bail', 'required', 'string', 'max:2048', function ($attribute, $value, $fail) {
                if (!MenuConfiguration::safeLink($value)) {
                    $fail('Use a relative site path, an anchor, or an HTTP(S) URL.');
                }
            }],
            'placement' => ['required', Rule::in(MenuConfiguration::PLACEMENTS)],
            'audience' => ['required', Rule::in(MenuConfiguration::AUDIENCES)],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }
        $countLinks = NavbarMenu::where('lang', $request->lang)->whereNull('parent_id')->max('order') ?? 0;
        $navbarMenu = NavbarMenu::create([
            'lang' => $request->lang,
            'name' => $request->name,
            'link' => $request->link,
            'placement' => $request->placement,
            'audience' => $request->audience,
            'order' => $countLinks + 1,
        ]);
        if ($navbarMenu) {
            toastr()->success(admin_lang('Created Successfully'));
            return redirect(route('admin.navbarMenu.index') . '?lang=' . $navbarMenu->lang);
        }
    }

    /**
     *  nestable menu
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function nestable(Request $request)
    {
        $validated = $request->validate([
            'lang' => ['required', 'string', 'max:3', 'exists:languages,code'],
            'ids' => ['required', 'string', 'json', 'max:100000'],
        ]);
        try {
            $data = json_decode($validated['ids'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new \InvalidArgumentException('Invalid menu tree.');
            }
            DB::transaction(function () use ($data, $validated) {
                $records = NavbarMenu::where('lang', $validated['lang'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $updates = MenuConfiguration::reorder($data, $records->keys()->all());
                foreach ($updates as $id => $values) {
                    $records[$id]->update($values);
                }
            });
        } catch (\InvalidArgumentException | \JsonException $exception) {
            toastr()->error($exception->getMessage());
            return back();
        }
        toastr()->success(admin_lang('Updated Successfully'));
        return back();
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\NavbarMenu  $navbarMenu
     * @return \Illuminate\Http\Response
     */
    public function show(NavbarMenu $navbarMenu)
    {
        return abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\NavbarMenu  $navbarMenu
     * @return \Illuminate\Http\Response
     */
    public function edit(NavbarMenu $navbarMenu)
    {
        return view('admin.navigation.navbarMenu.edit', ['navbarMenu' => $navbarMenu]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\NavbarMenu  $navbarMenu
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, NavbarMenu $navbarMenu)
    {
        $validator = Validator::make($request->all(), [
            'lang' => ['required', 'string', 'max:3', 'exists:languages,code'],
            'name' => ['required', 'string', 'max:100', 'unique:navbar_menu,name,' . $navbarMenu->id],
            'link' => ['bail', 'required', 'string', 'max:2048', function ($attribute, $value, $fail) {
                if (!MenuConfiguration::safeLink($value)) {
                    $fail('Use a relative site path, an anchor, or an HTTP(S) URL.');
                }
            }],
            'placement' => ['required', Rule::in(MenuConfiguration::PLACEMENTS)],
            'audience' => ['required', Rule::in(MenuConfiguration::AUDIENCES)],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }
        if ($request->lang !== $navbarMenu->lang && ($navbarMenu->parent_id !== null || $navbarMenu->children()->exists())) {
            toastr()->error('Move this link out of its group before changing language.');
            return back()->withInput();
        }
        $updateMenu = $navbarMenu->update([
            'lang' => $request->lang,
            'name' => $request->name,
            'link' => $request->link,
            'placement' => $request->placement,
            'audience' => $request->audience,
        ]);
        if ($updateMenu) {
            toastr()->success(admin_lang('Updated Successfully'));
            return back();
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\NavbarMenu  $navbarMenu
     * @return \Illuminate\Http\Response
     */
    public function destroy(NavbarMenu $navbarMenu)
    {
        // Do not implicitly delete or orphan a whole group of menu destinations.
        $deleted = DB::transaction(function () use ($navbarMenu) {
            $record = NavbarMenu::whereKey($navbarMenu->getKey())->lockForUpdate()->firstOrFail();
            if ($record->children()->exists()) {
                return false;
            }
            return $record->delete();
        });
        if (!$deleted) {
            toastr()->error('Move or remove the child links before deleting this menu group.');
            return back();
        }
        toastr()->success(admin_lang('Deleted Successfully'));
        return back();
    }
}
