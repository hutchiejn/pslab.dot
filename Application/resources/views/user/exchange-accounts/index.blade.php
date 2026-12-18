@extends('user.layouts.app')

@section('title', 'Exchange Accounts')

@section('content')
    @php
        $isImpersonatingSession = app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
    @endphp
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-shield-alt"></i> Exchange API Keys</span>
                <h5 class="mb-2">Connect the account your bots will trade from</h5>
                <p class="mb-0">Add API credentials once, verify the connection, then reuse the account across Tradeless bots.</p>
            </div>
            <div class="bot-card-actions">
                <a href="{{ route('user.bots.index') }}" class="btn btn-light btn-md">View Bots</a>
                @if (!$isImpersonatingSession)
                    <a href="{{ route('user.exchange-accounts.create') }}" class="btn btn-primary btn-md">
                        <i class="fas fa-plus me-2"></i>Add Account
                    </a>
                @endif
            </div>
        </div>

        @if ($isImpersonatingSession)
            <div class="alert alert-warning d-flex gap-2 align-items-start">
                <i class="fas fa-user-secret mt-1"></i>
                <div>
                    <strong class="d-block mb-1">Impersonation read-only mode</strong>
                    <span>Exchange account list is visible, but add/edit/test/delete actions are disabled while impersonating.</span>
                </div>
            </div>
        @endif

        <div class="bot-panel">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Connected Exchanges</h6>
                    <p class="bot-panel-subtitle mb-0">Saved API keys can be linked to one or more bots.</p>
                </div>
                <span class="bot-badge bot-badge-neutral">{{ $accounts->count() }} saved</span>
            </div>
            <div class="bot-panel-body">
                @forelse ($accounts as $account)
                    @php
                        $accountAllowedSymbolsCount = $account->allowedSymbolsCount();
                    @endphp
                    @if ($loop->first)
                        <div class="table-responsive">
                            <table class="table bot-table bot-list-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Account</th>
                                        <th>Exchange</th>
                                        <th>API Key</th>
                                        <th>Used By Bots</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                    @endif
                    <tr>
                        <td data-label="Account">
                            <div class="bot-row-primary">
                                <strong class="bot-row-title">{{ $account->name }}</strong>
                                <div class="bot-row-meta">{{ $account->description ?: 'No description added' }}</div>
                                <div class="bot-row-meta mt-1">
                                    Symbols{{ !is_null($accountAllowedSymbolsCount) ? ' (' . $accountAllowedSymbolsCount . ')' : '' }}:
                                    {{ $account->allowedSymbolsDisplayText() }}
                                </div>
                            </div>
                        </td>
                        <td data-label="Exchange">
                            @php
                                $exchange = $account->exchange;
                                $exchangeName = $exchange->name ?? 'Binance';
                            @endphp
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    @if($exchange && $exchange->logo_url)
                                        <img src="{{ $exchange->logo_url }}" alt="{{ $exchangeName }}" class="rounded-circle shadow-sm" width="28" height="28">
                                    @else
                                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white shadow-sm" style="width: 28px; height: 28px; font-size: 12px; font-weight: 700;">
                                            {{ substr($exchangeName, 0, 1) }}
                                        </div>
                                    @endif
                                    <span class="bot-badge bot-badge-neutral">{{ $exchangeName }}</span>
                                </div>
                                <span class="bot-badge bot-badge-draft">{{ $account->is_live ? 'Live' : 'Testnet' }}</span>
                            </div>
                        </td>
                        <td data-label="API Key">
                            @if ($isImpersonatingSession)
                                <span class="text-muted">Restricted during impersonation</span>
                            @else
                                <code>{{ $account->masked_api_key }}</code>
                            @endif
                        </td>
                        <td data-label="Used By Bots">
                            <div class="bot-row-value">{{ $account->bots_count }}</div>
                        </td>
                        <td data-label="Actions" class="text-end">
                            @if ($isImpersonatingSession)
                                <span class="text-muted small">Disabled during impersonation</span>
                            @else
                                <div class="bot-row-actions">
                                    <a class="btn btn-sm btn-light" href="{{ route('user.exchange-accounts.edit', $account) }}">
                                        <i class="fas fa-pen me-1"></i>Edit
                                    </a>
                                    <form action="{{ route('user.exchange-accounts.test', $account->id) }}" method="POST" data-ajax-submit data-ajax-no-reload>
                                        @csrf
                                        <button class="btn btn-sm btn-light" type="submit" data-processing-submit data-processing-text="Testing...">
                                            <i class="fas fa-plug me-1"></i>Test
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal"
                                        data-bs-target="#deleteAccountModal{{ $account->id }}">
                                        <i class="fas fa-trash-alt me-1"></i>Delete
                                    </button>
                                    <form id="deleteExchangeAccountForm{{ $account->id }}"
                                        action="{{ route('user.exchange-accounts.destroy', $account->id) }}" method="POST"
                                        class="d-none" data-ajax-submit data-exchange-account-delete-form="true">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                    @if ($loop->last)
                                </tbody>
                            </table>
                        </div>
                    @endif
                @empty
                    <div class="bot-empty">
                        <span class="bot-empty-icon"><i class="fas fa-plug"></i></span>
                        <h6 class="bot-card-title mb-2">No exchange account connected</h6>
                        <p class="bot-muted mb-3">Add an exchange API key to unlock bot creation.</p>
                        @if (!$isImpersonatingSession)
                            <a href="{{ route('user.exchange-accounts.create') }}" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i>Add Your First Account
                            </a>
                        @endif
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    @if (!$isImpersonatingSession)
        @foreach ($accounts as $account)
        <x-modal id="deleteAccountModal{{ $account->id }}" theme="dark" footerAlign="end" backdrop="static" :keyboard="false">
            <h5 class="text-white mb-0">Delete Exchange API Key</h5>
            <p class="bot-muted mb-0 mt-2">
                Delete <strong class="text-white">{{ $account->name }}</strong>? This removes the saved API key from your account.
            </p>

            <x-slot:footer>
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button
                    type="submit"
                    form="deleteExchangeAccountForm{{ $account->id }}"
                    class="btn btn-primary btn-sm px-4"
                    data-exchange-account-delete-submit="true"
                    data-processing-submit
                    data-processing-text="Processing...">
                    Delete Account
                </button>
            </x-slot:footer>
        </x-modal>
    @endforeach

    @endif
@endsection

@include('user.bots.partials.ui-styles')
