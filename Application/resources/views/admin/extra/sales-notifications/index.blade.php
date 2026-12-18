@extends('admin.layouts.grid')
@section('title', admin_lang('Customer Management'))
@section('link', route('admin.settings.sales-notifications.create'))
@section('content')
    <div class="card ratings custom-card">
        <table id="datatable" class="table w-100">
            <thead>
                <tr>
                    <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('First name') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Last name') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Country') }}</th>
                    <th class="tb-w-5x">{{ admin_lang('Subscribed pricing') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Subscribed price') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Updated') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($customers as $customer)
                    @php
                        $countryCode = strtoupper((string) $customer->country_code);
                    @endphp
                    <tr>
                        <td>{{ $customer->id }}</td>
                        <td>{{ $customer->first_name }}</td>
                        <td>{{ $customer->last_name }}</td>
                        <td>{{ $countryNames->get($countryCode, $countryCode) }}</td>
                        <td>{{ $customer->plan?->name ?: $customer->subscribed_plan }}</td>
                        <td>${{ number_format((float) ($customer->plan?->price ?? $customer->subscribed_price), 2) }}</td>
                        <td>{{ dateFormat($customer->updated_at) }}</td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    <li>
                                        <a class="dropdown-item"
                                            href="{{ route('admin.settings.sales-notifications.edit', $customer->id) }}">
                                            <i class="fa fa-edit me-2"></i>{{ admin_lang('Edit') }}
                                        </a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="{{ route('admin.settings.sales-notifications.destroy', $customer->id) }}"
                                            method="POST">
                                            @csrf
                                            @method('DELETE')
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
