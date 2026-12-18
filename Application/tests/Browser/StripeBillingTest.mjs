import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

export async function verifyStripeBilling({ page, data, go, fixture, origin, scratch, token }) {
    const day = 86400;
    const start = Math.floor(Date.now() / 1000);
    const trialEnd = start + 7 * day;
    const firstPeriodEnd = trialEnd + 30 * day;
    const secondPeriodEnd = firstPeriodEnd + 30 * day;
    const statePath = join(scratch, 'stripe-state.json');
    const state = { now: start, invoices: {} };
    const save = () => writeFile(statePath, JSON.stringify(state));
    const snapshot = () => fixture('billing');
    const sqlDate = seconds => new Date(seconds * 1000).toISOString().slice(0, 19).replace('T', ' ');
    async function deliver(type, object, id = type) {
        const body = JSON.stringify({ id: 'evt_' + id, object: 'event', type, data: { object } });
        const timestamp = Math.floor(Date.now() / 1000);
        const signature = createHmac('sha256', 'whsec_' + token).update(timestamp + '.' + body).digest('hex');
        const response = await fixture('request', {
            path: data.webhook, method: 'POST', body,
            headers: { 'content-type': 'application/json', 'stripe-signature': `t=${timestamp},v1=${signature}` },
        });
        assert.equal(response.status, 200, type + ' ' + Buffer.from(response.body, 'base64').toString('utf8'));
    }
    async function checkBotAccess(expected) {
        const response = await go(page, data.bots);
        assert.equal(response.status(), 200, 'Bot access page');
        assert.equal(new URL(page.url()).pathname, expected ? data.bots : data.pricing);
    }
    async function showSubscription(label) {
        assert.equal((await go(page, data.subscription)).status(), 200);
        assert.equal(new URL(page.url()).pathname, data.subscription, 'Expected to reach My Subscription');
        const details = await page.locator('.settings-box-body').innerText();
        assert.match(details, new RegExp(label), 'Expected subscription date label in ' + details);
    }
    function invoice(id, billingReason, amount, paid = true) {
        return {
            id, object: 'invoice', subscription: data.ids.subscription, customer: data.ids.customer,
            status: paid ? 'paid' : 'open', paid, billing_reason: billingReason, created: state.now,
            subtotal_excluding_tax: amount, total: amount, amount_paid: paid ? amount : 0, amount_due: amount,
            currency: 'usd', status_transitions: { paid_at: paid ? state.now : null },
        };
    }
    const selectPlan = page.locator('form[action="' + origin + data.subscribe + '"] .plan-action-confirm');
    async function startCheckout(trialDays) {
        assert.equal(Number(await selectPlan.getAttribute('data-plan-trial-days')), trialDays);
        await selectPlan.click();
        const [selected] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && response.url() === origin + data.subscribe),
            page.locator('#planActionConfirmSubmit').click(),
        ]);
        assert.equal(selected.status(), 302, 'Pricing should create a checkout and redirect');
        await page.waitForURL('**/user/checkout/*', { waitUntil: 'domcontentloaded' });
    }
    async function submitCheckout(buttonLabel) {
        const form = page.locator('#checkoutForm');
        for (const [name, value] of Object.entries({ address_1: '1 Fixture Street', city: 'Manila', state: 'Metro Manila', zip: '1000' })) {
            await form.locator('[name="' + name + '"]').fill(value);
        }
        await form.locator('[name="country"]').selectOption(String(data.countryId));
        assert.equal(await form.locator('#stripe_checkout').isChecked(), true);
        const [checkout] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && response.url().endsWith('/proccess')),
            page.getByRole('button', { name: buttonLabel, exact: true }).click(),
        ]);
        assert.equal(checkout.status(), 302);
        assert.equal(await checkout.headerValue('location'), origin + '/__qa/stripe-checkout',
            'The checkout form should redirect to the simulated hosted page');
        await page.getByRole('heading', { name: 'Simulated Stripe Checkout' }).waitFor();
        return JSON.parse(await readFile(join(scratch, 'stripe-checkout.json'), 'utf8'));
    }

    await save();
    assert.equal((await go(page, data.login + '?return_to=' + encodeURIComponent(origin + data.pricing))).status(), 200);
    await page.locator('input[name="email"]').fill(data.email);
    await page.locator('input[name="password"]').fill(token);
    await page.getByRole('button', { name: 'Sign In', exact: true }).click();
    await page.waitForURL(origin + data.pricing);
    await checkBotAccess(false);
    await startCheckout(7);
    const firstBill = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' })
        .format(new Date(trialEnd * 1000));
    const trialTerms = page.getByText(/7-day trial starts with/);
    assert.match(await trialTerms.innerText(), /\$0\.00 due today/);
    assert.ok((await trialTerms.innerText()).includes(firstBill));
    const checkoutRequest = await submitCheckout('Continue to Stripe');
    assert.equal(checkoutRequest.mode, 'subscription');
    assert.equal(Number(checkoutRequest.subscription_data.trial_period_days), 7);
    assert.equal(checkoutRequest.payment_method_collection, 'always');
    assert.equal(checkoutRequest.line_items[0].price, data.ids.price);
    assert.equal((await snapshot()).subscriptions.length, 0);
    console.log('PASS trial checkout displayed $0.00 due today and the first bill date, and requested a seven-day Stripe trial');

    const zeroInvoice = invoice('in_pslab_trial', 'subscription_create', 0);
    state.invoices[zeroInvoice.id] = zeroInvoice;
    state.subscription = {
        object: 'subscription', id: data.ids.subscription, customer: data.ids.customer, status: 'trialing',
        metadata: checkoutRequest.metadata, default_payment_method: data.ids.card, latest_invoice: zeroInvoice.id,
        trial_start: start, trial_end: trialEnd, current_period_start: start, current_period_end: trialEnd,
        items: { object: 'list', data: [{ id: 'si_pslab_browser', price: { id: data.ids.price } }] },
    };
    state.checkout = {
        id: data.ids.session, object: 'checkout.session', mode: 'subscription', status: 'complete',
        subscription: data.ids.subscription, customer: data.ids.customer, metadata: checkoutRequest.metadata, invoice: zeroInvoice.id,
    };
    await save();
    await deliver('checkout.session.completed', state.checkout);
    const returned = await go(page, data.checkoutReturn);
    assert.equal(returned.status(), 200);
    assert.match(new URL(page.url()).pathname, /\/subscription\/success\//);
    const trial = await snapshot();
    assert.equal(trial.claims, 1);
    assert.equal(trial.subscriptions.length, 1);
    assert.equal(trial.subscriptions[0].stripe_status, 'trialing');
    assert.equal(trial.subscriptions[0].stripe_trial_end_at, sqlDate(trialEnd));
    assert.deepEqual(trial.transactions, [{ status: 2, total: 0, trial_days: 7, stripe_invoice_id: zeroInvoice.id }]);
    await showSubscription('Trial ends');
    await checkBotAccess(true);

    state.now = trialEnd;
    const firstPaid = invoice('in_pslab_first_paid', 'subscription_cycle', 2400);
    state.invoices[firstPaid.id] = firstPaid;
    Object.assign(state.subscription, { status: 'active', current_period_start: trialEnd, current_period_end: firstPeriodEnd, latest_invoice: firstPaid.id });
    await save();
    await deliver('invoice.paid', firstPaid, 'first_paid');
    const paid = await snapshot();
    await deliver('invoice.paid', firstPaid, 'first_paid');
    assert.deepEqual(await snapshot(), paid);
    assert.equal(paid.subscriptions[0].id, trial.subscriptions[0].id);
    assert.equal(paid.subscriptions[0].stripe_status, 'active');
    assert.equal(paid.subscriptions[0].current_period_end_at, sqlDate(firstPeriodEnd));
    assert.deepEqual(paid.transactions.slice(1), [{ status: 2, total: 24, trial_days: 0, stripe_invoice_id: firstPaid.id }]);
    await checkBotAccess(true);
    console.log('PASS first paid invoice reused the trial subscription and replaying it recorded only one paid transaction');

    state.now = firstPeriodEnd;
    const failed = invoice('in_pslab_renewal', 'subscription_cycle', 2400, false);
    state.invoices[failed.id] = failed;
    Object.assign(state.subscription, { status: 'past_due', current_period_start: firstPeriodEnd, current_period_end: secondPeriodEnd, latest_invoice: failed.id });
    await save();
    await deliver('invoice.payment_failed', failed);
    await showSubscription('Grace period ends');
    await checkBotAccess(true);
    const overdue = await snapshot();
    assert.equal(overdue.subscriptions[0].stripe_status, 'past_due');
    const graceEnd = Date.parse(overdue.subscriptions[0].grace_ends_at.replace(' ', 'T') + 'Z') / 1000;
    assert.ok(graceEnd > firstPeriodEnd && graceEnd < secondPeriodEnd);
    assert.deepEqual(overdue.transactions, paid.transactions);
    state.now = graceEnd;
    await save();
    await showSubscription('Access expired on');
    await checkBotAccess(false);

    state.now = graceEnd + 60;
    const recovered = invoice(failed.id, 'subscription_cycle', 2400);
    recovered.created = failed.created;
    state.invoices[recovered.id] = recovered;
    state.subscription.status = 'active';
    await save();
    await deliver('invoice.paid', recovered, 'recovered_renewal');
    await checkBotAccess(true);
    const restored = await snapshot();
    assert.equal(restored.subscriptions[0].grace_ends_at, null);
    assert.equal(restored.subscriptions[0].expired_at, null);
    assert.deepEqual(restored.transactions.slice(2), [{ status: 2, total: 24, trial_days: 0, stripe_invoice_id: recovered.id }]);
    console.log('PASS failed renewal preserved access during grace, blocked it at the deadline, and restored it after payment');

    assert.equal((await go(page, data.billing)).status(), 200);
    const billingErrors = await page.locator('.billing-center .alert-danger').allTextContents();
    assert.deepEqual(billingErrors.map(error => error.trim()).filter(Boolean), [], 'Billing Center should load the simulated card and invoices');
    const cancelButton = page.locator('form[action="' + origin + data.cancel + '"]').getByRole('button', { name: /cancel subscription/i });
    const cancellations = [];
    const confirmCancellation = async dialog => {
        cancellations.push(dialog.type());
        await dialog.accept();
    };
    page.on('dialog', confirmCancellation);
    const [cancellation] = await Promise.all([
        page.waitForResponse(response => new URL(response.url()).pathname === data.cancel && response.request().method() === 'POST')
            .catch(error => { throw new Error('Cancellation POST missing after dialogs: ' + cancellations.join(', '), { cause: error }); }),
        cancelButton.click(),
    ]).finally(() => page.off('dialog', confirmCancellation));
    assert.ok(cancellations.includes('confirm'), 'The cancel action should ask for confirmation');
    assert.equal(cancellation.status(), 302);
    await page.waitForURL(origin + data.billing);
    assert.equal((await snapshot()).subscriptions[0].cancel_at_period_end, 1);
    Object.assign(state.subscription, JSON.parse(await readFile(statePath, 'utf8')).subscription);
    state.now = secondPeriodEnd - 1;
    await save();
    await checkBotAccess(true);
    state.now = secondPeriodEnd;
    Object.assign(state.subscription, { status: 'canceled', ended_at: secondPeriodEnd });
    await save();
    await deliver('customer.subscription.deleted', state.subscription);
    const canceled = await snapshot();
    assert.equal(canceled.subscriptions[0].stripe_status, 'canceled');
    assert.equal(canceled.subscriptions[0].expired_at, sqlDate(secondPeriodEnd));
    assert.deepEqual(canceled.transactions, restored.transactions);
    await checkBotAccess(false);
    console.log('PASS scheduled cancellation kept access until period end and removed it when Stripe ended the subscription');

    await startCheckout(0);
    assert.equal(await trialTerms.count(), 0);
    assert.match(await page.locator('.total').filter({ hasText: 'Total' }).last().innerText(), /\$24\.00/);
    const resubscribeRequest = await submitCheckout('Pay Now');
    assert.equal(resubscribeRequest.subscription_data?.trial_period_days, undefined);
    assert.equal(resubscribeRequest.line_items[0].price, data.ids.price);
    assert.equal((await snapshot()).claims, 1);
    console.log('PASS resubscription form displayed the regular price and requested no second trial');
}
