@extends('admin.layouts.grid')
@section('title', admin_lang('Pricing plans'))
@section('link', route('admin.plans.create'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/vendor/admin/css/scripts-table.css') }}">
@endpush

@section('content')
    <div class="card custom-card custom-tabs mb-3">
        <div class="card-body">
            <ul class="nav nav-pills" role="tablist">
                @if (count($dailyPlans) > 0)
                    <li role="presentation">
                        <button class="nav-link active me-2" id="daily-tab" data-bs-toggle="tab" data-bs-target="#daily"
                            type="button" role="tab" aria-controls="daily"
                            aria-selected="true">{{ admin_lang('Daily plans') }}
                            ({{ count($dailyPlans) }})</button>
                    </li>
                @endif
                <li role="presentation">
                    <button class="nav-link {{ count($dailyPlans) > 0 ? '' : 'active' }} me-2" id="monthly-tab" data-bs-toggle="tab" data-bs-target="#monthly"
                        type="button" role="tab" aria-controls="monthly"
                        aria-selected="{{ count($dailyPlans) > 0 ? 'false' : 'true' }}">{{ admin_lang('Monthly plans') }}
                        ({{ count($monthlyPlans) }})</button>
                </li>
                <li role="presentation">
                    <button class="nav-link me-2" id="yearly-tab" data-bs-toggle="tab" data-bs-target="#yearly"
                        type="button" role="tab" aria-controls="yearly"
                        aria-selected="false">{{ admin_lang('Yearly plans') }}
                        ({{ count($yearlyPlans) }})</button>
                </li>
            </ul>
        </div>
    </div>
    <div class="card custom-card">
        <div class="tab-content">
            @if (count($dailyPlans) > 0)
                <div class="tab-pane fade show active" id="daily" role="tabpanel" aria-labelledby="daily-tab">
                    <table class="datatable50 table w-100">
                        <thead>
                            <tr>
                                <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                                <th class="tb-w-3x">{{ admin_lang('Name') }}</th>
                                <th class="tb-w-3x">{{ admin_lang('Price') }}</th>
                                <th class="tb-w-3x">{{ admin_lang('Interval') }}</th>
                                <th class="tb-w-4x">{{ admin_lang('Scripts') }}</th>
                                <th class="tb-w-3x">{{ admin_lang('Created date') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($dailyPlans as $plan)
                                <tr class="item">
                                    <td>{{ $plan->id }}</td>
                                    <td>
                                        <a href="{{ route('admin.plans.edit', $plan->id) }}" class="text-dark">
                                            {{ $plan->name }}
                                            {{ $plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : '' }}
                                            <span class="badge {{ $plan->is_visible ? 'bg-success' : 'bg-secondary' }}">{{ $plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden') }}</span>
                                        </a>
                                    </td>
                                    <td>
                                        <strong>
                                            @if ($plan->isFree())
                                                <span class="text-success">{{ admin_lang('Free') }}</span>
                                            @else
                                                <span class="text-dark">{{ priceSymbolCode($plan->price) }}</span>
                                            @endif
                                        </strong>
                                    </td>
                                    <td>{{ admin_lang('Daily') }}</td>
                                    <td>
                                        @php 
                                            $scripts = $plan->getScripts();
                                        @endphp
                                        @if($scripts && $scripts->count() > 0)
                                            <div class="position-relative d-inline-block">
                                                <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                        data-bs-toggle="popover" 
                                                        data-bs-trigger="hover focus"
                                                        data-bs-placement="top"
                                                        data-bs-html="true"
                                                        data-bs-content="<div class='plans-popover'>
                                                            @foreach($scripts as $script)
                                                                <div class='plan-item'>
                                                                    <span class='plan-name'>{{ $script->name }}</span>
                                                                    <span class='plan-price'>{{ $script->getTypeLabel() }}</span>
                                                                </div>
                                                            @endforeach
                                                        </div>">
                                                    <i class="fas fa-code me-1"></i> View Scripts ({{ $scripts->count() }})
                                                </button>
                                            </div>
                                        @else
                                            <span class="text-muted">{{ admin_lang('None') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ dateFormat($plan->created_at) }}</td>
                                    <td>
                                        <div class="text-end">
                                            <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                                aria-expanded="true">
                                                <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                                <li>
                                                    <a class="dropdown-item"
                                                        href="{{ route('admin.plans.edit', $plan->id) }}"><i
                                                            class="fa fa-edit me-2"></i>{{ admin_lang('Edit') }}</a>
                                                </li>
                                                <li>
                                                    <hr class="dropdown-divider" />
                                                </li>
                                                <li>
                                                    <form action="{{ route('admin.plans.destroy', $plan->id) }}"
                                                        method="POST">
                                                        @csrf @method('DELETE')
                                                        <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                                class="far fa-trash-alt me-2"></i>{{ admin_lang('Delete') }}</button>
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
            @endif
            <div class="tab-pane fade {{ count($dailyPlans) > 0 ? '' : 'show active' }}" id="monthly" role="tabpanel" aria-labelledby="monthly-tab">
                <table class="datatable50 table w-100">
                    <thead>
                        <tr>
                            <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Name') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Price') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Interval') }}</th>
                            <th class="tb-w-4x">{{ admin_lang('Scripts') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Created date') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($monthlyPlans as $plan)
                            <tr class="item">
                                <td>{{ $plan->id }}</td>
                                <td>
                                    <a href="{{ route('admin.plans.edit', $plan->id) }}" class="text-dark">
                                        {{ $plan->name }}
                                        {{ $plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : '' }}
                                        <span class="badge {{ $plan->is_visible ? 'bg-success' : 'bg-secondary' }}">{{ $plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden') }}</span>
                                    </a>
                                </td>
                                <td>
                                    <strong>
                                        @if ($plan->isFree())
                                            <span class="text-success">{{ admin_lang('Free') }}</span>
                                        @else
                                            <span class="text-dark">{{ priceSymbolCode($plan->price) }}</span>
                                        @endif
                                    </strong>
                                </td>
                                <td>{{ admin_lang('Monthly') }}</td>
                                <td>
                                    @php 
                                        $scripts = $plan->getScripts();
                                    @endphp
                                    @if($scripts && $scripts->count() > 0)
                                        <div class="position-relative d-inline-block">
                                            <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                    data-bs-toggle="popover" 
                                                    data-bs-trigger="hover focus"
                                                    data-bs-placement="top"
                                                    data-bs-html="true"
                                                    data-bs-content="<div class='plans-popover'>
                                                        @foreach($scripts as $script)
                                                            <div class='plan-item'>
                                                                <span class='plan-name'>{{ $script->name }}</span>
                                                                <span class='plan-price'>{{ $script->getTypeLabel() }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>">
                                                <i class="fas fa-code me-1"></i> View Scripts ({{ $scripts->count() }})
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-muted">{{ admin_lang('None') }}</span>
                                    @endif
                                </td>
                                <td>{{ dateFormat($plan->created_at) }}</td>
                                <td>
                                    <div class="text-end">
                                        <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                            aria-expanded="true">
                                            <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                            <li>
                                                <a class="dropdown-item"
                                                    href="{{ route('admin.plans.edit', $plan->id) }}"><i
                                                        class="fa fa-edit me-2"></i>{{ admin_lang('Edit') }}</a>
                                            </li>
                                            <li>
                                                <hr class="dropdown-divider" />
                                            </li>
                                            <li>
                                                <form action="{{ route('admin.plans.destroy', $plan->id) }}"
                                                    method="POST">
                                                    @csrf @method('DELETE')
                                                    <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                            class="far fa-trash-alt me-2"></i>{{ admin_lang('Delete') }}</button>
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
            <div class="tab-pane fade" id="yearly" role="tabpanel" aria-labelledby="yearly-tab">
                <table class="datatable50 table w-100">
                    <thead>
                        <tr>
                            <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Name') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Price') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Interval') }}</th>
                            <th class="tb-w-4x">{{ admin_lang('Scripts') }}</th>
                            <th class="tb-w-3x">{{ admin_lang('Created date') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($yearlyPlans as $plan)
                            <tr class="item">
                                <td>{{ $plan->id }}</td>
                                <td>
                                    <a href="{{ route('admin.plans.edit', $plan->id) }}" class="text-dark">
                                        {{ $plan->name }}
                                        {{ $plan->isFeatured() ? '(' . admin_lang('Featured') . ')' : '' }}
                                        <span class="badge {{ $plan->is_visible ? 'bg-success' : 'bg-secondary' }}">{{ $plan->is_visible ? admin_lang('Visible') : admin_lang('Hidden') }}</span>
                                    </a>
                                </td>
                                <td>
                                    <strong>
                                        @if ($plan->isFree())
                                            <span class="text-success">{{ admin_lang('Free') }}</span>
                                        @else
                                            <span class="text-dark">{{ priceSymbolCode($plan->price) }}</span>
                                        @endif
                                    </strong>
                                </td>
                                <td>{{ admin_lang('Yearly') }}</td>
                                <td>
                                    @php 
                                        $scripts = $plan->getScripts();
                                    @endphp
                                    @if($scripts && $scripts->count() > 0)
                                        <div class="position-relative d-inline-block">
                                            <button type="button" class="btn btn-sm btn-purple view-scripts-btn" 
                                                    data-bs-toggle="popover" 
                                                    data-bs-trigger="hover focus"
                                                    data-bs-placement="top"
                                                    data-bs-html="true"
                                                    data-bs-content="<div class='plans-popover'>
                                                        @foreach($scripts as $script)
                                                            <div class='plan-item'>
                                                                <span class='plan-name'>{{ $script->name }}</span>
                                                                <span class='plan-price'>{{ $script->getTypeLabel() }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>">
                                                <i class="fas fa-code me-1"></i> View Scripts ({{ $scripts->count() }})
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-muted">{{ admin_lang('None') }}</span>
                                    @endif
                                </td>
                                <td>{{ dateFormat($plan->created_at) }}</td>
                                <td>
                                    <div class="text-end">
                                        <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                            aria-expanded="true">
                                            <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                            <li>
                                                <a class="dropdown-item"
                                                    href="{{ route('admin.plans.edit', $plan->id) }}"><i
                                                        class="fa fa-edit me-2"></i>{{ admin_lang('Edit') }}</a>
                                            </li>
                                            <li>
                                                <hr class="dropdown-divider" />
                                            </li>
                                            <li>
                                                <form action="{{ route('admin.plans.destroy', $plan->id) }}"
                                                    method="POST">
                                                    @csrf @method('DELETE')
                                                    <button class="vironeer-able-to-delete dropdown-item text-danger"><i
                                                            class="far fa-trash-alt me-2"></i>{{ admin_lang('Delete') }}</button>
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
        </div>
    </div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        // Initialize popovers
        var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
        var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
            return new bootstrap.Popover(popoverTriggerEl, {
                container: 'body',
                customClass: 'plans-popover-wrapper'
            });
        });
    });
</script>
@endpush
