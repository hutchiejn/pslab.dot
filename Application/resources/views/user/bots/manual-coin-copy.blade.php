@extends('user.layouts.app')
@section('title', 'DEMO Coin Copy - ' . $bot->name)
@section('back', route('user.bots.show', $bot))
@section('content')
<div class="bot-ui" data-coin-copy>
    <h4>DEMO coin-matched Copy Trading</h4>
    <p>{{ $bot->name }} · {{ $bot->symbol }} · {{ $bot->exchangeApiKey?->exchange?->name }} · Account #{{ $bot->exchange_api_key_id }}</p>
    <p>Authorization: {{ $grant?->enabled ? 'Enabled' : 'Disabled' }}. Only authenticated settled parent trades can create follower deliveries. Each follower uses its own allocation and exchange fills. LIVE is disabled.</p>
    <div role="status" aria-live="polite" data-copy-status></div>
    <form action="{{ route('user.bots.manual-coin-copy.update', $bot) }}" class="d-flex flex-wrap gap-3 mb-4">
        <label>Margin per OPEN / Scale-In (USDT)<input class="form-control" inputmode="decimal" name="margin_amount" value="{{ $allocation?->margin_amount ?? $copier->initial_margin }}"></label>
        <label>Leverage<input class="form-control" type="number" name="leverage" min="1" max="125" value="{{ $allocation?->leverage ?? $bot->leverage }}"></label>
        <label>Operation<select class="form-select" name="operation"><option value="configure">Authorize / change allocation</option><option value="disable">Disable new copied orders</option></select></label>
        <label><input type="checkbox" name="cross_exchange_authorized" value="1" @checked($grant?->cross_exchange_authorized)> Permit cross-exchange copying (parent permission is also required)</label>
        <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize automatic DEMO OPEN, Scale-In and position-specific CLOSE from verified parent trades, including the separate legs of reversal</label>
        <button class="btn btn-warning" type="submit">Apply authorization</button>
    </form>
    <p class="small">A pending or blocked delivery has no guaranteed fill. Process / reconcile uses the original order identity and never resends an uncertain order. Disable stops new submissions; reconcile existing orders afterward.</p>
    <div class="table-responsive"><table class="table"><thead><tr><th>Delivery</th><th>Action</th><th>State</th><th>Recovery</th></tr></thead><tbody>
    @forelse($deliveries as $delivery)
        <tr><td>#{{ $delivery->id }}</td><td>{{ $delivery->action }}</td><td>{{ $delivery->status }} @if($delivery->failure_code)· {{ $delivery->failure_code }}@endif</td><td>
            <form action="{{ route('user.bots.manual-coin-copy.update', $bot) }}"><input type="hidden" name="operation" value="process"><input type="hidden" name="delivery_id" value="{{ $delivery->id }}">
                <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize processing this delivery</label><button type="submit" class="btn btn-sm btn-outline-primary">Process / reconcile</button>
            </form></td></tr>
    @empty<tr><td colspan="4">No settled parent deliveries.</td></tr>@endforelse
    </tbody></table></div>
    <h5>Independent follower positions</h5>
    <div class="table-responsive"><table class="table"><thead><tr><th>Position / symbol / account</th><th>Direction</th><th>Remaining quantity</th><th>Average entry</th><th>Exit</th><th>Realized P&amp;L incl. booked fees/funding (USDT)</th></tr></thead><tbody>
    @forelse($positions as $position)<tr><td>#{{ $position->id }} · {{ $position->execution_symbol }} / #{{ $position->execution_exchange_api_key_id }}</td><td>{{ $position->type }}</td><td>{{ $position->contracts }}</td><td>{{ $position->price_entry }}</td><td>{{ $position->price_exit ?? 'Open' }}</td><td>{{ $position->pnl }}</td></tr>
    @empty<tr><td colspan="6">No authenticated follower fills.</td></tr>@endforelse
    </tbody></table></div>
    <h5>Close your follower position</h5>
    <p class="small">An owner-authorized CLOSE reduces only your verified follower position. It works while copying is paused. Repeated requests reconcile the same order; an uncertain outcome must never be replaced.</p>
    @foreach($positions->whereNull('price_exit') as $position)
    <form action="{{ route('user.bots.manual-coin-copy.update', $bot) }}" data-owner-exit class="d-flex flex-wrap gap-2 mb-3">
        <input type="hidden" name="operation" value="close_position"><input type="hidden" name="position_id" value="{{ $position->id }}">
        @if($ownerExits->has($position->id))<input type="hidden" name="idempotency_key" value="{{ $ownerExits->get($position->id)->request_id }}">@endif
        <span>#{{ $position->id }} · {{ $position->execution_symbol }} / Account #{{ $position->execution_exchange_api_key_id }}</span>
        <label><input type="checkbox" name="authorize_demo_copy" value="1" required> Authorize one reduce-only DEMO CLOSE of this position</label>
        <button class="btn btn-sm btn-warning" type="submit">CLOSE / reconcile</button>
    </form>
    @endforeach
    @include('user.bots.partials.manual-coin-position-protection', ['manualCoinPositions' => $positions, 'manualCoinProtections' => $protections])
</div>
<script>
(() => {
    const root = document.querySelector('[data-coin-copy]');
    const status = root.querySelector('[data-copy-status]');
    root.querySelectorAll('form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.disabled || !form.reportValidity()) return;
        button.disabled = true;
        status.textContent = 'Processing; an acknowledgement is not a verified fill…';
        try {
            const payload = Object.fromEntries(new FormData(form));
            if (form.matches('[data-owner-exit]')) {
                if (!payload.idempotency_key && !window.crypto?.randomUUID) throw new Error('Secure request identity unavailable.');
                payload.idempotency_key ||= form.dataset.requestId ||= crypto.randomUUID();
            }
            const response = await fetch(form.action, { method: 'POST', credentials: 'same-origin', headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())
            }, body: JSON.stringify(payload) });
            const result = await response.json();
            status.textContent = result.message || result.status || 'Request processed.';
            if (response.ok) window.location.reload();
        } catch (_) { status.textContent = 'Outcome unknown. Reconcile the existing delivery before taking another action.'; }
        finally { button.disabled = false; }
    }));
})();
</script>
@endsection
