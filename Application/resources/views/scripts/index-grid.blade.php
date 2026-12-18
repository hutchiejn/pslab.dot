@extends('layouts.front')

@section('title', 'Scripts')

@section('content')
<div class="container-fluid py-5" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 300px;">
    <div class="container">
        <div class="row">
            <div class="col-12 text-center text-white">
                <h1 class="display-4 fw-bold mb-3">Trading Scripts Library</h1>
                <p class="lead mb-4">Discover powerful indicators and strategies for your trading</p>
            </div>
        </div>
    </div>
</div>

<div class="container" style="margin-top: -80px;">
    <!-- Filters Card -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg">
                <div class="card-body p-4">
                    <form method="GET" action="{{ route('scripts.index') }}" class="row g-3 align-items-end">
                        <!-- Search -->
                        <div class="col-md-5">
                            <label class="form-label fw-bold">Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="Search by name or description..." value="{{ request('search') }}">
                            </div>
                        </div>
                        
                        <!-- Category Filter -->
                        <div class="col-md-3">
                            <label class="form-label fw-bold">Category</label>
                            <select name="category" class="form-select">
                                <option value="">All Categories</option>
                                @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        
                        <!-- Type Filter -->
                        <div class="col-md-2">
                            <label class="form-label fw-bold">Type</label>
                            <select name="type" class="form-select">
                                <option value="">All Types</option>
                                @foreach(\App\Models\Script::getTypes() as $key => $label)
                                <option value="{{ $key }}" {{ request('type') == $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        
                        <!-- Submit -->
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary ldp-btn-gradient w-100">
                                <i class="fas fa-filter me-1"></i>Apply
                            </button>
                        </div>
                    </form>
                    
                    <!-- Quick Filters -->
                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <a href="{{ route('scripts.index', ['free' => 1]) }}" 
                           class="btn btn-sm ldp-btn-gradient {{ request('free') ? 'btn-primary' : 'btn-outline-primary' }}">
                            <i class="fas fa-gift me-1"></i>Free Scripts
                        </a>
                        <a href="{{ route('scripts.index', ['paid' => 1]) }}" 
                           class="btn btn-sm ldp-btn-gradient {{ request('paid') ? 'btn-success' : 'btn-outline-success' }}">
                            <i class="fas fa-star me-1"></i>Premium Scripts
                        </a>
                        <a href="{{ route('scripts.index', ['type' => 'indicator']) }}" 
                           class="btn btn-sm ldp-btn-gradient {{ request('type') == 'indicator' ? 'btn-info' : 'btn-outline-info' }}">
                            <i class="fas fa-chart-bar me-1"></i>Indicators
                        </a>
                        <a href="{{ route('scripts.index', ['type' => 'strategy']) }}" 
                           class="btn btn-sm ldp-btn-gradient {{ request('type') == 'strategy' ? 'btn-warning' : 'btn-outline-warning' }}">
                            <i class="fas fa-chess me-1"></i>Strategies
                        </a>
                        @if(request()->hasAny(['search', 'category', 'type', 'free', 'paid']))
                        <a href="{{ route('scripts.index') }}" class="btn btn-sm btn-outline-secondary ldp-btn-gradient ms-auto">
                            <i class="fas fa-times me-1"></i>Clear All
                        </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Results Count -->
    @if($scripts->total() > 0)
    <div class="row mb-3">
        <div class="col-12">
            <p class="text-muted">
                Showing <strong>{{ $scripts->firstItem() }}</strong> to <strong>{{ $scripts->lastItem() }}</strong> of <strong>{{ $scripts->total() }}</strong> scripts
            </p>
        </div>
    </div>
    @endif

    <!-- Scripts Grid -->
    @if($scripts->count() > 0)
    <div class="row g-4 mb-5">
        @foreach($scripts as $script)
        <div class="col-md-6 col-lg-4 col-xl-3">
            @include('scripts.partials.script-card-modern', ['script' => $script])
        </div>
        @endforeach
    </div>

    <!-- Pagination -->
    <div class="row">
        <div class="col-12 d-flex justify-content-center">
            {{ $scripts->links() }}
        </div>
    </div>
    @else
    <!-- No Results -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5">
                    <div class="mb-4">
                        <i class="fas fa-search fa-4x text-muted"></i>
                    </div>
                    <h3 class="mb-3">No Scripts Found</h3>
                    <p class="text-muted mb-4">We couldn't find any scripts matching your criteria.</p>
                    <a href="{{ route('scripts.index') }}" class="btn btn-primary ldp-btn-gradient">
                        <i class="fas fa-redo me-2"></i>View All Scripts
                    </a>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<!-- Stats Section -->
@if($scripts->total() > 0)
<div class="bg-light py-5 mt-5">
    <div class="container">
        <div class="row text-center">
            <div class="col-md-3 mb-4 mb-md-0">
                <div class="stat-card">
                    <i class="fas fa-code fa-3x text-primary mb-3"></i>
                    <h3 class="fw-bold">{{ $scripts->total() }}</h3>
                    <p class="text-muted mb-0">Total Scripts</p>
                </div>
            </div>
            <div class="col-md-3 mb-4 mb-md-0">
                <div class="stat-card">
                    <i class="fas fa-chart-line fa-3x text-success mb-3"></i>
                    <h3 class="fw-bold">{{ \App\Models\Script::where('type', 'indicator')->enabled()->count() }}</h3>
                    <p class="text-muted mb-0">Indicators</p>
                </div>
            </div>
            <div class="col-md-3 mb-4 mb-md-0">
                <div class="stat-card">
                    <i class="fas fa-chess fa-3x text-warning mb-3"></i>
                    <h3 class="fw-bold">{{ \App\Models\Script::where('type', 'strategy')->enabled()->count() }}</h3>
                    <p class="text-muted mb-0">Strategies</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <i class="fas fa-gift fa-3x text-info mb-3"></i>
                    <h3 class="fw-bold">{{ \App\Models\Script::free()->enabled()->count() }}</h3>
                    <p class="text-muted mb-0">Free Scripts</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@push('styles')
<style>
.stat-card {
    padding: 20px;
    transition: transform 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card h3 {
    font-size: 2.5rem;
    margin-bottom: 0.5rem;
}
</style>
@endpush
@endpush
