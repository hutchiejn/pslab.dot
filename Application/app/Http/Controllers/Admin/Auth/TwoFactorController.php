<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorOtpService;
use App\Services\TwoFactorRateLimitService;
use Illuminate\Http\Request;
use Validator;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorRateLimitService $twoFactorRateLimitService,
        protected TwoFactorOtpService $otpService,
    ) {
    }

    public function show2FaVerifyForm()
    {
        if (!authAdmin()->google2fa_status ||
            session()->has('admin_2fa') && session('admin_2fa') == hashId(authAdmin()->id)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.2fa');
    }

    public function verify2fa(Request $request)
    {
        $lockoutSeconds = $this->twoFactorRateLimitService->lockoutSeconds('admin', authAdmin()->id, $request);
        if ($lockoutSeconds > 0) {
            toastr()->error(admin_lang('Too many OTP attempts. Please try again later.'));
            return back();
        }

        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }

            $this->twoFactorRateLimitService->hit('admin', authAdmin()->id, $request);

            return back();
        }

        $google2fa = app('pragmarx.google2fa');
        $result = $this->otpService->verify(authAdmin()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? admin_lang('2FA needs to be reset. Please contact support.')
                : admin_lang('Invalid OTP code');
            toastr()->error($message);

            $this->twoFactorRateLimitService->hit('admin', authAdmin()->id, $request);

            return back();
        }

        $this->twoFactorRateLimitService->clear('admin', authAdmin()->id, $request);
        session()->put('admin_2fa', hashId(authAdmin()->id));
        return redirect()->route('admin.dashboard');
    }
}
