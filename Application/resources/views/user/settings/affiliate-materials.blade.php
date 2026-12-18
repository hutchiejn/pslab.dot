@extends('user.layouts.app')
@section('title', 'Affiliate')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/extra/css/affiliate-center.css') }}?v={{ filemtime(public_path('assets/extra/css/affiliate-center.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('assets/extra/js/affiliate-materials.js') }}?v={{ filemtime(public_path('assets/extra/js/affiliate-materials.js')) }}"></script>
@endpush
@section('content')
    <div class="settings affiliate-ui">
        <div class="row g-3">
            @include('user.includes.settings-sidebar')
            <div class="col-lg-8 col-xxl-9">
                @include('user.settings.partials.affiliate-tabs')
                <div class="card-v p-4 mb-4">
                    <h1 class="h4 mb-2">Marketing Materials</h1>
                    <p class="text-muted mb-4">Download approved assets to promote Tradeless. Keep the official artwork unchanged and include your affiliate disclosure.</p>
                    <form method="GET" action="{{ route('user.settings.affiliate.materials') }}" class="row g-3" data-material-search>
                        <div class="col-md-6">
                            <label for="material-search" class="form-label">Search materials</label>
                            <input type="search" id="material-search" name="q" maxlength="120" class="form-control" placeholder="Search by title" value="{{ request('q') }}">
                        </div>
                        <div class="col-md-4">
                            <label for="material-category" class="form-label">Category</label>
                            <select id="material-category" name="category" class="form-select">
                                <option value="">All Materials</option>
                                @foreach(\App\Models\AffiliateMaterial::CATEGORIES as $key => $label)
                                    <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Search</button></div>
                        <p class="text-muted mb-0" role="status" data-library-loading hidden>Loading materials…</p>
                    </form>
                    @if($errors->any())<div class="alert alert-danger mt-3 mb-0">{{ $errors->first() }}</div>@endif
                </div>
                <div class="affiliate-material-grid">
                    @forelse($materials as $material)
                        <article class="card-v p-0 affiliate-material-card">
                            <a class="affiliate-material-preview" href="{{ route('user.settings.affiliate.materials.preview', $material) }}" target="_blank" rel="noopener" aria-label="Preview {{ $material->title }} (opens in a new tab)">
                                @if($material->thumbnail_path || $material->format !== 'pdf')
                                    <img src="{{ route('user.settings.affiliate.materials.preview', $material) }}" alt="{{ $material->title }}" loading="lazy" data-material-image>
                                    <span class="affiliate-material-unavailable" hidden>Preview unavailable. Try downloading the original.</span>
                                @else
                                    <span class="affiliate-document"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span>Preview PDF</span></span>
                                @endif
                            </a>
                            <div class="p-4">
                                <span class="affiliate-kicker text-muted">{{ \App\Models\AffiliateMaterial::CATEGORIES[$material->category] }}</span>
                                <h2 class="h6 my-2">{{ $material->title }}</h2>
                                @if($material->description)<p class="text-muted small mb-3">{{ $material->description }}</p>@endif
                                <p class="text-muted small">{{ strtoupper($material->format) }} @if($material->width) · {{ $material->width }} × {{ $material->height }} px @endif · {{ number_format($material->size / 1024) }} KB</p>
                                <a class="btn btn-outline-primary w-100" href="{{ route('user.settings.affiliate.materials.download', $material) }}"><i class="fa-solid fa-download me-2" aria-hidden="true"></i>Download</a>
                            </div>
                        </article>
                    @empty
                        <div class="card-v p-5 text-center affiliate-empty">
                            <i class="fa-regular fa-folder-open mb-3" aria-hidden="true"></i>
                            <h2 class="h5">{{ request()->filled('q') || request()->filled('category') ? 'No matching materials' : 'Your resource library is on its way' }}</h2>
                            <p class="text-muted mb-3">{{ request()->filled('q') || request()->filled('category') ? 'Try another search or view all categories.' : 'Approved promotional assets will appear here when they are published. You can start sharing your referral link now.' }}</p>
                            <a href="{{ request()->filled('q') || request()->filled('category') ? route('user.settings.affiliate.materials') : route('user.settings.affiliate') }}">{{ request()->filled('q') || request()->filled('category') ? 'Clear filters' : 'Get your referral link' }}</a>
                        </div>
                    @endforelse
                </div>
                <div class="mt-4">{{ $materials->links() }}</div>
            </div>
        </div>
    </div>
@endsection
