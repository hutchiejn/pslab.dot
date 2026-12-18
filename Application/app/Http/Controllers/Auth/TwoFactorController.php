<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorOtpService;
use App\Services\TwoFactorRateLimitService;
use App\Services\TwoFactorTrustedDeviceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Validator;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorRateLimitService $twoFactorRateLimitService,
        protected TwoFactorOtpService $otpService,
        protected TwoFactorTrustedDeviceService $trustedDeviceService,
    ) {
    }

    public function show2FaVerifyForm()
    {
        if (authUser()->google2fa_status) {
            if (Session::has('2fa') || $this->trustedDeviceService->isTrusted(request(), authUser())) {
                return redirect()->route('user.dashboard.index');
            }
        } else {
            return redirect()->route('user.dashboard.index');
        }
        return view('auth.2fa');
    }

    public function verify2fa(Request $request)
    {
        $lockoutSeconds = $this->twoFactorRateLimitService->lockoutSeconds('user', authUser()->id, $request);
        if ($lockoutSeconds > 0) {
            toastr()->error(lang('Too many OTP attempts. Please try again later.', 'auth'));
            return back();
        }

        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }

            $this->twoFactorRateLimitService->hit('user', authUser()->id, $request);

            return back();
        }

        $result = $this->otpService->verify(authUser()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? lang('2FA needs to be reset. Please contact support.', 'auth')
                : lang('Invalid OTP code', 'auth');
            toastr()->error($message);

            $this->twoFactorRateLimitService->hit('user', authUser()->id, $request);

            return back();
        }

        $this->twoFactorRateLimitService->clear('user', authUser()->id, $request);
        Session::put('2fa', authUser()->id);
        $this->trustedDeviceService->trust(authUser());
        return redirect()->route('user.dashboard.index');
    }
}
