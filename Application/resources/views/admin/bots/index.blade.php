@extends('admin.layouts.application')

@section('title', admin_lang('Trading Bots'))

@section('content')
    @php
        $activeFilters = $activeFilters ?? [];
        $filterStatus = (string) ($activeFilters['status'] ?? 'all');
        $filterMode = (string) ($activeFilters['mode'] ?? 'all');
        $filterPosition = (string) ($activeFilters['position'] ?? 'all');
        $filterOrder = (string) ($activeFilters['order'] ?? 'newest');
        $filterSymbol = (string) ($activeFilters['symbol'] ?? '');
        $filterSearch = (string) ($activeFilters['search'] ?? '');

        $summaryPnl = (float) ($summary['overall_pnl'] ?? 0);
        $summaryPnlClass = $summaryPnl > 0 ? 'text-success' : ($summaryPnl < 0 ? 'text-danger' : 'text-muted');
        $summaryUnrealized = (float) ($summary['unrealized_profit'] ?? 0);
        $summaryUnrealizedClass = $summaryUnrealized > 0 ? 'text-success' : ($summaryUnrealized < 0 ? 'text-danger' : 'text-muted');
    @endphp

    <div class="card custom-card mb-3">
        <div class="card-body">
            @if (!empty($selectedUser))
                <div class="alert alert-info mb-3">
                    <strong>{{ admin_lang('User Filter') }}:</strong>
                    {{ $selectedUser->name }} ({{ $selectedUser->email }})
                    <a href="{{ route('admin.trading-bots.bots') }}" class="btn btn-sm btn-outline-primary ms-2">{{ admin_lang('View All Bots') }}</a>
                </div>
            @endif

            <form method="GET" action="{{ route('admin.trading-bots.bots') }}" class="admin-bot-filters">
                @if (!empty($selectedUser))
                    <input type="hidden" name="user" value="{{ $selectedUser->id }}">
                @endif
                <div class="admin-bot-filter-item admin-bot-filter-item-search">
                    <label class="form-label">{{ admin_lang('Search') }}</label>
                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        value="{{ $filterSearch }}"
                        placeholder="{{ admin_lang('Bot name or owner') }}">
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label">{{ admin_lang('Symbol') }}</label>
                    <input
                        type="text"
                        name="symbol"
                        class="form-control"
                        value="{{ $filterSymbol }}"
                        placeholder="BTCUSDT">
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label">{{ admin_lang('Status') }}</label>
                    <select name="status" class="form-select">
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" {{ $filterStatus === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label">{{ admin_lang('Mode') }}</label>
                    <select name="mode" class="form-select">
                        @foreach ($modeOptions as $value => $label)
                            <option value="{{ $value }}" {{ $filterMode === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-bot-filter-item">
                    <label class="form-label">{{ admin_lang('Position') }}</label>
                    <select name="position" class="form-select">
                        @foreach ($positionOptions as $value => $label)
                            <option value="{{ $value }}" {{ $filterPosition === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-bot-filter-item admin-bot-filter-item-sort">
                    <label class="form-label">{{ admin_lang('Sort') }}</label>
                    <select name="order" class="form-select">
                        @foreach ($orderOptions as $value => $label)
                            <option value="{{ $value }}" {{ $filterOrder === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-bot-filter-actions d-flex gap-2">
                    <button class="btn btn-primary">{{ admin_lang('Apply') }}</button>
                    <a href="{{ route('admin.trading-bots.bots', !empty($selectedUser) ? ['user' => $selectedUser->id] : []) }}" class="btn btn-secondary">{{ admin_lang('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    @if ($showOpenPositionMetrics)
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Overall PnL') }}</div>
                        <div class="fw-semibold {{ $summaryPnlClass }}">
                            {{ $summaryPnl > 0 ? '+' : '' }}{{ number_format($summaryPnl, 2) }} USDT
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Wins') }}</div>
                        <div class="fw-semibold text-success">{{ (int) ($summary['total_wins'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Losses') }}</div>
                        <div class="fw-semibold text-danger">{{ (int) ($summary['total_losses'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Trades') }}</div>
                        <div class="fw-semibold">{{ (int) ($summary['total_trades'] ?? 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Unrealized Profit') }}</div>
                        <div class="fw-semibold {{ $summaryUnrealizedClass }}">
                            {{ $summaryUnrealized > 0 ? '+' : '' }}{{ number_format($summaryUnrealized, 2) }} USDT
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Total Margin') }}</div>
                        <div class="fw-semibold">{{ number_format((float) ($summary['total_margin'] ?? 0), 2) }} USDT</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ admin_lang('Average Leverage') }}</div>
                        <div class="fw-semibold">{{ number_format((float) ($summary['average_leverage'] ?? 0), 2) }}x</div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($bots->count())
        <div class="card custom-card mb-3">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>{{ admin_lang('Bot') }}</th>
                                <th>{{ admin_lang('Owner') }}</th>
                                <th>{{ admin_lang('Exchange API') }}</th>
                                <th>{{ admin_lang('Margin Mode') }}</th>
                                <th>{{ admin_lang('Performance') }}</th>
                                <th>{{ admin_lang('Unrealized PnL') }}</th>
                                <th>{{ admin_lang('Date Opened') }}</th>
                                <th>{{ admin_lang('Last Open') }}</th>
                                <th>{{ admin_lang('Status') }}</th>
                                <th>{{ admin_lang('Enabled At') }}</th>
                                <th class="text-end admin-bot-actions-column">{{ admin_lang('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bots as $bot)
                                @php
                                    $pnlClass = $bot->cumulative_pnl > 0 ? 'text-success' : ($bot->cumulative_pnl < 0 ? 'text-danger' : 'text-muted');
                                    $exchange = $bot->exchangeApiKey?->exchange;
                                    $exchangeName = $exchange ? $exchange->displayLabel() : '-';
                                    $marginMode = $bot->normalizedMarginMode();
                                    $activePosition = $bot->activePosition;
                                    $hasActivePosition = (bool) $activePosition;
                                    $openedAt = $activePosition?->created_at ?? $bot->bot_opened;
                                    $unrealized = $hasActivePosition ? (float) ($activePosition->pnl ?? 0) : null;
                                    $unrealizedClass = $unrealized > 0 ? 'text-success' : ($unrealized < 0 ? 'text-danger' : 'text-muted');
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $bot->name }}</div>
                                        <div class="text-muted small">{{ $bot->symbol }} <i class="fas fa-circle" style="font-size: 4px; vertical-align: middle; opacity: 0.6; margin: 0 4px;"></i> {{ ucfirst($bot->bot_type) }}</div>
                                    </td>
                                    <td>
                                        @if ($bot->user)
                                            <a href="{{ route('admin.trading-bots.bots', ['user' => $bot->user->id]) }}" class="text-decoration-none">
                                                <div>{{ $bot->user->name }}</div>
                                                <div class="text-muted small">{{ $bot->user->email }}</div>
                                            </a>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div>{{ $exchangeName }}</div>
                                        <div class="text-muted small">{{ optional($bot->exchangeApiKey)->name ?: '-' }}</div>
                                    </td>
                                    <td>
                                        @if (!$exchange || $exchange->isSpotMarket())
                                            <span class="text-muted">{{ $exchange ? admin_lang('N/A') : '-' }}</span>
                                        @elseif ($marginMode)
                                            <span class="badge {{ $marginMode === \App\Models\Bot::MARGIN_MODE_CROSS ? 'bg-info' : 'bg-primary' }}">
                                                {{ admin_lang(ucfirst($marginMode)) }}
                                            </span>
                                        @else
                                            <span class="badge bg-warning">{{ admin_lang('Review required') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="fw-semibold {{ $pnlClass }}">
                                            {{ $bot->cumulative_pnl > 0 ? '+' : '' }}{{ number_format($bot->cumulative_pnl, 2) }} USDT
                                        </div>
                                        <div class="small d-flex gap-2">
                                            <span class="text-success fw-semibold">{{ $bot->total_wins }}W</span>
                                            <span class="text-danger fw-semibold">{{ $bot->total_losses }}L</span>
                                            <span class="text-muted">{{ $bot->total_trades }}T</span>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($hasActivePosition)
                                            <span class="fw-semibold {{ $unrealizedClass }}">
                                                {{ $unrealized > 0 ? '+' : '' }}{{ number_format($unrealized, 2) }} USDT
                                            </span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($openedAt)
                                            {{ $openedAt->format('M d, Y H:i') }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($openedAt)
                                            {{ $openedAt->diffForHumans() }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column align-items-start gap-1">
                                            <span class="badge {{ $bot->status ? 'bg-success' : 'bg-secondary' }}">{{ $bot->status ? 'Enabled' : 'Disabled' }}</span>
                                            @if ($bot->is_public)
                                                <span class="badge bg-info">{{ admin_lang('Public') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>{{ $bot->admin_activated_at ? $bot->admin_activated_at->format('M d, Y H:i') : '-' }}</td>
                                    <td class="text-end admin-bot-actions-column">
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="{{ admin_lang('Bot actions') }}">
                                                <i class="fa fa-ellipsis-h text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                @unless ($executionSettingsEditableForAll)
                                                    <li>
                                                        <form action="{{ route('admin.trading-bots.bots.execution-settings-access', $bot) }}" method="POST">
                                                            @csrf
                                                            <input type="hidden" name="execution_settings_editable" value="{{ $bot->execution_settings_editable ? 0 : 1 }}">
                                                            <button type="submit" class="dropdown-item">
                                                                {{ $bot->execution_settings_editable ? admin_lang('Disable execution settings editing') : admin_lang('Enable execution settings editing') }}
                                                            </button>
                                                        </form>
                                                    </li>
                                                @endunless
                                                <li>
                                                    @if ($bot->status)
                                                        <form action="{{ route('admin.trading-bots.bots.pause', $bot) }}" method="POST" class="js-admin-bot-toggle-form">
                                                            @csrf
                                                            <button type="button" class="dropdown-item text-warning js-admin-bot-toggle" data-action="disable" data-bot-name="{{ $bot->name }}" data-bot-symbol="{{ $bot->symbol }}">
                                                                <i class="fa fa-toggle-off me-2"></i>{{ admin_lang('Disable') }}
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form action="{{ route('admin.trading-bots.bots.resume', $bot) }}" method="POST" class="js-admin-bot-toggle-form">
                                                            @csrf
                                                            <button type="button" class="dropdown-item text-success js-admin-bot-toggle" data-action="enable" data-bot-name="{{ $bot->name }}" data-bot-symbol="{{ $bot->symbol }}">
                                                                <i class="fa fa-toggle-on me-2"></i>{{ admin_lang('Enable') }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                </li>
                                                @if (!$bot->is_child_bot)
                                                    <li>
                                                        <a href="{{ route('admin.trading-bots.public.edit', $bot) }}" class="dropdown-item">
                                                            <i class="fa fa-globe me-2 text-primary"></i>{{ admin_lang('Public') }}
                                                        </a>
                                                    </li>
                                                @endif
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

        {{ $bots->appends(request()->query())->links() }}
    @else
        @include('admin.includes.empty')
    @endif

    <div class="modal fade" id="adminBotToggleConfirmModal" tabindex="-1" aria-labelledby="adminBotToggleConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-4">
                <div class="modal-header p-0 mb-3 border-0">
                    <h1 class="modal-title fs-5" id="adminBotToggleConfirmModalLabel">{{ admin_lang('Confirm Action') }}</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ admin_lang('Close') }}"></button>
                </div>
                <div class="modal-body p-0">
                    <p class="mb-0" id="adminBotToggleConfirmModalBody"></p>
                    <div class="row justify-content-center g-3 mt-3">
                        <div class="col-12 col-lg">
                            <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal">{{ admin_lang('Cancel') }}</button>
                        </div>
                        <div class="col-12 col-lg">
                            <button type="button" class="btn w-100" id="adminBotToggleConfirmModalConfirmBtn">{{ admin_lang('Confirm') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .admin-bot-filters {
            display: grid;
            grid-template-columns: minmax(240px, 1.8fr) repeat(4, minmax(160px, 1fr)) minmax(120px, 0.8fr);
            gap: 1rem;
            align-items: end;
        }

        .admin-bot-filter-item {
            min-width: 0;
        }

        .admin-bot-filter-item .form-control,
        .admin-bot-filter-item .form-select {
            width: 100%;
        }

        .admin-bot-filter-actions {
            grid-column: 1 / -1;
            flex-wrap: wrap;
        }

        .admin-bot-actions-column {
            width: 1%;
            white-space: nowrap;
        }

        @media (max-width: 1399.98px) {
            .admin-bot-filters {
                grid-template-columns: repeat(3, minmax(180px, 1fr));
            }
        }

        @media (max-width: 991.98px) {
            .admin-bot-filters {
                grid-template-columns: repeat(2, minmax(170px, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .admin-bot-filters {
                grid-template-columns: 1fr;
            }
        }
    </style>
@endpush

@push('scripts')
    <script>
        (function () {
            if (window.bootstrap?.Dropdown) {
                document.querySelectorAll('.admin-bot-actions-column .dropdown-toggle').forEach((toggle) => {
                    window.bootstrap.Dropdown.getOrCreateInstance(toggle, {
                        popperConfig: { strategy: 'fixed' },
                    });
                });
            }

            let pendingForm = null;
            const modalEl = document.getElementById('adminBotToggleConfirmModal');
            const titleEl = document.getElementById('adminBotToggleConfirmModalLabel');
            const bodyEl = document.getElementById('adminBotToggleConfirmModalBody');
            const confirmBtn = document.getElementById('adminBotToggleConfirmModalConfirmBtn');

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
                enableTitle: @json(admin_lang('Enable Bot')),
                disableTitle: @json(admin_lang('Disable Bot')),
                enableQuestion: @json(admin_lang('Are you sure you want to enable this bot?')),
                disableQuestion: @json(admin_lang('Are you sure you want to disable this bot?')),
                enableLabel: @json(admin_lang('Enable')),
                disableLabel: @json(admin_lang('Disable')),
            };

            document.addEventListener('click', function (event) {
                const toggleBtn = event.target.closest('.js-admin-bot-toggle');

                if (!toggleBtn) {
                    return;
                }

                const form = toggleBtn.closest('form');

                if (!form) {
                    return;
                }

                pendingForm = form;
                confirmBtn.removeAttribute('disabled');

                const action = (toggleBtn.getAttribute('data-action') || '').toLowerCase();
                const isEnable = action === 'enable';

                const botName = toggleBtn.getAttribute('data-bot-name') || '';
                const botSymbol = toggleBtn.getAttribute('data-bot-symbol') || '';

                titleEl.textContent = isEnable ? i18n.enableTitle : i18n.disableTitle;
                confirmBtn.textContent = isEnable ? i18n.enableLabel : i18n.disableLabel;
                confirmBtn.classList.remove('btn-success', 'btn-warning', 'btn-danger');
                confirmBtn.classList.add(isEnable ? 'btn-success' : 'btn-warning');

                const parts = [];
                if (botName) parts.push(botName);
                if (botSymbol) parts.push('(' + botSymbol + ')');
                const botLabel = parts.length ? ' ' + parts.join(' ') : '';
                bodyEl.textContent = (isEnable ? i18n.enableQuestion : i18n.disableQuestion) + botLabel;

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
