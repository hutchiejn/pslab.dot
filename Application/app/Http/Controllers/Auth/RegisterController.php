<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Controller;
use App\Methods\ReCaptchaValidation;
use App\Models\User;
use App\Services\CountryDetectionService;
use App\Services\ReferralTrackingService;
use App\Services\TradingviewToolDomainService;
use App\Services\UserTimezoneService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
     */

    use RegistersUsers;

    private CountryDetectionService $countryDetectionService;
    private UserTimezoneService $userTimezoneService;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    public function __construct()
    {
        $this->middleware('guest')->except('showSuccess');
        $this->countryDetectionService = app(CountryDetectionService::class);
        $this->userTimezoneService = app(UserTimezoneService::class);
    }

    /**
     * Create a new admin notification
     *
     * @return // save data
     */
    public static function createAdminNotify($user)
    {
        $title = $user->name . ' ' . admin_lang('has registered');
        $image = asset($user->avatar);
        $link = route('admin.users.edit', $user->id);
        return adminNotify($title, $image, $link);
    }

    /**
     * Show the application registration form.
     *
     * @return \Illuminate\View\View
     */
    public function showRegistrationForm(Request $request)
    {
        return response()->view('auth.register', [
            'returnTo' => $this->resolveSafeReturnUrl($request),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'terms' => ['sometimes', 'required'],
        ] + app(ReCaptchaValidation::class)->validate());
    }

    /**
     * Before register a new user
     *
     * @return //redirect
     */
    public function register(Request $request)
    {
        $data = $request->all();
        $this->validator($data)->validate();
        $user = $this->create($data);
        app(ReferralTrackingService::class)->bindReferrerToUser($user, $request);
        event(new Registered($user));
        $this->guard()->login($user);
        $this->flashMetaPixelCompleteRegistration($request, $user->id, 'email');
        return $this->registered($request, $user)
        ?: redirect($this->redirectPath());
    }

    protected function registered(Request $request, $user)
    {
        return redirect()->route('register.success');
    }

    public function showSuccess(Request $request)
    {
        return view('auth.register-success', [
            'metaPixelCompleteRegistration' => $request->session()->pull('meta_pixel_complete_registration'),
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  array  $data
     * @return \App\Models\User
     */
    protected function create(array $data)
    {
        $detectedCountry = $this->countryDetectionService->detect();

        $user = User::create([
            'email' => $data['email'],
            'address' => $detectedCountry ? ['country' => $detectedCountry->name] : null,
            'timezone' => $this->userTimezoneService->resolveForCountry($detectedCountry),
            'avatar' => 'images/avatars/default.png',
            'password' => Hash::make($data['password']),
        ]);

        if ($user) {
            self::createAdminNotify($user);
            LoginController::setLog($user);
        }

        return $user;
    }

    protected function resolveSafeReturnUrl(Request $request): ?string
    {
        return app(TradingviewToolDomainService::class)
            ->resolveSafeReturnUrl($request->input('return_to', $request->query('return_to')));
    }

    public function redirectPath()
    {
        return route('user.dashboard.index');
    }

    protected function flashMetaPixelCompleteRegistration(Request $request, int $userId, string $method): void
    {
        $request->session()->put('meta_pixel_complete_registration', [
            'event_key' => 'registration_' . $userId . '_' . now()->timestamp,
            'payload' => [
                'registration_method' => $method,
            ],
        ]);
    }
}
