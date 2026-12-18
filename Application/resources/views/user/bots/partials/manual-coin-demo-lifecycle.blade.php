<section class="mt-4" aria-labelledby="manualCoinDemoTitle" data-manual-demo-workspace>
    <h5 id="manualCoinDemoTitle">DEMO trading</h5>
    <p>{{ $manualCoinDemoEnabled ? 'Operator access enabled. Every submission requires fresh exchange checks and your explicit authorization.' : 'New order submission is disabled. Existing orders can still be reconciled.' }} LIVE trading is disabled.</p>
    <p class="small">A submitted or acknowledged order is pending exchange reconciliation. A timeout can still have filled; use Reconcile and never submit a replacement.</p>
    <div data-manual-demo-result role="status" aria-live="polite"></div>
    @if($manualCoinDemoEnabled)
    <form data-demo-stage class="d-flex flex-wrap gap-2 mb-3">
        <label>Allocation
            <select class="form-select" name="allocation_id" required>
                @foreach($manualCoinTargets as $allocation)
                    @if($allocation->enabled && in_array((int) $allocation->exchange_api_key_id, $manualCoinDemoPolicy['account_ids'], true))
                    <option value="{{ $allocation->id }}" data-stage-url="{{ route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation]) }}">{{ $allocation->symbol }} · {{ $allocation->exchangeApiKey?->exchange?->name }} · Account #{{ $allocation->exchange_api_key_id }}</option>
                    @endif
                @endforeach
            </select>
        </label>
        <label>Action<select class="form-select" name="action"><option value="open_long">OPEN Long</option><option value="open_short">OPEN Short</option><option value="scale_in">Scale-In</option><option value="close">CLOSE</option><option value="reverse">REVERSE: close first</option></select></label>
        <label>Existing position<select class="form-select" name="position_id"><option value="">None (OPEN)</option>
            @foreach($manualCoinPositions->whereNull('price_exit') as $position)
            <option value="{{ $position->id }}">#{{ $position->id }} · {{ $position->execution_symbol }} · Account #{{ $position->execution_exchange_api_key_id }} · {{ $position->type }}</option>
            @endforeach
        </select></label>
        <button class="btn btn-outline-primary align-self-end" type="submit">Stage for review</button>
    </form>
    @endif
    <div class="table-responsive"><table class="table"><thead><tr><th>Intent</th><th>Symbol / account</th><th>Action</th><th>Execution state</th><th>Actions</th></tr></thead><tbody>
    @forelse($manualCoinIntents as $intent)
        @php($execution = $manualCoinExecutions->get($intent->id))
        <tr><td>#{{ $intent->id }}</td><td>{{ $intent->symbol }} / #{{ $intent->exchange_api_key_id }}</td><td>{{ $intent->action }}</td>
            <td>{{ $execution?->status ?? $intent->status }}@if($execution)<br><small>Verified quantity: {{ $execution->accounted_quantity }}</small>@endif</td>
            <td>
                @if($intent->status === 'prepared' && $manualCoinDemoEnabled)
                <form data-demo-action action="{{ route('user.bots.manual-coin-trade-intents.demo-execute', [$bot, $intent]) }}">
                    <label class="d-block"><input type="checkbox" name="authorize_demo_post" value="1" required> Authorize this DEMO order</label>
                    <button class="btn btn-sm btn-warning" type="submit">Submit once to DEMO</button>
                </form>
                <form data-demo-action data-method="DELETE" action="{{ route('user.bots.manual-coin-trade-intents.cancel', [$bot, $intent]) }}"><button class="btn btn-sm btn-outline-secondary" type="submit">Cancel unsubmitted intent</button></form>
                @elseif($execution)
                <form data-demo-action action="{{ route('user.bots.manual-coin-trade-intents.demo-reconcile', [$bot, $intent]) }}"><button class="btn btn-sm btn-outline-primary" type="submit">Reconcile</button></form>
                @endif
                @if($intent->action === 'reverse' && $execution && $manualCoinDemoEnabled)
                <form data-demo-action action="{{ route('user.bots.manual-coin-trade-intents.demo-reversal-open', [$bot, $intent]) }}">
                    <label class="d-block"><input type="checkbox" name="authorize_demo_post" value="1" required> Authorize opposite DEMO OPEN after verified flat</label>
                    <button class="btn btn-sm btn-warning" type="submit">Verify CLOSE and open opposite</button>
                </form>
                @endif
            </td></tr>
    @empty<tr><td colspan="5">No staged or submitted DEMO trades.</td></tr>@endforelse
    </tbody></table></div>
    <h6>Verified positions and history</h6>
    <div class="table-responsive"><table class="table"><thead><tr><th>Position</th><th>Symbol / account</th><th>Direction</th><th>Remaining base quantity</th><th>Average entry</th><th>Exit</th><th>Realized P&amp;L incl. booked fees / funding (USDT)</th></tr></thead><tbody>
    @forelse($manualCoinPositions as $position)
        <tr><td>#{{ $position->id }}</td><td>{{ $position->execution_symbol }} / #{{ $position->execution_exchange_api_key_id }}</td><td>{{ $position->type }}</td><td>{{ $position->contracts }}</td><td>{{ $position->price_entry }}</td><td>{{ $position->price_exit ?? 'Open' }}</td><td>{{ $position->pnl }}@if($position->close_status === 'pending_sync') · funding pending reconciliation @endif</td></tr>
    @empty<tr><td colspan="7">No authenticated fills booked.</td></tr>@endforelse
    </tbody></table></div>
    @include('user.bots.partials.manual-coin-position-protection')
</section>
<script>
(() => {
    const root = document.querySelector('[data-manual-demo-workspace]');
    if (!root) return;
    const status = root.querySelector('[data-manual-demo-result]');
    const csrf = @json(csrf_token());
    root.querySelectorAll('form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type=submit]');
        if (button.disabled || !form.reportValidity()) return;
        button.disabled = true;
        const payload = Object.fromEntries(new FormData(form));
        let url = form.action;
        if (form.matches('[data-demo-stage]')) {
            url = form.querySelector('[name=allocation_id]').selectedOptions[0]?.dataset.stageUrl;
            if (!url || !window.crypto?.randomUUID) { status.textContent = 'Secure request identity unavailable.'; button.disabled = false; return; }
            payload.idempotency_key = form.dataset.requestId ||= crypto.randomUUID();
            if (!payload.position_id) delete payload.position_id;
        }
        status.textContent = 'Processing. An exchange acknowledgement is not a verified fill…';
        try {
            const response = await fetch(url, { method: form.dataset.method || 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(payload) });
            const result = await response.json();
            if (!response.ok) { status.textContent = result.message || 'Request blocked. Reconcile any submitted order before taking another action.'; return; }
            status.textContent = result.position_accounted === false ? 'Submitted once; awaiting authenticated reconciliation. No position booked from this acknowledgement.' : (result.status || 'Staged for review.') + '. Reloading…';
            window.location.reload();
        } catch (_) {
            status.textContent = 'Outcome unknown. Reload and reconcile the existing intent; do not submit a replacement.';
        } finally { button.disabled = false; }
    }));
})();
</script>
