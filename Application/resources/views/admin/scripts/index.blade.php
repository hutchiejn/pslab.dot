@extends('admin.layouts.grid')
@section('title', admin_lang('Scripts'))
@section('link', route('admin.scripts.create'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/vendor/admin/css/scripts-table.css') }}">
@endpush

@section('content')

    <div class="card">
        <table class="datatable50 table w-100" id="scripts-table">
            <thead>
                <tr>
                    <th class="tb-w-2x">{{ admin_lang('#') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Name') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Type') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Status') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Paid') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Instrument') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Timeframe') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Category') }}</th>
                    <th class="tb-w-4x">{{ admin_lang('Plans') }}</th>
                    <th class="tb-w-2x">{{ admin_lang('Views') }}</th>
                    <th class="tb-w-3x">{{ admin_lang('Date') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($scripts as $script)
                    <tr class="item">
                        <td>{{ $script->id }}</td>
                        <td>
                            <strong>{{ $script->name }}</strong>
                        </td>
                        <td>
                            <span class="badge {{ $script->getTypeBadgeClass() }}">{{ $script->getTypeLabel() }}</span>
                        </td>
                        <td>
                            @if ($script->isEnabled())
                                <i class="fas fa-check-circle text-success"></i>
                            @else
                                <i class="fas fa-times-circle text-danger"></i>
                            @endif
                        </td>
                        <td>
                            @if ($script->isPaid())
                                <i class="fas fa-check-circle text-success"></i>
                            @else
                                <i class="fas fa-times-circle text-secondary"></i>
                            @endif
                        </td>
                        <td>
                            @php 
                                $instruments = array_filter(array_map('trim', explode(',', $script->instrument)));
                            @endphp
                            @if(count($instruments) > 1)
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-data-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='data-popover'>
                                                @foreach($instruments as $instrument)
                                                    <div class='data-item'>{{ $instrument }}</div>
                                                @endforeach
                                            </div>">
                                        <i class="fas fa-chart-line me-1"></i> View ({{ count($instruments) }})
                                    </button>
                                </div>
                            @else
                                <span class="text-muted">{{ $script->instrument }}</span>
                            @endif
                        </td>
                        <td>
                            @php 
                                $timeframes = array_filter(array_map('trim', explode(',', $script->timeframe ?? '')));
                            @endphp
                            @if(count($timeframes) > 1)
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-data-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='data-popover'>
                                                @foreach($timeframes as $timeframe)
                                                    <div class='data-item'>{{ $timeframe }}</div>
                                                @endforeach
                                            </div>">
                                        <i class="fas fa-clock me-1"></i> View ({{ count($timeframes) }})
                                    </button>
                                </div>
                            @elseif($script->timeframe)
                                <span class="text-muted">{{ $script->timeframe }}</span>
                            @else
                                <span class="text-muted">None</span>
                            @endif
                        </td>
                        <td>{{ $script->category->name }}</td>
                        <td>
                            @php 
                                $plans = $script->getAllIncludedPlans();
                            @endphp
                            @if($plans->count() > 0)
                                <div class="position-relative d-inline-block">
                                    <button type="button" class="btn btn-sm btn-purple view-plans-btn" 
                                            data-bs-toggle="popover" 
                                            data-bs-trigger="hover focus"
                                            data-bs-placement="top"
                                            data-bs-html="true"
                                            data-bs-content="<div class='plans-popover'>
                                                @foreach($plans as $plan)
                                                    <div class='plan-item'>
                                                        <span class='plan-name'>{{ $plan->name }}</span>
                                                        @if($plan->price > 0)
                                                            <span class='plan-price'>({{ priceSymbol($plan->price) }}/{{ strtolower(formatInterval($plan->interval)) }})</span>
                                                        @else
                                                            <span class='plan-price'>(Free)</span>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>">
                                        <i class="fas fa-crown me-1"></i> View Plans ({{ $plans->count() }})
                                    </button>
                                </div>
                            @else
                                <span class="text-muted">{{ admin_lang('None') }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge" style="background-color: #2563EB;" data-bs-toggle="tooltip" data-bs-placement="top" title="Unique views by IP per day">
                                <i class="fas fa-eye me-1"></i>{{ number_format($script->views_count ?? 0) }}
                            </span>
                        </td>
                        <td>{{ dateFormat($script->created_at) }}</td>
                        <td>
                            <div class="text-end">
                                <button type="button" class="btn btn-sm rounded-3" data-bs-toggle="dropdown"
                                    aria-expanded="true">
                                    <i class="fa fa-ellipsis-v fa-sm text-muted"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-sm-end" data-popper-placement="bottom-end">
                                    @if ($script->isEnabled())
                                        <li>
                                            <a class="dropdown-item"
                                                href="{{ route('scripts.show', $script->slug) }}" target="_blank"><i
                                                    class="fa fa-eye me-2"></i>{{ admin_lang('View') }}</a>
                                        </li>
                                        <li>
                                            <hr class="dropdown-divider" />
                                        </li>
                                    @endif
                                    <li>
                                        <a class="dropdown-item"
                                            href="{{ route('admin.scripts.edit', $script->id) }}"><i
                                                class="fa fa-edit me-2"></i>{{ admin_lang('Edit') }}</a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="{{ route('admin.scripts.toggle-status', $script->id) }}"
                                            method="POST">
                                            @csrf
                                            @if ($script->isEnabled())
                                                <button type="submit" class="dropdown-item text-warning">
                                                    <i class="fa fa-ban me-2"></i>{{ admin_lang('Disable') }}
                                                </button>
                                            @else
                                                <button type="submit" class="dropdown-item text-success">
                                                    <i class="fa fa-check-circle me-2"></i>{{ admin_lang('Enable') }}
                                                </button>
                                            @endif
                                        </form>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider" />
                                    </li>
                                    <li>
                                        <form action="{{ route('admin.scripts.destroy', $script->id) }}"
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
                @empty
                    <tr>
                        <td colspan="12" class="text-center py-5">
                            <i class="fas fa-code fa-3x text-muted mb-3 d-block"></i>
                            <h5 class="text-muted">{{ admin_lang('No scripts available') }}</h5>
                            <p class="text-muted">{{ admin_lang('Create your first script to get started.') }}</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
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
        
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>
@endpush
