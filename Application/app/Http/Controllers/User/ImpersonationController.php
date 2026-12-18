<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Impersonation\ImpersonationService;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function leave(Request $request, ImpersonationService $impersonationService)
    {
        if (!$impersonationService->isImpersonating($request)) {
            return redirect()->route('user.dashboard.index');
        }

        $impersonationService->stop($request);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Impersonation ended.',
                'redirect' => route('admin.users.index'),
            ]);
        }

        toastr()->success('Impersonation ended.');

        return redirect()->route('admin.users.index');
    }
}

