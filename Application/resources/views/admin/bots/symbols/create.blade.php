@extends('admin.layouts.application')

@section('title', admin_lang('Create new symbol'))

@section('content')
    <div class="mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ admin_lang('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.trading-bots.symbols.index') }}">{{ admin_lang('Symbols') }}</a></li>
                <li class="breadcrumb-item active">{{ admin_lang('Create new symbol') }}</li>
            </ol>
        </nav>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header border-bottom-0 pb-0">
                    <h5 class="card-title mb-0">{{ admin_lang('Create new symbol') }}</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('admin.trading-bots.symbols.store') }}" method="POST">
                        @csrf
                        
                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Exchange') }} <span class="text-danger">(Required)</span></label>
                            <select name="exchange_id" class="form-select @error('exchange_id') is-invalid @enderror" required>
                                <option value="">{{ admin_lang('Select exchange') }}</option>
                                @foreach($exchanges as $exchange)
                                    <option value="{{ $exchange->id }}" {{ old('exchange_id') == $exchange->id ? 'selected' : '' }}>
                                        {{ $exchange->displayLabel() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('exchange_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Name') }} <span class="text-danger">(Required)</span></label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="e.g. Bitcoin" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Symbol') }} <span class="text-danger">(Required)</span></label>
                            <input type="text" name="symbol" class="form-control @error('symbol') is-invalid @enderror" value="{{ old('symbol') }}" placeholder="e.g. BTCUSDT" required>
                            @error('symbol')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Quantity Decimal') }} <span class="text-danger">(Required)</span></label>
                            <input type="number" name="quantity_decimal" class="form-control @error('quantity_decimal') is-invalid @enderror" value="{{ old('quantity_decimal', 0) }}" min="0" required>
                            @error('quantity_decimal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Quantity Minimum') }} <span class="text-danger">(Required)</span></label>
                            <input type="number" step="any" name="quantity_min" class="form-control @error('quantity_min') is-invalid @enderror" value="{{ old('quantity_min', 0) }}" min="0" required>
                            @error('quantity_min')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Price Decimal') }} <span class="text-danger">(Required)</span></label>
                            <input type="number" name="price_decimal" class="form-control @error('price_decimal') is-invalid @enderror" value="{{ old('price_decimal', 0) }}" min="0" required>
                            @error('price_decimal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Logo Url') }} <span class="text-secondary">(Optional)</span></label>
                            <input type="url" name="logo_url" class="form-control @error('logo_url') is-invalid @enderror" value="{{ old('logo_url') }}" placeholder="https://example.com/logo.png">
                            <div class="form-text mt-2">
                                <i class="fa fa-info-circle me-1"></i> Example: <code>https://assets.coingecko.com/coins/images/1/standard/bitcoin.png</code>
                            </div>
                            @error('logo_url')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold">{{ admin_lang('Ranking') }} <span class="text-secondary">(Optional)</span></label>
                            <input type="number" name="ranking" class="form-control @error('ranking') is-invalid @enderror" value="{{ old('ranking') }}" min="1" placeholder="e.g. 1">
                            <div class="form-text mt-2">
                                <i class="fa fa-info-circle me-1"></i> {{ admin_lang('Lower rank appears first. Example: #1 before #2.') }}
                            </div>
                            @error('ranking')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_enabled" id="is_enabled" value="1" checked>
                                <label class="form-check-label fw-bold" for="is_enabled">{{ admin_lang('Enable this symbol (Ready for live)') }}</label>
                            </div>
                        </div>

                        <div class="mt-4 pt-2 border-top">
                            <button type="submit" class="btn btn-primary px-4 me-2">
                                {{ admin_lang('Save Symbol') }}
                            </button>
                            <a href="{{ route('admin.trading-bots.symbols.index') }}" class="btn btn-light px-4">
                                {{ admin_lang('Cancel') }}
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
