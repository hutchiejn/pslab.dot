<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use Illuminate\Http\Request;

class AdvertisementController extends Controller
{
    public function index()
    {
        $headAd = Advertisement::query()->firstOrCreate(
            ['alias' => 'head_code'],
            [
                'position' => 'Head Code',
                'size' => null,
                'code' => '<!--Head code -->',
                'status' => false,
            ]
        );

        $advertisements = Advertisement::all();

        return view('admin.advertisements.index', ['advertisements' => $advertisements, 'headAd' => $headAd]);
    }

    public function edit(Advertisement $advertisement)
    {
        return view('admin.advertisements.edit', ['advertisement' => $advertisement]);
    }

    public function update(Request $request, Advertisement $advertisement)
    {
        if ($request->has('status') && is_null($request->code)) {
            toastr()->error(admin_lang('Advertisement code cannot be empty'));
            return back();
        }
        $request->status = ($request->has('status')) ? 1 : 0;
        $update = $advertisement->update([
            'code' => $request->code,
            'status' => $request->status,
        ]);
        if ($update) {
            toastr()->success(admin_lang('Updated Successfully'));
            return back();
        }
    }
}
