@extends('layouts.single')
@section('title', lang('Contact Us', 'pages'))

@section('content')
    {!! ads_other_pages_top() !!}
    
    <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
            <!-- Page Header -->
            <div class="legal-page-header mb-5">
                <h1 class="legal-page-title mb-3">{{ lang('Contact Us', 'pages') }}</h1>
                <p class="legal-page-subtitle">
                    {{ str_replace('Tradeless', $settings->general->site_name ?? 'Tradeless', lang('Have questions about our scripts, pricing, tools, or your account? Send us a message and the Tradeless team will get back to you as soon as possible.', 'pages')) }}
                </p>
            </div>

            <!-- Contact Form Section -->
            <section class="legal-section">
                <div class="contact-form-card">
                    <form action="{{ route('contact') }}" method="POST">
                        @csrf
                        <div class="row row-cols-1 g-3 row-cols-md-2 gx-3 mb-3">
                            <div class="col">
                                <label class="form-label">{{ lang('Name', 'forms') }}</label>
                                <input type="text" name="name" class="form-control form-control-md"
                                    value="{{ authUser()->name ?? old('name') }}" required />
                            </div>
                            <div class="col">
                                <label class="form-label">{{ lang('Email address', 'forms') }}</label>
                                <input type="email" name="email" class="form-control form-control-md"
                                    value="{{ authUser()->email ?? old('email') }}" required />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ lang('Subject', 'forms') }}</label>
                            <input type="text" name="subject" class="form-control form-control-md"
                                value="{{ old('subject') }}" required />
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ lang('Message', 'forms') }}</label>
                            <textarea type="text" name="message" class="form-control" rows="8" required>{{ old('message') }}</textarea>
                        </div>
                        <x-captcha />
                        <button class="btn btn-primary ldp-btn-gradient btn-md">
                            <i class="far fa-paper-plane me-2"></i>{{ lang('Send', 'pages') }}
                        </button>
                    </form>
                </div>
            </section>

            <!-- Return to Home Link -->
            <div class="text-center mt-5 pt-4">
                <a href="{{ route('home') }}" class="legal-link">
                    <i class="fa-solid fa-arrow-left me-2"></i>
                    Return to Home
                </a>
            </div>
        </div>
    </div>
    
    {!! ads_other_pages_bottom() !!}
@endsection
