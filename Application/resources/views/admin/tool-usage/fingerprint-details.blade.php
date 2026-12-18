@extends('admin.layouts.application')

@section('title', admin_lang('Fingerprint Details'))

@section('content')
<div class="container-fluid">
    <!-- Top Stats Row -->
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2">{{ admin_lang('Total Uses') }}</div>
                    <h2 class="mb-0">{{ $usageStats['total_uses'] }}</h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2">{{ admin_lang('Today') }}</div>
                    <h2 class="mb-0">{{ $usageStats['today_uses'] }}</h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2">{{ admin_lang('Tools Used') }}</div>
                    <h2 class="mb-0">{{ $usageStats['tools_used']->count() }}</h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card custom-card h-100">
                <div class="card-body text-center">
                    <div class="text-muted mb-2">{{ admin_lang('Recent IPs') }}</div>
                    <h2 class="mb-0">{{ $usageStats['recent_ips']->count() }}</h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Row -->
    <div class="row g-3 mb-3">
        <!-- Fingerprint Information -->
        <div class="col-lg-6">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('Fingerprint Information') }}</h5>
                </div>
                <div class="card-body">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <th width="35%">{{ admin_lang('Hash') }}:</th>
                            <td><code class="text-break">{{ $fingerprint->fingerprint_hash }}</code></td>
                        </tr>
                        <tr>
                            <th>{{ admin_lang('User') }}:</th>
                            <td>
                                @if($fingerprint->user)
                                    <a href="{{ route('admin.users.edit', $fingerprint->user->id) }}">
                                        {{ $fingerprint->user->name }}
                                    </a>
                                @else
                                    <span class="text-muted">{{ admin_lang('Guest') }}</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>{{ admin_lang('Current IP') }}:</th>
                            <td>{{ $fingerprint->ip_address }}</td>
                        </tr>
                        <tr>
                            <th>{{ admin_lang('First Seen') }}:</th>
                            <td>{{ $fingerprint->first_seen_at->format('M d, Y H:i:s') }}</td>
                        </tr>
                        <tr>
                            <th>{{ admin_lang('Last Seen') }}:</th>
                            <td>{{ $fingerprint->last_seen_at->format('M d, Y H:i:s') }} <small class="text-muted">({{ $fingerprint->last_seen_at->diffForHumans() }})</small></td>
                        </tr>
                        <tr>
                            <th>{{ admin_lang('Status') }}:</th>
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
                        </tr>
                        @if($fingerprint->is_blocked && $fingerprint->block_reason)
                        <tr>
                            <th>{{ admin_lang('Block Reason') }}:</th>
                            <td><span class="text-danger">{{ $fingerprint->block_reason }}</span></td>
                        </tr>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        <!-- Usage Details -->
        <div class="col-lg-6">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('Usage Details') }}</h5>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h6 class="text-muted mb-3">{{ admin_lang('Tools Used') }}</h6>
                        <div class="d-flex flex-wrap gap-2">
                            @forelse($usageStats['tools_used'] as $tool)
                                <span class="badge bg-primary">{{ $tool }}</span>
                            @empty
                                <span class="text-muted">{{ admin_lang('No tools used yet') }}</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="mb-4">
                        <h6 class="text-muted mb-3">{{ admin_lang('Recent IP Addresses (Last 7 Days)') }}</h6>
                        <div class="d-flex flex-wrap gap-2">
                            @forelse($usageStats['recent_ips'] as $ip)
                                <span class="badge bg-secondary">{{ $ip }}</span>
                            @empty
                                <span class="text-muted">{{ admin_lang('No recent activity') }}</span>
                            @endforelse
                        </div>
                        @if($usageStats['recent_ips']->count() > 3)
                            <div class="alert alert-warning mt-3 mb-0">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                {{ admin_lang('Multiple IP addresses detected - possible VPN usage') }}
                            </div>
                        @endif
                    </div>

                    <div>
                        <h6 class="text-muted mb-3">{{ admin_lang('User Agent') }}</h6>
                        <small class="text-muted">{{ $fingerprint->user_agent }}</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Action Button -->
    <div class="row g-3 mb-3">
        <div class="col-12">
            @if($fingerprint->is_blocked)
                <form method="POST" action="{{ route('admin.tool-usage.unblock-fingerprint', $fingerprint->id) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check me-2"></i>{{ admin_lang('Unblock Fingerprint') }}
                    </button>
                </form>
            @else
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#blockModal">
                    <i class="fas fa-ban me-2"></i>{{ admin_lang('Block Fingerprint') }}
                </button>
            @endif
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0">{{ admin_lang('Recent Activity') }}</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Tool') }}</th>
                            <th>{{ admin_lang('Action') }}</th>
                            <th>{{ admin_lang('IP Address') }}</th>
                            <th>{{ admin_lang('Subscribed') }}</th>
                            <th>{{ admin_lang('Date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentActivity as $log)
                        <tr>
                            <td>{{ $log->tool_name }}</td>
                            <td>{{ $log->action }}</td>
                            <td>{{ $log->ip_address }}</td>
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
                            <td colspan="5" class="text-center text-muted py-4">
                                {{ admin_lang('No activity recorded') }}
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Block Modal -->
<div class="modal fade" id="blockModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.tool-usage.block-fingerprint', $fingerprint->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ admin_lang('Block Fingerprint') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">{{ admin_lang('Reason for blocking') }}</label>
                        <textarea name="reason" class="form-control" rows="3" required 
                                  placeholder="{{ admin_lang('Enter the reason for blocking this fingerprint...') }}"></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        {{ admin_lang('This will prevent all future access from this browser fingerprint.') }}
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        {{ admin_lang('Cancel') }}
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-ban me-2"></i>{{ admin_lang('Block Fingerprint') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
