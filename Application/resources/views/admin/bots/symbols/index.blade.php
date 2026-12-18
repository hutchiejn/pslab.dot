@extends('admin.layouts.application')

@section('title', admin_lang('Manage Symbols'))

@section('content')
    <div class="mb-4 d-flex justify-content-between align-items-center">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ admin_lang('Dashboard') }}</a></li>
                    <li class="breadcrumb-item active">{{ admin_lang('Symbols') }}</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <form method="POST" action="{{ route('admin.trading-bots.symbols.collect') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary">
                    <i class="fa fa-sync-alt me-1" aria-hidden="true"></i> {{ admin_lang('Collect Top Symbols') }}
                </button>
            </form>
            <a href="{{ route('admin.trading-bots.symbols.create') }}" class="btn btn-primary">
                <i class="fa fa-plus me-1"></i> {{ admin_lang('Create new symbol') }}
            </a>
        </div>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.trading-bots.symbols.index') }}" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">{{ admin_lang('Search') }}</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa fa-search"></i></span>
                        <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="{{ admin_lang('Search name or symbol...') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ admin_lang('Exchange') }}</label>
                    <select name="exchange_id" class="form-select">
                        <option value="">{{ admin_lang('All Exchanges') }}</option>
                        @foreach($exchanges as $exchange)
                            <option value="{{ $exchange->id }}" {{ request('exchange_id') == $exchange->id ? 'selected' : '' }}>
                                {{ $exchange->displayLabel() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button class="btn btn-primary me-2">{{ admin_lang('Filter') }}</button>
                    <a href="{{ route('admin.trading-bots.symbols.index') }}" class="btn btn-secondary">{{ admin_lang('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div id="symbol-status-message" class="alert d-none" role="status" aria-live="polite"></div>
            <div class="symbol-scope-controls d-flex flex-wrap align-items-end gap-2 mb-2">
                <div>
                    <label class="form-label" for="symbol-selected-scope">{{ admin_lang('Selected symbol scope') }}</label>
                    <select id="symbol-selected-scope" class="form-select">
                        <option value="exchange">{{ admin_lang('This exchange per record') }}</option>
                        <option value="matching">{{ admin_lang('All exchanges in the same market') }}</option>
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success" data-symbol-bulk="selected" data-enabled="true" disabled>{{ admin_lang('Enable Selected') }}</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-symbol-bulk="selected" data-enabled="false" disabled>{{ admin_lang('Disable Selected') }}</button>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="symbol-select-visible">{{ admin_lang('Select All Visible') }}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="symbol-clear-selection" disabled>{{ admin_lang('Clear Selection') }}</button>
                <small class="text-muted" aria-live="polite"><span id="symbol-selected-count">0</span> {{ admin_lang('selected on this page') }}</small>
            </div>
            <div class="symbol-scope-controls d-flex flex-wrap align-items-end gap-2 border-top pt-3 mb-2">
                <div>
                    <label class="form-label" for="symbol-all-scope">{{ admin_lang('All-symbol scope') }}</label>
                    <select id="symbol-all-scope" class="form-select">
                        <option value="all">{{ admin_lang('All exchanges and markets') }}</option>
                        <option value="futures">{{ admin_lang('All Futures exchanges') }}</option>
                        <option value="spot">{{ admin_lang('All Spot exchanges') }}</option>
                        @foreach($scopeExchanges as $exchange)
                            <option value="{{ $exchange->id }}" @selected((string) request('exchange_id') === (string) $exchange->id)>{{ $exchange->displayLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-success" data-symbol-bulk="all" data-enabled="true">{{ admin_lang('Enable All Symbols') }}</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-symbol-bulk="all" data-enabled="false">{{ admin_lang('Disable All Symbols') }}</button>
            </div>
            <p class="small text-muted mb-3">{{ admin_lang('All-symbol actions cover the chosen scope across every page, regardless of the search filter.') }}</p>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col">{{ admin_lang('Select') }}</th>
                            <th class="text-center">{{ admin_lang('Ranking') }}</th>
                            <th>{{ admin_lang('Exchange') }}</th>
                            <th>{{ admin_lang('Market') }}</th>
                            <th>{{ admin_lang('Name') }}</th>
                            <th>{{ admin_lang('Symbol') }}</th>
                            <th class="text-center">{{ admin_lang('Quantity Decimal') }}</th>
                            <th class="text-center">{{ admin_lang('Quantity Minimum') }}</th>
                            <th class="text-center">{{ admin_lang('Price Decimal') }}</th>
                            <th class="text-center">{{ admin_lang('Status') }}</th>
                            <th class="text-end">{{ admin_lang('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($symbols as $symbol)
                            <tr data-symbol-id="{{ $symbol->id }}">
                                <td><input type="checkbox" class="form-check-input js-symbol-select" value="{{ $symbol->id }}"
                                    aria-label="{{ admin_lang('Select') }} {{ $symbol->symbol ?: $symbol->name }} · {{ $symbol->exchange->displayLabel() }}"></td>
                                <td class="text-center">
                                    @if($symbol->ranking)
                                        <span class="badge bg-primary-transparent text-primary">#{{ $symbol->ranking }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $symbol->exchange->displayLabel() }}</span>
                                </td>
                                <td>{{ ucfirst($symbol->exchange->marketType() ?? admin_lang('Unspecified')) }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        @if($symbol->logo_url)
                                            <img src="{{ $symbol->logo_url }}" alt="{{ $symbol->name }}" class="me-2 rounded-circle" width="24" height="24">
                                        @else
                                            <div class="me-2 rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white" style="width: 24px; height: 24px; font-size: 10px;">
                                                {{ substr($symbol->name, 0, 1) }}
                                            </div>
                                        @endif
                                        <span class="fw-bold">{{ $symbol->name }}</span>
                                    </div>
                                </td>
                                <td><code>{{ $symbol->symbol }}</code></td>
                                <td class="text-center">{{ $symbol->quantity_decimal }}</td>
                                <td class="text-center">{{ (float)$symbol->quantity_min }}</td>
                                <td class="text-center">{{ $symbol->price_decimal }}</td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <div class="form-check form-switch mb-0">
                                            <input type="checkbox" role="switch" class="form-check-input js-symbol-toggle" @checked($symbol->is_enabled)
                                                data-enable="{{ route('admin.trading-bots.symbols.enable', $symbol) }}"
                                                data-disable="{{ route('admin.trading-bots.symbols.disable', $symbol) }}"
                                                aria-label="{{ admin_lang('Enable') }} {{ $symbol->symbol ?: $symbol->name }} · {{ $symbol->exchange->displayLabel() }}">
                                        </div>
                                        <span class="badge js-symbol-status {{ $symbol->is_enabled ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger' }}">
                                            {{ $symbol->is_enabled ? admin_lang('Enabled') : admin_lang('Disabled') }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-end admin-symbol-actions">
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown"
                                            aria-label="{{ admin_lang('Actions') }}" aria-expanded="false">
                                            <i class="fa fa-ellipsis-h text-muted" aria-hidden="true"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="{{ route('admin.trading-bots.symbols.edit', $symbol->id) }}">
                                                    <i class="fa fa-edit me-2 text-primary" aria-hidden="true"></i> {{ admin_lang('Edit') }}
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form action="{{ route('admin.trading-bots.symbols.destroy', $symbol->id) }}" method="POST" class="js-admin-symbol-action-form">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="button"
                                                        class="dropdown-item text-danger js-admin-symbol-action"
                                                        data-symbol-name="{{ $symbol->name }}"
                                                        data-symbol-code="{{ $symbol->symbol }}">
                                                        <i class="fa fa-trash me-2" aria-hidden="true"></i> {{ admin_lang('Delete') }}
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-5">
                                    <div class="mb-3">
                                        <i class="fa fa-coins fa-3x opacity-25"></i>
                                    </div>
                                    {{ admin_lang('No symbols found') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                {{ $symbols->appends(request()->query())->links() }}
            </div>
        </div>
    </div>

    <div class="modal fade" id="adminSymbolActionConfirmModal" tabindex="-1" aria-labelledby="adminSymbolActionConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminSymbolActionConfirmModalLabel">{{ admin_lang('Confirm Action') }}</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ admin_lang('Close') }}"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-2" id="adminSymbolActionConfirmModalBody"></p>
                    <p class="small text-muted mb-0" id="symbol-status-impact"></p>
                    <div class="text-danger small mt-2" id="symbol-status-modal-error" role="alert"></div>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal">{{ admin_lang('Cancel') }}</button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminSymbolActionConfirmModalConfirmBtn">{{ admin_lang('Confirm') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .symbol-scope-controls .form-select {
            padding-inline-end: 2.25rem;
        }

        .symbol-scope-controls > .btn {
            padding-block: .375rem;
        }
    </style>
@endpush

@push('scripts')
    <script>
        (function () {
            document.querySelectorAll('.admin-symbol-actions .dropdown-toggle').forEach(toggle => {
                bootstrap.Dropdown.getOrCreateInstance(toggle, { popperConfig: { strategy: 'fixed' } });
            });

            const modalEl = document.getElementById('adminSymbolActionConfirmModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            const titleEl = document.getElementById('adminSymbolActionConfirmModalLabel');
            const bodyEl = document.getElementById('adminSymbolActionConfirmModalBody');
            const confirmBtn = document.getElementById('adminSymbolActionConfirmModalConfirmBtn');
            const impact = document.getElementById('symbol-status-impact');
            const modalError = document.getElementById('symbol-status-modal-error');
            const message = document.getElementById('symbol-status-message');
            const selectVisible = document.getElementById('symbol-select-visible');
            const clearSelection = document.getElementById('symbol-clear-selection');
            const selectedCount = document.getElementById('symbol-selected-count');
            const selectedScope = document.getElementById('symbol-selected-scope');
            const allScope = document.getElementById('symbol-all-scope');
            const selections = [...document.querySelectorAll('.js-symbol-select')];
            const toggles = [...document.querySelectorAll('.js-symbol-toggle')];
            const bulkButtons = [...document.querySelectorAll('[data-symbol-bulk]')];
            const visibleIds = selections.map(input => input.value);
            const rows = new Map(toggles.map(toggle => [toggle.closest('tr').dataset.symbolId, toggle]));
            const statusUrl = @json(route('admin.trading-bots.symbols.status'));
            const csrfToken = @json(csrf_token());
            const labels = {
                enabled: @json(admin_lang('Enabled')),
                disabled: @json(admin_lang('Disabled')),
                saving: @json(admin_lang('Saving…')),
                confirm: @json(admin_lang('Confirm')),
                delete: @json(admin_lang('Delete Symbol')),
                deleteQuestion: @json(admin_lang('Are you sure you want to delete this symbol?')),
                failed: @json(admin_lang('The symbol status could not be saved. Please try again.')),
                count: @json(admin_lang(':count symbol records will change.')),
                oneChange: @json(admin_lang('1 symbol record will change.')),
                updated: @json(admin_lang(':count symbol records updated.')),
                oneUpdated: @json(admin_lang('1 symbol record updated.')),
                unchanged: @json(admin_lang('The selected records already have the requested status.')),
                enableImpact: @json(admin_lang('New entries and Scale-In can proceed when all other checks pass. Paused bots stay paused.')),
                disableImpact: @json(admin_lang('New entries and Scale-In will be blocked. Existing positions can still close.')),
            };
            let busy = false;
            let confirmAction = null;
            let modalTrigger = null;

            function selectedIds() {
                return selections.filter(input => input.checked).map(input => input.value);
            }

            function refreshControls() {
                const count = selectedIds().length;
                selectedCount.textContent = count;
                selectVisible.disabled = busy || selections.length === 0 || count === selections.length;
                clearSelection.disabled = busy || count === 0;
                [...selections, ...toggles, selectedScope, allScope].forEach(control => control.disabled = busy);
                bulkButtons.forEach(button => button.disabled = busy || (button.dataset.symbolBulk === 'selected' && count === 0));
            }

            function notify(text, success) {
                message.className = success ? 'alert alert-success' : 'alert alert-danger';
                message.textContent = text;
            }

            async function post(url, payload = {}) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken},
                    body: JSON.stringify(payload),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !Number.isInteger(result.affected_count)) {
                    throw new Error(result.message || labels.failed);
                }
                return result;
            }

            function renderStatus(toggle, enabled) {
                toggle.checked = enabled;
                const status = toggle.closest('tr').querySelector('.js-symbol-status');
                status.textContent = enabled ? labels.enabled : labels.disabled;
                status.className = 'badge js-symbol-status ' + (enabled ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger');
            }

            function applyResult(result) {
                Object.entries(result.states).forEach(([id, enabled]) => {
                    if (rows.has(id)) renderStatus(rows.get(id), enabled);
                });
                const count = result.affected_count;
                notify(count === 1 ? labels.oneUpdated : count ? labels.updated.replace(':count', count) : labels.unchanged, true);
            }

            function setBusy(value) {
                busy = value;
                refreshControls();
            }

            selectVisible.addEventListener('click', () => {
                selections.forEach(input => input.checked = true);
                refreshControls();
            });
            clearSelection.addEventListener('click', () => {
                selections.forEach(input => input.checked = false);
                refreshControls();
            });
            selections.forEach(input => input.addEventListener('change', refreshControls));

            toggles.forEach(toggle => toggle.addEventListener('change', async () => {
                const desired = toggle.checked;
                const status = toggle.closest('tr').querySelector('.js-symbol-status');
                status.textContent = labels.saving;
                setBusy(true);
                try {
                    applyResult(await post(desired ? toggle.dataset.enable : toggle.dataset.disable));
                } catch (error) {
                    renderStatus(toggle, !desired);
                    notify(error.message, false);
                } finally {
                    setBusy(false);
                    toggle.focus({preventScroll: true});
                }
            }));

            function showConfirmation(trigger, title, body, impactText, buttonClass, action) {
                modalTrigger = trigger;
                titleEl.textContent = title;
                bodyEl.textContent = body;
                impact.textContent = impactText;
                modalError.textContent = '';
                confirmBtn.textContent = labels.confirm;
                confirmBtn.className = 'btn w-100 ' + buttonClass;
                confirmBtn.disabled = false;
                confirmAction = action;
                modal.show();
            }

            modalEl.addEventListener('hidden.bs.modal', () => {
                modalTrigger?.focus({preventScroll: true});
            });

            bulkButtons.forEach(button => button.addEventListener('click', async () => {
                const scope = button.dataset.symbolBulk;
                const enabled = button.dataset.enabled === 'true';
                const scopeControl = scope === 'all' ? allScope : selectedScope;
                const byExchange = scope === 'all' && /^\d+$/.test(scopeControl.value);
                const payload = {scope, enabled, exchange_scope: byExchange ? 'exchange' : scopeControl.value};
                if (byExchange) payload.exchange_id = scopeControl.value;
                if (scope === 'selected') payload.ids = selectedIds();
                const scopeLabel = scopeControl.selectedOptions[0].textContent.trim();
                setBusy(true);
                try {
                    const preview = await post(statusUrl, {...payload, preview: true});
                    if (preview.affected_count === 0) {
                        notify(labels.unchanged, true);
                        return;
                    }
                    const countText = preview.affected_count === 1 ? labels.oneChange : labels.count.replace(':count', preview.affected_count);
                    showConfirmation(button, button.textContent.trim(), scopeLabel + ' · ' + countText,
                        enabled ? labels.enableImpact : labels.disableImpact, enabled ? 'btn-success' : 'btn-danger', async () => {
                            const confirmation = scope === 'all' ? {confirmed: true} : {};
                            applyResult(await post(statusUrl, {...payload, ...confirmation, expected_count: preview.affected_count, visible_ids: visibleIds}));
                            modal.hide();
                        });
                } catch (error) {
                    notify(error.message, false);
                } finally {
                    setBusy(false);
                }
            }));

            document.addEventListener('click', function (event) {
                const actionBtn = event.target.closest('.js-admin-symbol-action');
                if (!actionBtn || busy) return;
                const symbol = actionBtn.dataset.symbolCode || actionBtn.dataset.symbolName;
                const dropdown = actionBtn.closest('.btn-group').querySelector('[data-bs-toggle="dropdown"]');
                showConfirmation(dropdown, labels.delete, labels.deleteQuestion + ' ' + symbol, '', 'btn-danger', () => actionBtn.closest('form').submit());
            });

            confirmBtn.addEventListener('click', async () => {
                if (!confirmAction || busy) return;
                setBusy(true);
                confirmBtn.disabled = true;
                confirmBtn.textContent = labels.saving;
                modalError.textContent = '';
                try {
                    await confirmAction();
                } catch (error) {
                    modalError.textContent = error.message;
                    confirmBtn.disabled = false;
                    confirmBtn.textContent = labels.confirm;
                } finally {
                    setBusy(false);
                }
            });
            refreshControls();
        })();
    </script>
@endpush
