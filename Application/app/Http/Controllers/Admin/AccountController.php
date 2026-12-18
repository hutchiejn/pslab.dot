<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\TwoFactorOtpService;
use Hash;
use Illuminate\Http\Request;
use Validator;

class AccountController extends Controller
{
    public function __construct(
        protected TwoFactorOtpService $otpService,
    ) {
    }

    public function index()
    {
        $qrCode = null;
        if (!$this->admin()->google2fa_status) {
            $google2fa = app('pragmarx.google2fa');
            $secret = $this->admin()->google2fa_secret;

            // Avoid regenerating the secret on every page load; that makes OTP verification
            // flaky (especially if the user refreshes/back() after an error).
            if (!$secret) {
                $secretKey = encrypt($google2fa->generateSecretKey());
                $this->admin()->update(['google2fa_secret' => $secretKey]);
                $secret = $this->admin()->google2fa_secret;
            }

            $qrCode = $secret
                ? $google2fa->getQRCodeInline(@settings('general')->site_name, $this->admin()->email, $secret)
                : null;
        }
        return view('admin.account', [
            'admin' => $this->admin(),
            'qrCode' => $qrCode,
        ]);
    }

    public function updateDetails(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'avatar' => ['image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'email' => ['required', 'email', 'unique:admins,email,' . $this->admin()->id],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        if ($request->has('avatar')) {
            if ($this->admin()->avatar == 'images/avatars/default.png') {
                $uploadAvatar = imageUpload($request->file('avatar'), 'images/avatars/admins/', '110x110');
            } else {
                $uploadAvatar = imageUpload($request->file('avatar'), 'images/avatars/admins/', '110x110', null, $this->admin()->avatar);
            }
        } else {
            $uploadAvatar = $this->admin()->avatar;
        }

        $update = Admin::where('id', $this->admin()->id)->update([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'email' => $request->email,
            'avatar' => $uploadAvatar,
        ]);

        if ($update) {
            toastr()->success(admin_lang('Updated Successfully'));
            return back();
        }
    }

    public function updatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current-password' => ['required'],
            'new-password' => ['required', 'string', 'min:6', 'confirmed'],
            'new-password_confirmation' => ['required'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        if (!(Hash::check($request->get('current-password'), $this->admin()->password))) {
            toastr()->error(admin_lang('Your current password does not matches with the password you provided.'));
            return back();
        }

        if (strcmp($request->get('current-password'), $request->get('new-password')) == 0) {
            toastr()->error(admin_lang('New Password cannot be same as your current password. Please choose a different password.'));
            return back();
        }

        $update = Admin::where('id', $this->admin()->id)->update([
            'password' => bcrypt($request->get('new-password')),
        ]);

        if ($update) {
            toastr()->success(admin_lang('Updated Successfully'));
            return back();
        }
    }

    public function enable2FA(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        $result = $this->otpService->verify($this->admin()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? admin_lang('2FA needs to be reset. Please contact support.')
                : admin_lang('Invalid OTP code');
            toastr()->error($message);
            return back();
        }

        $update2FaStatus = $this->admin()->update(['google2fa_status' => true]);
        if ($update2FaStatus) {
            session()->put('admin_2fa', hashId($this->admin()->id));
            toastr()->success(admin_lang('2FA Authentication has been enabled successfully'));
            return back();
        }
    }

    public function disable2FA(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'otp_code' => ['required', 'numeric'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back();
        }

        $result = $this->otpService->verify($this->admin()->google2fa_secret, (string) $request->otp_code);
        if (!$result['ok']) {
            $message = $result['reason'] === 'missing_secret'
                ? admin_lang('2FA needs to be reset. Please contact support.')
                : admin_lang('Invalid OTP code');
            toastr()->error($message);
            return back();
        }

        $update2FaStatus = $this->admin()->update(['google2fa_status' => false]);
        if ($update2FaStatus) {
            if ($request->session()->has('admin_2fa')) {
                session()->forget('admin_2fa');
            }
            toastr()->success(admin_lang('2FA Authentication has been disabled successfully'));
            return back();
        }
    }

    protected function admin()
    {
        return authAdmin();
    }
}
