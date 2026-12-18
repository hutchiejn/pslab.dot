import assert from 'node:assert/strict';

export async function verifyAdminPlanCrud({ page, data, go, submit, origin, ciHeaders }) {
    const name = 'Browser CRUD plan';
    const updatedName = 'Browser CRUD plan updated';
    const summary = 'Plan saved by the isolated CRUD check.';
    const patchedSummary = 'Description saved by PATCH.';
    const form = page.locator('#vironeer-submited-form');
    const nameInput = form.locator('[name="name"]');
    const description = form.locator('[name="short_description"]');
    const save = page.getByRole('button', { name: 'Save', exact: true });
    const row = title => page.locator('#monthly tr').filter({ hasText: title });
    const pathOf = url => new URL(url, origin).pathname;

    async function request(method, path, fields = null) {
        const url = new URL(path, origin).href;
        if (ciHeaders) {
            // The fixture responds over loopback; preserve browser cookies but inspect the raw redirect.
            assert.equal(new URL(url).origin, origin);
            const response = await page.request.fetch(url, {
                method, maxRedirects: 0,
                headers: { ...ciHeaders, referer: page.url(), ...(fields ? { 'content-type': 'application/x-www-form-urlencoded' } : {}) },
                ...(fields ? { data: new URLSearchParams(fields).toString() } : {}),
            });
            return { status: () => response.status(), headerValue: name => response.headers()[name] };
        }
        const [response] = await Promise.all([
            page.waitForResponse(result => result.url() === url && result.request().method() === method),
            page.evaluate(async ({ url, method, fields }) => {
                await fetch(url, { method, redirect: 'manual', body: fields && new URLSearchParams(fields) });
            }, { url, method, fields }),
        ]);
        return response;
    }

    assert.equal(pathOf(await form.getAttribute('action')), data.index);
    await nameInput.fill(name);
    await description.fill(summary);
    await form.locator('[name="interval"]').selectOption({ label: 'Monthly' });
    await form.locator('[name="is_free"]').check();

    await submit(() => save.click(), data.index, data.create);
    await page.getByText('The scripts field is required.', { exact: true }).waitFor();
    assert.equal((await go(page, data.index)).status(), 200);
    assert.equal(await row(name).count(), 0, 'A rejected POST must not create a plan.');

    assert.equal((await go(page, data.create)).status(), 200);
    await nameInput.fill(name);
    await description.fill(summary);
    await form.locator('[name="interval"]').selectOption({ label: 'Monthly' });
    await form.locator('[name="is_free"]').check();
    await form.locator('[name="scripts[]"]').selectOption({ label: 'Fixture strategy' });
    await submit(() => save.click(), data.index, data.index);
    const edit = pathOf(await row(name).locator('a.text-dark').getAttribute('href'));
    assert.equal((await go(page, edit)).status(), 200);
    assert.equal(await nameInput.inputValue(), name);
    assert.equal(await description.inputValue(), summary);
    assert.equal(await form.locator('[name="is_free"]').isChecked(), true);
    console.log('PASS POST rejected an incomplete plan and created a valid plan that GET reopened.');

    const update = pathOf(await form.getAttribute('action'));
    assert.equal(await form.locator('[name="_method"]').inputValue(), 'PUT');
    await nameInput.fill(updatedName);
    await submit(() => save.click(), update, edit);
    assert.equal((await go(page, edit)).status(), 200);
    assert.equal(await nameInput.inputValue(), updatedName);

    await description.fill(patchedSummary);
    const fields = await form.evaluate(element => {
        const data = new FormData(element);
        data.delete('_method');
        return Array.from(data.entries());
    });
    const patched = await request('PATCH', update, fields);
    assert.equal(patched.status(), 302);
    assert.equal(pathOf(await patched.headerValue('location')), edit);
    assert.equal((await go(page, edit)).status(), 200);
    assert.equal(await nameInput.inputValue(), updatedName);
    assert.equal(await description.inputValue(), patchedSummary);

    assert.equal((await request('HEAD', edit)).status(), 200);
    const options = await request('OPTIONS', update);
    assert.equal(options.status(), 200);
    const allowed = new Set((await options.headerValue('allow')).split(/,\s*/));
    for (const method of ['PUT', 'PATCH', 'DELETE']) assert.ok(allowed.has(method), method);
    assert.equal(allowed.has('POST'), false);
    assert.equal((await request('POST', update)).status(), 405);
    console.log('PASS PUT and PATCH persisted changes, HEAD succeeded, and OPTIONS and 405 matched the plan routes.');

    assert.equal((await go(page, data.index)).status(), 200);
    const created = row(updatedName);
    const subscribed = row(data.plan);
    const csrf = await subscribed.locator('form [name="_token"]').inputValue();

    async function openDeleteDialog(planRow, path) {
        const deleteForm = planRow.locator('form');
        assert.equal(pathOf(await deleteForm.getAttribute('action')), path);
        assert.equal(await deleteForm.locator('[name="_method"]').inputValue(), 'DELETE');
        const menu = planRow.locator('[data-bs-toggle="dropdown"]');
        await menu.click();
        await planRow.locator('.vironeer-able-to-delete').click();
        await page.getByRole('dialog', { name: 'Are you sure?' }).waitFor();
    }

    async function confirmDelete(path) {
        await Promise.all([
            page.waitForEvent('framenavigated', frame => frame === page.mainFrame() && frame.url() === origin + data.index),
            submit(() => page.getByRole('button', { name: 'Yes, delete it!' }).click(), path, data.index),
        ]);
        await page.waitForLoadState('domcontentloaded');
    }

    await openDeleteDialog(subscribed, data.update);
    await confirmDelete(data.update);
    assert.equal(await subscribed.count(), 1);
    assert.equal((await go(page, data.edit)).status(), 200);
    assert.equal(await nameInput.inputValue(), data.plan);
    assert.equal((await go(page, data.index)).status(), 200);

    await openDeleteDialog(created, update);
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await page.getByRole('dialog', { name: 'Are you sure?' }).waitFor({ state: 'hidden' });
    assert.equal((await go(page, edit)).status(), 200, 'Cancel must keep the plan.');
    assert.equal((await go(page, data.index)).status(), 200);

    await openDeleteDialog(created, update);
    await confirmDelete(update);
    assert.equal(await created.count(), 0);
    assert.equal(await subscribed.count(), 1);
    assert.equal(await row(data.control).count(), 1);
    assert.equal((await request('DELETE', update, [['_token', csrf]])).status(), 404);
    assert.equal((await go(page, edit)).status(), 404);
    console.log('PASS Cancel kept the plan, Confirm removed it, and the subscribed plan was protected.');
}
