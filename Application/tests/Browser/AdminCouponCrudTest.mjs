import assert from 'node:assert/strict';

export async function verifyCouponCrud({ page, buyer, data, go, submit, origin, token }) {
    const { index, create } = data.coupons;
    const code = 'BROWSER25';
    const expiry = days => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 16);
    const initialExpiry = expiry(2);
    const revisedExpiry = expiry(3);
    const form = page.locator('#vironeer-submited-form');
    const input = name => form.locator(`[name="${name}"]`);
    const save = page.getByRole('button', { name: 'Save', exact: true });
    const coupon = page.locator('#datatable tr').filter({ hasText: code });
    const pathOf = url => new URL(url, origin).pathname;

    async function submitAndReload(tab, action, path, back) {
        const [, response] = await Promise.all([
            tab.waitForEvent('framenavigated', frame => frame === tab.mainFrame() && frame.url() === origin + back),
            submit(action, path, back, tab),
        ]);
        await tab.waitForLoadState('domcontentloaded');
        return new URLSearchParams(response.request().postData());
    }

    async function fillCreate(value) {
        await input('code').fill(value);
        await input('percentage').fill('25');
        await input('limit').fill('1');
        await input('plan').selectOption('0');
        await input('action_type').selectOption('0');
        await input('expiry_at').fill(initialExpiry);
    }

    await fillCreate('AB');
    const rejectedCreate = await submitAndReload(page, () => save.click(), index, create);
    assert.equal(rejectedCreate.get('code'), 'AB');
    assert.equal((await go(page, index)).status(), 200);
    assert.equal(await page.getByText('AB', { exact: true }).count(), 0);

    assert.equal((await go(page, create)).status(), 200);
    await fillCreate(code.toLowerCase());
    await submit(() => save.click(), index, index);
    await coupon.getByText('25% OFF', { exact: true }).waitFor();
    const edit = pathOf(await coupon.locator('a.dropdown-item').getAttribute('href'));
    assert.equal((await go(page, edit)).status(), 200);
    assert.equal(await input('code').inputValue(), code);
    assert.equal(await input('limit').inputValue(), '1');
    assert.equal(await input('expiry_at').inputValue(), initialExpiry);

    const update = pathOf(await form.getAttribute('action'));
    await input('limit').fill('2');
    const pastExpiry = expiry(-1);
    await input('expiry_at').fill(pastExpiry);
    const rejectedUpdate = await submitAndReload(page, () => save.click(), update, edit);
    assert.equal(rejectedUpdate.get('expiry_at'), pastExpiry);
    assert.equal(rejectedUpdate.get('limit'), '2');
    assert.equal(await input('limit').inputValue(), '1');
    assert.equal(await input('expiry_at').inputValue(), initialExpiry);

    await input('limit').fill('2');
    await input('expiry_at').fill(revisedExpiry);
    await submitAndReload(page, () => save.click(), update, edit);
    assert.equal(await input('limit').inputValue(), '2');
    assert.equal(await input('expiry_at').inputValue(), revisedExpiry);
    console.log('PASS Coupon creation and updates persisted, and a short code and past expiry were rejected.');

    const customer = data.buyer;
    const returnTo = encodeURIComponent(origin + customer.pricing);
    assert.equal((await go(buyer, customer.login + '?return_to=' + returnTo)).status(), 200);
    await buyer.locator('[name="email"]').fill(customer.email);
    await buyer.locator('[name="password"]').fill(token);
    await buyer.getByRole('button', { name: 'Sign In', exact: true }).click();
    await buyer.waitForURL(origin + customer.pricing);
    await buyer.locator('form[action="' + origin + customer.subscribe + '"]').getByRole('button', { name: /trial/i }).click();
    await buyer.locator('#planActionConfirmModal').getByRole('button', { name: /trial/i }).click();
    await buyer.waitForURL('**/user/checkout/*', { waitUntil: 'domcontentloaded' });
    const checkout = pathOf(buyer.url());
    const couponInput = buyer.locator('[name="coupon_code"]');
    const applyForm = buyer.locator('form').filter({ has: couponInput });
    const apply = pathOf(await applyForm.getAttribute('action'));
    const total = buyer.locator('.total span').last();
    const originalTotal = await total.innerText();
    assert.match(originalTotal, /24\.00/);

    await couponInput.fill(code);
    await submitAndReload(buyer, () => applyForm.getByRole('button', { name: 'Apply', exact: true }).click(), apply, checkout);
    assert.match(await total.innerText(), /18\.00/);
    const removeForm = buyer.locator('form[action$="/coupon/remove"]');
    const remove = pathOf(await removeForm.getAttribute('action'));
    await submitAndReload(buyer, () => removeForm.evaluate(element => element.requestSubmit()), remove, checkout);
    assert.equal(await total.innerText(), originalTotal);

    assert.equal((await go(page, index)).status(), 200);
    await coupon.locator('[data-bs-toggle="dropdown"]').click();
    await coupon.locator('.vironeer-able-to-delete').click();
    await submitAndReload(page, () => page.getByRole('button', { name: 'Yes, delete it!' }).click(), update, index);
    assert.equal(await coupon.count(), 0);
    assert.equal((await go(page, edit)).status(), 404);

    await couponInput.fill(code);
    const rejectedCoupon = await submitAndReload(buyer, () => applyForm.getByRole('button', { name: 'Apply', exact: true }).click(), apply, checkout);
    assert.equal(rejectedCoupon.get('coupon_code'), code);
    await couponInput.waitFor();
    assert.equal(await removeForm.count(), 0);
    assert.equal(await total.innerText(), originalTotal);
    console.log('PASS Checkout applied and removed the discount, then rejected the coupon after deletion.');
}
