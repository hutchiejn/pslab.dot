@extends('admin.layouts.application')

@section('title', admin_lang('Abuse Detection Report'))

@section('content')
<div class="container-fluid">
    @if($totalSuspicious > 0)
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>{{ admin_lang('Warning') }}:</strong>
        {{ admin_lang('Found') }} {{ $totalSuspicious }} {{ admin_lang('suspicious fingerprint(s) with potential abuse patterns.') }}
    </div>
    @else
    <div class="alert alert-success">
        <i class="fas fa-check-circle me-2"></i>
        {{ admin_lang('No suspicious activity detected at this time.') }}
    </div>
    @endif

    <div class="card custom-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ admin_lang('Suspicious Activity') }}</h5>
            <span class="text-muted">
                {{ admin_lang('Showing') }} {{ $suspiciousData->firstItem() ?? 0 }} - {{ $suspiciousData->lastItem() ?? 0 }} 
                {{ admin_lang('of') }} {{ $suspiciousData->total() }} {{ admin_lang('records') }}
            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Fingerprint') }}</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Last IP') }}</th>
                            <th>{{ admin_lang('Reason') }}</th>
                            <th>{{ admin_lang('Severity') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th>{{ admin_lang('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($suspiciousData as $item)
                        <tr>
                            <td>
                                <code class="text-muted">{{ substr($item['fingerprint']->fingerprint_hash, 0, 12) }}...</code>
                            </td>
                            <td>
                                @if($item['fingerprint']->user)
                                    <a href="{{ route('admin.users.edit', $item['fingerprint']->user->id) }}">
                                        {{ $item['fingerprint']->user->name }}
                                    </a>
                                @else
                                    <span class="text-muted">{{ admin_lang('Guest') }}</span>
                                @endif
                            </td>
                            <td>{{ $item['fingerprint']->ip_address }}</td>
                            <td>{{ $item['reason'] }}</td>
                            <td>
                                @if($item['severity'] === 'high')
                                    <span class="badge bg-danger">
                                        <i class="fas fa-exclamation-circle me-1"></i>{{ admin_lang('High') }}
                                    </span>
                                @elseif($item['severity'] === 'medium')
                                    <span class="badge bg-warning">
                                        <i class="fas fa-exclamation-triangle me-1"></i>{{ admin_lang('Medium') }}
                                    </span>
                                @else
                                    <span class="badge bg-info">
                                        <i class="fas fa-info-circle me-1"></i>{{ admin_lang('Low') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if($item['fingerprint']->is_blocked)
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
                                <a href="{{ route('admin.tool-usage.fingerprint-details', $item['fingerprint']->id) }}" 
                                   class="btn btn-sm btn-primary">
                                    <i class="fas fa-eye me-1"></i>{{ admin_lang('View') }}
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="fas fa-shield-alt fa-3x mb-3 d-block"></i>
                                {{ admin_lang('No suspicious activity detected') }}
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($suspiciousData->hasPages())
            <div class="mt-3">
                {{ $suspiciousData->links() }}
            </div>
            @endif
        </div>
    </div>

    <!-- Detection Criteria -->
    <div class="card custom-card mt-3">
        <div class="card-header">
            <h5 class="card-title mb-0">{{ admin_lang('Detection Criteria') }}</h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-3">{{ admin_lang('The system automatically detects the following abuse patterns:') }}</p>
            
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-danger">
                            <i class="fas fa-tachometer-alt me-2"></i>{{ admin_lang('High Usage') }}
                        </h6>
                        <p class="text-muted mb-0 small">
                            {{ admin_lang('More than 30 requests in one hour from the same fingerprint') }}
                        </p>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-warning">
                            <i class="fas fa-network-wired me-2"></i>{{ admin_lang('VPN Hopping') }}
                        </h6>
                        <p class="text-muted mb-0 small">
                            {{ admin_lang('More than 3 different IP addresses in one hour') }}
                        </p>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100">
                        <h6 class="text-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>{{ admin_lang('Systematic Abuse') }}
                        </h6>
                        <p class="text-muted mb-0 small">
                            {{ admin_lang('Hitting usage limits on 2 or more different tools in one day') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
