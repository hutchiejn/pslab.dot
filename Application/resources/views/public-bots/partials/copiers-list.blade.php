@if ($copiers->count() > 0)
    <div class="public-bot-table-scroll">
        <table class="public-bot-data-table public-copiers-table">
            <thead>
                <tr>
                    <th>Copier</th>
                    <th>Exchange</th>
                    <th>Initial Margin</th>
                    <th>PNL</th>
                    <th>Copying Since</th>
                </tr>
            </thead>
            <tbody data-public-copiers-body>
                @foreach ($copiers as $copier)
                    @php($copierPnl = (float) $copier['total_copied_pnl'])
                    <tr data-public-copier-row>
                        <td>
                            <div class="public-copier-identity">
                                <span class="public-copier-avatar" aria-hidden="true">
                                    <i class="fa-solid fa-user-shield"></i>
                                </span>
                                <span>
                                    <strong>{{ $copier['masked_username'] }}</strong>
                                    <small>{{ $copier['masked_email'] }}</small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                @if (!empty($copier['exchange_logo_url']))
                                    <img
                                        src="{{ $copier['exchange_logo_url'] }}"
                                        alt="{{ $copier['exchange_name'] }}"
                                        class="rounded-circle shadow-sm"
                                        width="28"
                                        height="28"
                                        loading="lazy"
                                        decoding="async"
                                        referrerpolicy="no-referrer">
                                @else
                                    <span
                                        class="rounded-circle bg-secondary d-inline-flex align-items-center justify-content-center text-white shadow-sm"
                                        style="width: 28px; height: 28px; flex: 0 0 28px; font-size: 12px; font-weight: 700;"
                                        aria-hidden="true">
                                        {{ mb_substr($copier['exchange_name'], 0, 1) }}
                                    </span>
                                @endif
                                <span class="d-flex flex-column">
                                    <strong>{{ $copier['exchange_name'] }}</strong>
                                    <small>{{ $copier['market_type'] }}</small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <strong>{{ number_format((float) $copier['initial_margin'], 2) }} USDT</strong>
                            <small>Leverage: {{ $copier['leverage'] }}x</small>
                        </td>
                        <td>
                            <span @class([
                                'fw-bold',
                                'is-profit' => $copierPnl > 0,
                                'is-loss' => $copierPnl < 0,
                            ])>
                                {{ $copierPnl > 0 ? '+' : '' }}{{ number_format($copierPnl, 2) }} USDT
                            </span>
                            <small>Cumulative PNL</small>
                        </td>
                        <td>
                            <strong>{{ $copier['started_at'] }}</strong>
                            <small>Active copier</small>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($copiers->hasMorePages())
        <div class="public-copiers-pagination text-center mt-3">
            <button
                type="button"
                class="btn btn-outline-primary btn-sm"
                data-public-copiers-load-more
                data-next-url="{{ $copiers->nextPageUrl() }}">
                Load More
            </button>
        </div>
    @endif
@else
    <div class="public-copiers-empty" role="status" aria-live="polite">
        <div class="public-copiers-empty-icon" aria-hidden="true">
            <i class="fa-solid fa-user-group"></i>
        </div>
        <h4>No active copiers</h4>
        <p>This bot does not currently have any active copiers.</p>
    </div>
@endif
