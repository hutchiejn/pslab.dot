@extends('admin.layouts.grid')
@section('title', admin_lang('Contact Messages'))
@section('content')
    <div class="card custom-card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Name') }}</th>
                    <th class="tb-w-4x">{{ admin_lang('Email') }}</th>
                    <th class="tb-w-5x">{{ admin_lang('Subject') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Registered') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Subscribed') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Status') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Date') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($contacts as $contact)
                    <tr class="{{ !$contact->is_read ? 'table-active' : '' }}">
                        <td>{{ $contact->id }}</td>
                        <td>
                            @if (!$contact->is_read)
                                <strong>{{ $contact->name }}</strong>
                            @else
                                {{ $contact->name }}
                            @endif
                        </td>
                        <td>{{ $contact->email }}</td>
                        <td>
                            @if (!$contact->is_read)
                                <strong>{{ $contact->subject }}</strong>
                            @else
                                {{ $contact->subject }}
                            @endif
                        </td>
                        <td>
                            @if ($contact->is_registered_user)
                                <span class="badge bg-success">{{ admin_lang('Yes') }}</span>
                            @else
                                <span class="badge bg-secondary">{{ admin_lang('No') }}</span>
                            @endif
                        </td>
                        <td>
                            @if ($contact->is_subscribed_user)
                                <span class="badge bg-success">{{ admin_lang('Yes') }}</span>
                            @else
                                <span class="badge bg-secondary">{{ admin_lang('No') }}</span>
                            @endif
                        </td>
                        <td>
                            @if ($contact->is_replied)
                                <span class="badge bg-success">{{ admin_lang('Replied') }}</span>
                            @elseif ($contact->is_read)
                                <span class="badge bg-info">{{ admin_lang('Read') }}</span>
                            @else
                                <span class="badge bg-warning">{{ admin_lang('Unread') }}</span>
                            @endif
                        </td>
                        <td>{{ dateFormat($contact->created_at) }}</td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item" href="{{ route('admin.contacts.show', $contact->id) }}">
                                            <i class="fa fa-eye me-2"></i>{{ admin_lang('View') }}
                                        </a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="{{ route('admin.contacts.destroy', $contact->id) }}" method="POST">
                                            @csrf @method('DELETE')
                                            <button class="vironeer-able-to-delete dropdown-item text-danger">
                                                <i class="far fa-trash-alt me-2"></i>{{ admin_lang('Delete') }}
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
