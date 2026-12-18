@extends('user.layouts.app')
@section('title', lang('Settings', 'account'))
@section('container', 'dash-container-small')
@section('content')
    <div class="settings">
        <div class="row g-3">
            @include('user.includes.settings-sidebar')
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">{{ lang('2FA Authentication', 'account') }}</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <p class="text-muted">
                                {{ lang('2fa top description', 'account') }}
                            </p>
                            <div class="row my-3">
                                <div class="col-lg-5 m-auto">
                                    @if (!$user->google2fa_status)
                                        <div class="text-center mb-2">
                                            {!! $QR_Image !!}
                                        </div>
                                        <div class="input-group mb-3">
                                            <input id="input-link" type="text" class="form-control form-control-md"
                                                value="{{ $user->google2fa_secret }}" readonly>
                                            <button type="button" class="btn btn-light btn-copy"
                                                data-clipboard-target="#input-link" title="Copy 2FA secret"
                                                aria-label="Copy 2FA secret"><i
                                                    class="far fa-clone"></i></button>
                                        </div>
                                        <a href="#" class="btn btn-primary ldp-btn-gradient btn-md w-100" data-bs-toggle="modal"
                                            data-bs-target="#towfactorModal">{{ lang('Enable 2FA Authentication', 'account') }}</a>
                                    @else
                                        <a href="#" class="btn btn-danger ldp-btn-gradient btn-md w-100" data-bs-toggle="modal"
                                            data-bs-target="#towfactorDisableModal">{{ lang('Disable 2FA Authentication', 'account') }}</a>
                                    @endif
                                </div>
                            </div>
                            <p class="text-muted mb-2">
                                {{ lang('2fa bottom description', 'account') }}:
                            </p>
                            <li class="mb-1"><a target="_blank"
                                    href="https://apps.apple.com/us/app/google-authenticator/id388497605">{{ lang('Google Authenticator for iOS', 'account') }}</a>
                            </li>
                            <li class="mb-1"><a target="_blank"
                                    href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2&hl=en&gl=US">{{ lang('Google Authenticator for Android', 'account') }}</a>
                            </li>
                            <li class="mb-1"><a target="_blank"
                                    href="https://apps.apple.com/us/app/microsoft-authenticator/id983156458">{{ lang('Microsoft Authenticator for iOS', 'account') }}</a>
                            </li>
                            <li><a target="_blank"
                                    href="https://play.google.com/store/apps/details?id=com.azure.authenticator&hl=en_US&gl=US">{{ lang('Microsoft Authenticator for Android', 'account') }}</a>
                            </li>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @if (!$user->google2fa_status)
        <x-modal id="towfactorModal" :showCloseButton="false" bodyClass="">
            <form action="{{ route('user.settings.2fa.enable') }}" method="POST" data-ajax-submit>
                @csrf
                <div class="mb-3">
                    <label class="form-label">{{ lang('OTP Code', 'forms') }}</label>
                    <input type="text" name="otp_code" class="form-control form-control-md input-numeric"
                        placeholder="••• •••" maxlength="6" required>
                </div>
                <div class="d-flex justify-content-between">
                    <button type="submit"
                        class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing...">{{ lang('Enable', 'account') }}</button>
                    <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                        data-bs-dismiss="modal">{{ lang('Close') }}</button>
                </div>
            </form>
        </x-modal>
    @else
        <x-modal id="towfactorDisableModal" :showCloseButton="false" bodyClass="">
            <form action="{{ route('user.settings.2fa.disable') }}" method="POST" data-ajax-submit>
                @csrf
                <div class="mb-3">
                    <label class="form-label">{{ lang('OTP Code', 'forms') }}</label>
                    <input type="text" name="otp_code" class="form-control form-control-md input-numeric"
                        placeholder="••• •••" maxlength="6" required>
                </div>
                <div class="d-flex justify-content-between">
                    <button type="submit"
                        class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing...">{{ lang('Disable', 'account') }}</button>
                    <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                        data-bs-dismiss="modal">{{ lang('Close') }}</button>
                </div>
            </form>
        </x-modal>
    @endif
    @push('scripts_libs')
        <script src="{{ asset('assets/vendor/libs/clipboard/clipboard.min.js') }}"></script>
    @endpush
@endsection
