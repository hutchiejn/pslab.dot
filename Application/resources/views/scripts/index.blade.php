@extends('layouts.front')
@section('title', lang('Scripts'))

@section('content')
{{-- Header Section --}}
<header class="header">
    <div class="wrapper">
        <div class="container">
            <div class="wrapper-content">
                <div class="wrapper-container">
                    <div class="text-center">
                        <h1 class="title mb-3">{{ lang('Trading Scripts') }}</h1>
                        <p class="mb-0 text-muted">
                            {{ lang('Browse our collection of trading indicators and strategies') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

{{-- Filters Section --}}
<div class="section pt-4 pb-0">
    <div class="container">
        <div class="card-v border p-4 mb-4">
            <form method="GET" action="{{ route('scripts.index') }}">
                <div class="row g-3 align-items-end">
                    {{-- Search --}}
                    <div class="col-md-3">
                        <label class="text-dark form-label">{{ lang('Search') }}</label>
                        <input type="text" name="search" class="form-control" placeholder="{{ lang('Search scripts...') }}" value="{{ request('search') }}">
                    </div>
                    
                    {{-- Market Filter --}}
                    <div class="col-md-3">
                        <label class="text-dark form-label">{{ lang('Market') }}</label>
                        <select name="market" class="form-select">
                            <option value="">{{ lang('All Markets') }}</option>
                            @foreach($markets as $market)
                            <option value="{{ $market->id }}" {{ request('market') == $market->id ? 'selected' : '' }}>
                                {{ $market->name }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    
                    {{-- Category Filter --}}
                    <div class="col-md-2">
                        <label class="text-dark form-label">{{ lang('Category') }}</label>
                        <select name="category" class="form-select">
                            <option value="">{{ lang('All Categories') }}</option>
                            @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>
                                {{ $category->name }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    
                    {{-- Type Filter --}}
                    <div class="col-md-2">
                        <label class="text-dark form-label">{{ lang('Type') }}</label>
                        <select name="type" class="form-select">
                            <option value="">{{ lang('All Types') }}</option>
                            @foreach(\App\Models\Script::getTypes() as $key => $label)
                            <option value="{{ $key }}" {{ request('type') == $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    
                    {{-- Submit --}}
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary ldp-btn-gradient w-100">
                            <i class="fas fa-search me-1"></i>{{ lang('Filter') }}
                        </button>
                    </div>
                </div>
                
                {{-- Quick Filters --}}
                <div class="mt-3 d-flex flex-wrap gap-2">
                    <a href="{{ route('scripts.index', ['free' => 1]) }}" 
                       class="btn btn-sm ldp-btn-gradient {{ request('free') ? 'btn-primary' : 'btn-outline-primary' }}">
                        <i class="fas fa-gift me-1"></i>{{ lang('Free Scripts') }}
                    </a>
                    <a href="{{ route('scripts.index', ['paid' => 1]) }}" 
                       class="btn btn-sm ldp-btn-gradient {{ request('paid') ? 'btn-success' : 'btn-outline-success' }}">
                        <i class="fas fa-star me-1"></i>{{ lang('Paid Scripts') }}
                    </a>
                    @if(request()->hasAny(['search', 'category', 'type', 'free', 'paid']))
                    <a href="{{ route('scripts.index') }}" class="btn btn-sm btn-outline-secondary ldp-btn-gradient ms-auto">
                        <i class="fas fa-times me-1"></i>{{ lang('Clear Filters') }}
                    </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Scripts Grid --}}
<div class="section pt-0">
    <div class="container">
        <div class="section-inner">
            @if($scripts->count() > 0)
            <div class="section-body">
                <div class="scripts-grid" id="strategyGrid">
                    @foreach($scripts as $script)
                        @include('scripts.partials.script-card', ['script' => $script])
                    @endforeach
                </div>
                
                {{-- Pagination --}}
                @if($scripts->hasPages())
                <div class="d-flex justify-content-center mt-5">
                    {{ $scripts->links() }}
                </div>
                @endif
            </div>
            @else
            {{-- No Results --}}
            <div class="section-body">
                <div class="card-v border p-5 text-center">
                    <i class="fas fa-search fa-3x text-muted mb-3"></i>
                    <h4>{{ lang('No scripts found') }}</h4>
                    <p class="text-muted">{{ lang('Try adjusting your filters or search terms') }}</p>
                    <a href="{{ route('scripts.index') }}" class="btn btn-primary ldp-btn-gradient mt-3">{{ lang('View All Scripts') }}</a>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

{{-- Strategy Detail Modal --}}
@include('landing.components.modal', ['strategy' => (object)[]])

@endsection

@push('scripts')
{{-- App bundle already includes landing.js --}}
@endpush
