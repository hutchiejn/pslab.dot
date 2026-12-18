@extends('admin.layouts.form')
@section('title', $material->exists ? 'Edit Marketing Material' : 'Upload Marketing Material')
@section('back', route('admin.affiliates.materials.index'))
@section('container', 'container-max-lg')
@section('content')
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please review the upload.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form id="vironeer-submited-form" method="POST" enctype="multipart/form-data" action="{{ $material->exists ? route('admin.affiliates.materials.update', $material) : route('admin.affiliates.materials.store') }}">
        @csrf @if($material->exists) @method('PUT') @endif
        <div class="card custom-card mb-3"><div class="card-body p-4">
            <h2 class="h5 mb-4">Creative information</h2>
            <div class="mb-3"><label for="material-title" class="form-label">Title <span class="text-danger">*</span></label><input id="material-title" name="title" class="form-control form-control-lg @error('title') is-invalid @enderror" required maxlength="160" value="{{ old('title', $material->title) }}"></div>
            <div class="mb-3"><label for="material-description" class="form-label">Description</label><textarea id="material-description" name="description" rows="3" maxlength="2000" class="form-control">{{ old('description', $material->description) }}</textarea></div>
            <div class="row g-3"><div class="col-md-6"><label for="material-category" class="form-label">Category <span class="text-danger">*</span></label><select id="material-category" name="category" class="form-select" required><option value="">Choose a category</option>@foreach(\App\Models\AffiliateMaterial::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(old('category', $material->category) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="material-visibility" class="form-label">Visibility</label><select id="material-visibility" name="is_published" class="form-select"><option value="0" @selected(!old('is_published', $material->is_published))>Unpublished</option><option value="1" @selected(old('is_published', $material->is_published))>Published to affiliates</option></select></div></div>
        </div></div>
        <div class="card custom-card"><div class="card-body p-4">
            <h2 class="h5 mb-3">Files</h2>
            <div class="mb-4"><label for="material-file" class="form-label">{{ $material->exists ? 'Replace creative (optional)' : 'Creative file *' }}</label><input id="material-file" type="file" name="creative" accept=".png,.jpg,.jpeg,.webp,.pdf" class="form-control @error('creative') is-invalid @enderror" @required(!$material->exists) aria-describedby="creative-help"><small id="creative-help" class="text-muted">PNG, JPG, WEBP or PDF. Maximum 20 MB. File format, size and image dimensions are recorded automatically.</small></div>
            <div class="mb-3"><label for="material-thumbnail" class="form-label">Thumbnail (optional)</label><input id="material-thumbnail" type="file" name="thumbnail" accept=".png,.jpg,.jpeg,.webp" class="form-control" aria-describedby="thumbnail-help"><small id="thumbnail-help" class="text-muted">PNG, JPG or WEBP, up to 2 MB and 6000 × 6000 px. Without a thumbnail, images preview themselves and PDFs use a document icon.</small></div>
            @if($material->exists)<p class="mb-0"><a href="{{ route('admin.affiliates.materials.preview', $material) }}" target="_blank" rel="noopener">Preview current creative</a> · {{ strtoupper($material->format) }}</p>@endif
        </div></div>
    </form>
@endsection
