@extends('admin.layouts.application')

@section('title', admin_lang('Browser Fingerprints'))

@section('content')
<div class="container-fluid">
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0">{{ admin_lang('Filter Fingerprints') }}</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.tool-usage.fingerprints') }}">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">{{ admin_lang('Status') }}</label>
                        <select name="status" class="form-select">
                            <option value="">{{ admin_lang('All') }}</option>
                            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>
                                {{ admin_lang('Active') }}
                            </option>
                            <option value="blocked" {{ request('status') === 'blocked' ? 'selected' : '' }}>
                                {{ admin_lang('Blocked') }}
                            </option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-filter me-2"></i>{{ admin_lang('Filter') }}
                        </button>
                        <a href="{{ route('admin.tool-usage.fingerprints') }}" class="btn btn-secondary">
                            <i class="fas fa-redo me-2"></i>{{ admin_lang('Reset') }}
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ admin_lang('Browser Fingerprints') }}</h5>
            <span class="text-muted">
                {{ admin_lang('Showing') }} {{ $fingerprints->firstItem() ?? 0 }} - {{ $fingerprints->lastItem() ?? 0 }} 
                {{ admin_lang('of') }} {{ $fingerprints->total() }} {{ admin_lang('records') }}
            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Fingerprint Hash') }}</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Last IP') }}</th>
                            <th>{{ admin_lang('First Seen') }}</th>
                            <th>{{ admin_lang('Last Seen') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th>{{ admin_lang('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($fingerprints as $fingerprint)
                        <tr>
                            <td>
                                <code class="text-muted">{{ substr($fingerprint->fingerprint_hash, 0, 12) }}...</code>
                            </td>
                            <td>
                                @if($fingerprint->user)
                                    <a href="{{ route('admin.users.edit', $fingerprint->user->id) }}">
                                        {{ $fingerprint->user->name }}
                                    </a>
                                @else
                                    <span class="text-muted">{{ admin_lang('Guest') }}</span>
                                @endif
                            </td>
                            <td>{{ $fingerprint->ip_address }}</td>
                            <td>{{ $fingerprint->first_seen_at->format('M d, Y H:i') }}</td>
                            <td>{{ $fingerprint->last_seen_at->diffForHumans() }}</td>
                            <td>
                                @if($fingerprint->is_blocked)
                                    <span class="badge bg-danger">
                                        <i class="fas fa-ban me-1"></i>{{ admin_lang('Blocked') }}
                                    </span>
                                @else
                                    <span class="badge bg-success">
                                        <i class="fas fa-check me-1"></i>{{ admin_lang('Active') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('admin.tool-usage.fingerprint-details', $fingerprint->id) }}" 
                                   class="btn btn-sm btn-primary">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                {{ admin_lang('No fingerprints found') }}
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($fingerprints->hasPages())
            <div class="mt-3">
                {{ $fingerprints->appends(request()->query())->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
