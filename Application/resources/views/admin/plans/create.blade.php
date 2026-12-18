@extends('admin.layouts.form')
@section('title', admin_lang('Create a new plan'))
@section('container', 'container-max-lg')
@section('back', route('admin.plans.index'))
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.plans.store') }}" method="POST">
        @csrf
        <div class="card custom-card mb-4">
            <div class="card-header bg-primary text-white">
                {{ admin_lang('Plan details') }}
            </div>
            <ul id="customFeatures" class="custom-list-group list-group list-group-flush">
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Multi-Exchange Bots') }} :</strong></label>
                            <small>{{ admin_lang('Allow one logical bot to execute on more than one exchange account.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="hidden" name="multi_exchange_enabled" value="0">
                            <input type="checkbox" name="multi_exchange_enabled" value="1" data-toggle="toggle"
                                data-on="{{ admin_lang('Enabled') }}" data-off="{{ admin_lang('Disabled') }}"
                                {{ old('multi_exchange_enabled') ? 'checked' : '' }}>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Maximum Exchanges Per Bot') }} :</strong></label>
                            <small>{{ admin_lang('Used only when Multi-Exchange Bots is enabled. Disabled plans always allow one.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_exchanges_per_bot" class="form-control"
                                value="{{ old('max_exchanges_per_bot', 1) }}" min="1" max="50">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label"><strong>{{ admin_lang('Plan Name') }} : <span
                                        class="red">*</span></strong></label>
                        </div>
                        <div class="col-12 col-lg-2">
                            <input type="checkbox" name="is_featured" class="form-check-input">
                            <label>{{ admin_lang('Featured plan') }}</label>
                        </div>
                        <div class="col col-lg-4">
                            <input type="text" name="name" class="form-control" required value="{{ old('name') }}"
                                placeholder="{{ admin_lang('Enter plan name') }}" autofocus>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Short Description') }} : <span
                                        class="red">*</span></strong></label>
                        </div>
                        <div class="col-12 col-lg-4">
                            <textarea name="short_description" class="form-control" required placeholder="{{ admin_lang('Max 150 character') }}">{{ old('short_description') }}</textarea>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label"><strong>{{ admin_lang('Plan Interval') }} : <span
                                        class="red">*</span></strong></strong></label>
                        </div>
                        <div class="col col-lg-4">
                            <select name="interval" class="form-select" required>
                                <option value="3" {{ old('interval') == 3 ? 'selected' : '' }}>
                                    {{ admin_lang('Daily') }}
                                </option>
                                <option value="1" {{ old('interval') == 1 ? 'selected' : '' }}>
                                    {{ admin_lang('Monthly') }}
                                </option>
                                <option value="2" {{ old('interval') == 2 ? 'selected' : '' }}>
                                    {{ admin_lang('Yearly') }}
                                </option>
                            </select>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label"><strong>{{ admin_lang('Plan Price') }} : <span
                                        class="red">*</span></strong></strong></label>
                        </div>
                        <div class="col-12 col-lg-2">
                            <input type="checkbox" name="is_free" class="free-plan-checkbox form-check-input">
                            <label>{{ admin_lang('Free') }}</label>
                        </div>
                        <div class="col col-lg-4">
                            <div class="custom-input-group input-group plan-price">
                                <input type="text" name="price" class="form-control input-price"
                                    value="{{ old('price') }}" placeholder="0.00" required />
                                <span class="input-group-text"><strong>{{ $settings->currency->code }}</strong></span>
                            </div>
                        </div>
                    </div>
                </li>
                <li class="plan-require-login list-group-item d-none">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Require Login') }} :
                                </strong></label>
                            <small>{{ admin_lang('Without login, the guests will be able to generate the images.') }}</small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="checkbox" name="login_require" data-toggle="toggle"
                                data-on="{{ admin_lang('Yes') }}" data-off="{{ admin_lang('No') }}"
                                {{ old('login_require') ? 'checked' : '' }}>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Pinescripts') }}
                                    : <span class="red">*</span></strong></label>
                            <small>{{ admin_lang('Enter the allowed pinescripts for this plan.') }}</small>
                        </div>
                        <div class="col-12 col-lg-6">
                            <select name="scripts[]" class="form-select select2" multiple="multiple">
                                @foreach ($scripts as $script)
                                    <option value="{{ $script->id }}">
                                        {{ $script->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Stripe Product ID') }} :</strong></label>
                            <small>{{ admin_lang('Optional reference to the Stripe product for this plan.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="text" name="stripe_product_id" class="form-control"
                                value="{{ old('stripe_product_id') }}"
                                placeholder="{{ admin_lang('prod_...') }}">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Stripe Price ID') }} :</strong></label>
                            <small>{{ admin_lang('Required for paid plans. Use the recurring Stripe price that matches this billing interval.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="text" name="stripe_price_id" class="form-control"
                                value="{{ old('stripe_price_id') }}"
                                placeholder="{{ admin_lang('price_...') }}">
                        </div>
                    </div>
                </li>
                @include('admin.plans.trial-days', ['trialDays' => 0])
                @include('admin.plans.visibility', ['isVisible' => true])
                <li class="list-group-item">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Show advertisements') }} :
                                </strong></label>
                            <small>{{ admin_lang('Show the advertisements (Yes/No)') }}</small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="checkbox" name="advertisements" data-toggle="toggle"
                                data-on="{{ admin_lang('Yes') }}" data-off="{{ admin_lang('No') }}"
                                {{ old('advertisements') ? 'checked' : '' }}>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Max TradingView Usernames') }} :</strong></label>
                            <small>{{ admin_lang('Maximum number of TradingView usernames users can add. Leave empty or set to 0 for unlimited.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_tradingview_usernames" class="form-control" 
                                value="{{ old('max_tradingview_usernames') }}" 
                                min="0" max="1000" 
                                placeholder="{{ admin_lang('Leave empty for unlimited') }}">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Max Active Bots') }} :</strong></label>
                            <small>{{ admin_lang('Maximum running bots allowed for this plan. Leave empty or set to 0 for unlimited.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_active_bots" class="form-control"
                                value="{{ old('max_active_bots') }}"
                                min="0" max="1000"
                                placeholder="{{ admin_lang('Leave empty for unlimited') }}">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Max Margin Per Bot (USDT)') }} :</strong></label>
                            <small>{{ admin_lang('Maximum initial margin (investment amount) allowed per bot for this plan. Leave empty or set to 0 for unlimited.') }}</small>
                        </div>
                        <div class="col-12 col-lg-4">
                            <input type="number" name="max_margin_per_bot" class="form-control"
                                value="{{ old('max_margin_per_bot') }}"
                                min="0" max="999999999" step="0.01"
                                placeholder="{{ admin_lang('Leave empty for unlimited') }}">
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Allow Bot Sharing') }} :</strong></label>
                            <small>{{ admin_lang('Allow users on this plan to create copy bot invite links and email invitations.') }}</small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="hidden" name="allow_bot_sharing" value="0">
                            <input type="checkbox" name="allow_bot_sharing" value="1" data-toggle="toggle"
                                data-on="{{ admin_lang('Yes') }}" data-off="{{ admin_lang('No') }}"
                                {{ old('allow_bot_sharing') ? 'checked' : '' }}>
                        </div>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-6">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Allowed Exchanges') }} :</strong></label>
                            <small>{{ admin_lang('Limit this plan to selected exchanges. Leave empty to allow all exchanges.') }}</small>
                        </div>
                        <div class="col-12 col-lg-6">
                            <select name="allowed_exchange_ids[]" class="form-select select2" multiple="multiple">
                                @foreach ($exchanges as $exchange)
                                    <option value="{{ $exchange->id }}"
                                        @selected(in_array((string) $exchange->id, old('allowed_exchange_ids', []), true))>
                                        {{ $exchange->displayLabel() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </li>
                {{--
                <li class="list-group-item">
                    <div class="row align-items-center">
                        <div class="col-8 col-lg-8">
                            <label class="col-form-label d-block"><strong>{{ admin_lang('Watermark') }} :
                                </strong></label>
                            <small>{{ admin_lang('Add watermark in generated images (Yes/No)') }}</small>
                        </div>
                        <div class="col-4 col-lg-4">
                            <input type="checkbox" name="watermark" data-toggle="toggle"
                                data-on="{{ admin_lang('Yes') }}" data-off="{{ admin_lang('No') }}"
                                {{ old('watermark') ? 'checked' : '' }}>
                        </div>
                    </div>
                </li>
                --}}
            </ul>
        </div>
        <button type="button" id="addCustomFeature" class="btn btn-dark"><i
                class="fa fa-plus me-2"></i>{{ admin_lang('Add custom feature') }}</button>
    </form>
    @push('scripts_libs')
        <script src="{{ asset('assets/vendor/libs/jquery/jquery.priceformat.min.js') }}"></script>
    @endpush
    @push('top_scripts')
        <script>
            "use strict";
            var customFeatureI = -1;
        </script>
    @endpush
@endsection
