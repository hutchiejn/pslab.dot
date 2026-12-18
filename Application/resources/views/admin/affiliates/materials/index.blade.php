@extends('admin.layouts.grid')
@section('title', 'Affiliate Marketing Materials')
@section('link', route('admin.affiliates.materials.create'))
@section('content')
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    <div class="card custom-card">
        <div class="card-header d-flex flex-wrap justify-content-between gap-3"><span>Marketing Materials</span><a href="{{ route('admin.affiliates.materials.create') }}">Upload creative</a></div>
        <div class="card-body"><p class="text-secondary mb-0">Publish approved artwork for signed-in affiliates. Originals and previews are stored privately. PNG, JPG, WEBP and PDF, up to 20 MB.</p></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Creative</th><th>Category</th><th>File</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse($materials as $material)
                        <tr>
                            <td><div class="d-flex gap-3 align-items-center">
                                @if($material->thumbnail_path || $material->format !== 'pdf')<img src="{{ route('admin.affiliates.materials.preview', $material) }}" alt="" width="72" height="54" style="object-fit:contain" loading="lazy">@else<i class="fa-regular fa-file-pdf fa-2x" aria-hidden="true"></i>@endif
                                <div><strong>{{ $material->title }}</strong><small class="d-block text-muted">Updated {{ dateFormat($material->updated_at) }}</small></div>
                            </div></td>
                            <td>{{ \App\Models\AffiliateMaterial::CATEGORIES[$material->category] }}</td>
                            <td>{{ strtoupper($material->format) }}<small class="d-block text-muted">@if($material->width){{ $material->width }} × {{ $material->height }} px · @endif{{ number_format($material->size / 1024) }} KB</small></td>
                            <td><span class="badge {{ $material->is_published ? 'bg-success' : 'bg-secondary' }}">{{ $material->is_published ? 'Published' : 'Unpublished' }}</span></td>
                            <td><div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('admin.affiliates.materials.preview', $material) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">Preview</a>
                                <a href="{{ route('admin.affiliates.materials.edit', $material) }}" class="btn btn-sm btn-primary">Edit</a>
                                <form method="POST" action="{{ route('admin.affiliates.materials.destroy', $material) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger vironeer-able-to-delete">Delete</button></form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-5"><i class="fa-regular fa-folder-open fa-2x mb-3" aria-hidden="true"></i><h2 class="h5">No marketing materials yet</h2><p class="text-muted">Upload your first approved creative. Save it unpublished until it is ready.</p><a class="btn btn-primary" href="{{ route('admin.affiliates.materials.create') }}">Upload creative</a></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $materials->links() }}</div>
    </div>
@endsection
