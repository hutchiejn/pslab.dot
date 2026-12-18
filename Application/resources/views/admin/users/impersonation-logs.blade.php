@extends('admin.layouts.grid')
@section('section', admin_lang('Users'))
@section('title', admin_lang('Impersonation Logs'))
@section('back', route('admin.users.index'))
@section('content')
    <div class="card custom-card">
        <div class="card-body">
            @if ($logs->count() > 0)
                <div class="table-responsive">
                    <table class="vironeer-normal-table table w-100">
                        <thead>
                            <tr>
                                <th class="tb-w-3x">#</th>
                                <th>{{ admin_lang('Admin') }}</th>
                                <th>{{ admin_lang('User') }}</th>
                                <th>{{ admin_lang('IP Address') }}</th>
                                <th>{{ admin_lang('Started At') }}</th>
                                <th>{{ admin_lang('Ended At') }}</th>
                                <th>{{ admin_lang('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr>
                                    <td>{{ $log->id }}</td>
                                    <td>
                                        @if ($log->admin)
                                            {{ $log->admin->name }}
                                            <p class="text-muted mb-0">{{ $log->admin->email }}</p>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($log->user)
                                            <a class="text-reset" href="{{ route('admin.users.edit', $log->user->id) }}">
                                                {{ $log->user->name }}
                                            </a>
                                            <p class="text-muted mb-0">{{ $log->user->email }}</p>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>{{ $log->ip_address ?: '-' }}</td>
                                    <td>{{ $log->started_at ? dateFormat($log->started_at) : '-' }}</td>
                                    <td>{{ $log->ended_at ? dateFormat($log->ended_at) : '-' }}</td>
                                    <td>
                                        @if ($log->ended_at)
                                            <span class="badge bg-success">{{ admin_lang('Ended') }}</span>
                                        @else
                                            <span class="badge bg-warning">{{ admin_lang('Active') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                @include('admin.includes.empty')
            @endif
        </div>
    </div>
    {{ $logs->links() }}
@endsection
