@extends('admin.layouts.application')

@section('title', admin_lang('Metered Tool Request Logs'))

@section('content')
<div class="container-fluid">
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0">{{ admin_lang('Filter Logs') }}</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.tool-usage.logs') }}">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">{{ admin_lang('Tool') }}</label>
                        <select name="tool" class="form-select">
                            <option value="">{{ admin_lang('All Tools') }}</option>
                            @foreach($toolOptions as $slug => $name)
                                <option value="{{ $slug }}" @selected(request('tool') === $slug)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ admin_lang('From Date') }}</label>
                        <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ admin_lang('To Date') }}</label>
                        <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ admin_lang('Subscription') }}</label>
                        <select name="subscription" class="form-select">
                            <option value="">{{ admin_lang('All') }}</option>
                            <option value="subscribed" {{ request('subscription') === 'subscribed' ? 'selected' : '' }}>
                                {{ admin_lang('Subscribed') }}
                            </option>
                            <option value="free" {{ request('subscription') === 'free' ? 'selected' : '' }}>
                                {{ admin_lang('Free') }}
                            </option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-filter me-2"></i>{{ admin_lang('Filter') }}
                        </button>
                        <a href="{{ route('admin.tool-usage.logs') }}" class="btn btn-secondary">
                            <i class="fas fa-redo me-2"></i>{{ admin_lang('Reset') }}
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ admin_lang('Tool Usage Logs') }}</h5>
            <span class="text-muted">
                {{ admin_lang('Showing') }} {{ $logs->firstItem() ?? 0 }} - {{ $logs->lastItem() ?? 0 }} 
                {{ admin_lang('of') }} {{ $logs->total() }} {{ admin_lang('records') }}
            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Tool') }}</th>
                            <th>{{ admin_lang('Action') }}</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('IP Address') }}</th>
                            <th>{{ admin_lang('Fingerprint') }}</th>
                            <th>{{ admin_lang('Subscribed') }}</th>
                            <th>{{ admin_lang('Date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                        <tr>
                            <td>{{ $log->tool_name }}</td>
                            <td>{{ $log->action }}</td>
                            <td>
                                @if($log->user)
                                    <a href="{{ route('admin.users.edit', $log->user->id) }}">
                                        {{ $log->user->name }}
                                    </a>
                                @else
                                    <span class="text-muted">{{ admin_lang('Guest') }}</span>
                                @endif
                            </td>
                            <td>
                                @if($log->ip_address)
                                    <a href="https://whatismyipaddress.com/ip/{{ $log->ip_address }}" 
                                       target="_blank" 
                                       rel="noopener noreferrer"
                                       class="text-primary">
                                        {{ $log->ip_address }}
                                    </a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($log->fingerprint_hash)
                                    <code class="text-muted">{{ substr($log->fingerprint_hash, 0, 8) }}...</code>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($log->is_subscribed)
                                    <span class="badge bg-success">{{ admin_lang('Yes') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ admin_lang('No') }}</span>
                                @endif
                            </td>
                            <td>{{ $log->created_at->format('M d, Y H:i:s') }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                {{ admin_lang('No logs found') }}
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($logs->hasPages())
            <div class="mt-3">
                {{ $logs->appends(request()->query())->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
