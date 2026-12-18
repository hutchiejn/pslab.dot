@extends('admin.layouts.application')

@section('title', admin_lang('Webhook Logs'))

@section('content')
    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.trading-bots.webhook-logs') }}" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">{{ admin_lang('Status') }}</label>
                    <select name="status" class="form-select">
                        <option value="">{{ admin_lang('All') }}</option>
                        @foreach (['pending', 'processing', 'success', 'failed', 'ignored'] as $status)
                            <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ admin_lang('Symbol') }}</label>
                    <input type="text" name="symbol" class="form-control" value="{{ request('symbol') }}" placeholder="BTCUSDT">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-primary me-2">{{ admin_lang('Filter') }}</button>
                    <a href="{{ route('admin.trading-bots.webhook-logs') }}" class="btn btn-secondary">{{ admin_lang('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Received') }}</th>
                            <th>{{ admin_lang('Bot') }}</th>
                            <th>{{ admin_lang('User') }}</th>
                            <th>{{ admin_lang('Symbol') }}</th>
                            <th>{{ admin_lang('Signal') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th>{{ admin_lang('Message') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($events as $event)
                            <tr>
                                <td>{{ $event->created_at->format('M d, Y H:i:s') }}</td>
                                <td>{{ optional($event->bot)->name }}</td>
                                <td>{{ optional(optional($event->bot)->user)->name }}</td>
                                <td>{{ $event->symbol }}</td>
                                <td>{{ $event->action ?: '-' }} / {{ $event->side ?: '-' }}</td>
                                <td><span class="badge bg-secondary">{{ ucfirst($event->status) }}</span></td>
                                <td class="text-muted small">{{ $event->status_message ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">{{ admin_lang('No records found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $events->appends(request()->query())->links() }}
        </div>
    </div>
@endsection
