@extends('admin.layouts.application')

@section('title', admin_lang('Exchanges'))

@section('content')
    <div class="card custom-card">
        <div class="card-header">
            <h6 class="card-title mb-0">{{ admin_lang('Exchanges') }}</h6>
            <p class="text-muted small mb-0 mt-1">
                {{ admin_lang('Manage exchange display settings. Exchanges are added through code support and cannot be created here.') }}
            </p>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>{{ admin_lang('Logo') }}</th>
                            <th>{{ admin_lang('Name') }}</th>
                            <th>{{ admin_lang('Description') }}</th>
                            <th>{{ admin_lang('Development Stage') }}</th>
                            <th>{{ admin_lang('Status') }}</th>
                            <th>{{ admin_lang('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($exchanges as $exchange)
                            <tr>
                                @php
                                    $exchangeSettingValues = $exchangeSettings[$exchange->id] ?? [];
                                    $developmentStageEnabled = (bool) ($exchangeSettingValues['development_stage_enabled'] ?? false);
                                @endphp
                                <td>
                                    @if ($exchange->logo_url)
                                        <img src="{{ $exchange->logo_url }}" alt="{{ $exchange->name }}" style="width: 32px; height: 32px; object-fit: contain;">
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>{{ $exchange->name }}</td>
                                <td class="text-muted small">{{ $exchange->description ?: '-' }}</td>
                                <td>
                                    @if ($developmentStageEnabled)
                                        <span class="badge bg-warning text-dark">{{ admin_lang('Enabled') }}</span>
                                    @else
                                        <span class="badge bg-secondary">{{ admin_lang('Disabled') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($exchange->is_visible)
                                        <span class="badge bg-success">{{ admin_lang('Enabled') }}</span>
                                    @else
                                        <span class="badge bg-secondary">{{ admin_lang('Disabled') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa fa-ellipsis-h text-muted"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="{{ route('admin.exchanges.edit', $exchange) }}">
                                                    <i class="fa fa-edit me-2 text-primary"></i> {{ admin_lang('Edit') }}
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="{{ route('admin.exchanges.settings', $exchange) }}">
                                                    <i class="fa fa-cog me-2 text-secondary"></i> {{ admin_lang('Manage') }}
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                @if ($exchange->is_visible)
                                                    <form action="{{ route('admin.exchanges.disable', $exchange) }}" method="POST" class="js-admin-exchange-action-form">
                                                        @csrf
                                                        <button
                                                            type="button"
                                                            class="dropdown-item text-warning js-admin-exchange-action"
                                                            data-action="disable"
                                                            data-exchange-name="{{ $exchange->name }}">
                                                            <i class="fa fa-toggle-off me-2"></i> {{ admin_lang('Disable') }}
                                                        </button>
                                                    </form>
                                                @else
                                                    <form action="{{ route('admin.exchanges.enable', $exchange) }}" method="POST" class="js-admin-exchange-action-form">
                                                        @csrf
                                                        <button
                                                            type="button"
                                                            class="dropdown-item text-success js-admin-exchange-action"
                                                            data-action="enable"
                                                            data-exchange-name="{{ $exchange->name }}">
                                                            <i class="fa fa-toggle-on me-2"></i> {{ admin_lang('Enable') }}
                                                        </button>
                                                    </form>
                                                @endif
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">{{ admin_lang('No exchanges found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $exchanges->links() }}
        </div>
    </div>

    <div class="modal fade" id="adminExchangeActionConfirmModal" tabindex="-1" aria-labelledby="adminExchangeActionConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminExchangeActionConfirmModalLabel">{{ admin_lang('Confirm Action') }}</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ admin_lang('Close') }}"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-0" id="adminExchangeActionConfirmModalBody"></p>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal">{{ admin_lang('Cancel') }}</button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminExchangeActionConfirmModalConfirmBtn">{{ admin_lang('Confirm') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            let pendingForm = null;
            const modalEl = document.getElementById('adminExchangeActionConfirmModal');
            const titleEl = document.getElementById('adminExchangeActionConfirmModalLabel');
            const bodyEl = document.getElementById('adminExchangeActionConfirmModalBody');
            const confirmBtn = document.getElementById('adminExchangeActionConfirmModalConfirmBtn');

            if (!modalEl || !titleEl || !bodyEl || !confirmBtn) {
                return;
            }

            let modalInstance = null;
            const getModal = function () {
                if (window.bootstrap && window.bootstrap.Modal) {
                    modalInstance = modalInstance || new window.bootstrap.Modal(modalEl);
                    return modalInstance;
                }

                if (window.jQuery && window.jQuery(modalEl).modal) {
                    return {
                        show: function () { window.jQuery(modalEl).modal('show'); },
                        hide: function () { window.jQuery(modalEl).modal('hide'); },
                    };
                }

                return null;
            };

            const i18n = {
                enableTitle: @json(admin_lang('Enable Exchange')),
                disableTitle: @json(admin_lang('Disable Exchange')),
                enableQuestion: @json(admin_lang('Are you sure you want to enable this exchange?')),
                disableQuestion: @json(admin_lang('Are you sure you want to disable this exchange?')),
                enableLabel: @json(admin_lang('Enable')),
                disableLabel: @json(admin_lang('Disable')),
            };

            document.addEventListener('click', function (event) {
                const actionBtn = event.target.closest('.js-admin-exchange-action');

                if (!actionBtn) {
                    return;
                }

                const form = actionBtn.closest('form');

                if (!form) {
                    return;
                }

                pendingForm = form;
                confirmBtn.removeAttribute('disabled');

                const action = (actionBtn.getAttribute('data-action') || '').toLowerCase();
                const exchangeName = actionBtn.getAttribute('data-exchange-name') || '';

                titleEl.textContent = i18n[action + 'Title'] || @json(admin_lang('Confirm Action'));
                bodyEl.textContent = (i18n[action + 'Question'] || @json(admin_lang('Are you sure?'))) + (exchangeName ? ' ' + exchangeName : '');
                confirmBtn.textContent = i18n[action + 'Label'] || @json(admin_lang('Confirm'));
                confirmBtn.classList.remove('btn-success', 'btn-warning');
                confirmBtn.classList.add(action === 'enable' ? 'btn-success' : 'btn-warning');

                const modal = getModal();
                modal && modal.show();
            });

            confirmBtn.addEventListener('click', function () {
                if (!pendingForm) {
                    return;
                }

                confirmBtn.setAttribute('disabled', 'disabled');
                pendingForm.submit();
            });
        })();
    </script>
@endpush
