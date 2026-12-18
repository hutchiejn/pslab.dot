@extends('admin.layouts.application')

@section('title', admin_lang('Edit Exchange'))

@section('content')
    <div class="card custom-card">
        <div class="card-header">
            <h6 class="card-title mb-0">{{ admin_lang('Edit Exchange') }}: {{ $exchange->name }}</h6>
            <p class="text-muted small mb-0 mt-1">
                {{ admin_lang('You can only edit the display name, logo, and visibility status.') }}
            </p>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.exchanges.update', $exchange) }}" method="POST">
                @csrf
                @method('POST')

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">{{ admin_lang('Name') }}</label>
                        <input type="text" name="name" value="{{ old('name', $exchange->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')
                            <span class="invalid-feedback">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ admin_lang('Logo URL') }}</label>
                        <input type="url" name="logo_url" value="{{ old('logo_url', $exchange->logo_url) }}" class="form-control @error('logo_url') is-invalid @enderror" placeholder="https://example.com/logo.png">
                        @error('logo_url')
                            <span class="invalid-feedback">{{ $message }}</span>
                        @enderror
                        @if ($exchange->logo_url)
                            <div class="mt-2">
                                <img src="{{ $exchange->logo_url }}" alt="{{ $exchange->name }}" style="max-width: 64px; max-height: 64px; object-fit: contain;">
                            </div>
                        @endif
                    </div>

                    <div class="col-md-12">
                        <div class="form-check">
                            <input type="checkbox" name="is_visible" id="is_visible" class="form-check-input" value="1" {{ old('is_visible', $exchange->is_visible) ? 'checked' : '' }}>
                            <label class="form-check-label" for="is_visible">
                                {{ admin_lang('Visible to Users') }}
                            </label>
                            <p class="text-muted small">{{ admin_lang('When enabled, this exchange will be shown to users when they create exchange accounts.') }}</p>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <button type="submit" class="btn btn-primary">{{ admin_lang('Save Changes') }}</button>
                        <a href="{{ route('admin.exchanges.index') }}" class="btn btn-secondary">{{ admin_lang('Cancel') }}</a>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
