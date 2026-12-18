import assert from 'node:assert/strict';
import { setTimeout as delay } from 'node:timers/promises';

export async function verifyBlogSilo({ editor, publicPage, data, go, submit, fixture, origin }) {
    const hub = '/crypto-exchanges';
    const pillar = hub + '/fixture-exchange';
    const guide = pillar + '/fixture-connection';
    const save = () => editor.getByRole('button', { name: 'Save', exact: true }).click();

    async function draft(title, slug, cluster, parentId) {
        assert.equal((await go(editor, data.create)).status(), 200);
        const publication = editor.getByLabel('Publication status');
        assert.equal(await publication.inputValue(), '0');
        await editor.locator('#create_slug').fill(title);
        await editor.locator('#articleLang').selectOption('en', { force: true });
        await editor.locator('#articleCategory').selectOption(String(data.category));
        await editor.locator('#show_slug').fill(slug);
        const clusterField = editor.getByLabel('SEO cluster');
        if (cluster) await clusterField.selectOption(cluster);
        if (parentId) {
            const parent = editor.locator('#article-pillar');
            const selectParent = async () => {
                await editor.locator('#article-pillar + .select2 .select2-selection').click();
                await editor.getByRole('option', { name: /Fixture Exchange/ }).click();
                assert.equal(await parent.inputValue(), parentId);
                assert.ok(await clusterField.isDisabled());
                assert.equal(await clusterField.inputValue(), 'crypto-exchanges');
                assert.equal(await clusterField.evaluate(field => new FormData(field.form).has(field.name)), false);
            };
            await clusterField.selectOption('trading-indicators');
            await selectParent();
            await editor.locator('#article-pillar + .select2 .select2-selection__clear').click();
            await editor.keyboard.press('Escape');
            assert.ok(await clusterField.isEnabled());
            assert.equal(await clusterField.inputValue(), 'trading-indicators');
            await selectParent();
        }
        const [response] = await Promise.all([
            editor.waitForResponse(response => response.url() === origin + data.store && response.request().method() === 'POST'),
            save(),
        ]);
        assert.equal(response.status(), 302);
        await editor.waitForURL(origin + data.store + '?lang=en', { waitUntil: 'domcontentloaded' });
        return new URL(await editor.getByRole('link', { name: title, exact: true }).getAttribute('href'), origin).pathname;
    }

    async function setStatus(edit, status, addContent = false) {
        assert.equal((await go(editor, edit)).status(), 200);
        if (addContent) {
            await editor.getByRole('button', { name: 'Source', exact: true }).click();
            await editor.getByLabel('Article content').fill('<p>Disposable SEO publishing test.</p>');
            await editor.locator('textarea[name="short_description"]').fill('Disposable SEO publishing test description.');
        }
        await editor.getByLabel('Publication status').selectOption(status);
        await submit(save, edit.replace(/\/edit$/, ''), edit);
    }

    const pillarEdit = await draft('Fixture Exchange', 'fixture-exchange', 'crypto-exchanges');
    const pillarId = pillarEdit.split('/').at(-2);
    const guideEdit = await draft('Fixture Connection', 'fixture-connection', null, pillarId);

    assert.equal((await go(publicPage, hub)).status(), 200);
    assert.equal(await publicPage.locator(`a[href="${origin + pillar}"]`).count(), 0);
    assert.equal((await go(publicPage, pillar)).status(), 404);
    assert.equal((await go(publicPage, guide)).status(), 404);
    assert.doesNotMatch(await fixture('sitemap'), /fixture-exchange(?:[</])/);

    await setStatus(pillarEdit, '1', true);
    assert.equal((await go(publicPage, pillar)).status(), 200);
    assert.equal(await publicPage.locator(`a[href="${origin + guide}"]`).count(), 0);
    await setStatus(guideEdit, '1', true);

    const sitemap = await fixture('sitemap');
    for (const path of [pillar, guide]) {
        assert.equal(sitemap.split(`<loc>${origin + path}</loc>`).length, 2);
    }
    assert.equal((await go(publicPage, hub)).status(), 200);
    await publicPage.getByRole('link', { name: 'Fixture Exchange' }).click();
    assert.equal(new URL(publicPage.url()).pathname, pillar);
    await delay(1100);
    await publicPage.getByRole('navigation', { name: 'Supporting guides' }).getByRole('link', { name: 'Fixture Connection' }).click();
    assert.equal(await publicPage.locator('link[rel="canonical"]').getAttribute('href'), origin + guide);
    const crumbs = publicPage.getByRole('navigation', { name: 'Breadcrumb' });
    assert.equal(await crumbs.getByRole('link', { name: 'Fixture Exchange' }).getAttribute('href'), origin + pillar);
    assert.equal(await crumbs.getByRole('link', { name: 'Crypto exchange reviews' }).getAttribute('href'), origin + hub);
    const alias = await go(publicPage, '/blog/articles/fixture-connection');
    assert.equal((await alias.request().redirectedFrom().response()).status(), 301);
    assert.equal(new URL(publicPage.url()).pathname, guide);
    const locationAndDate = xml => xml.match(/<loc>[^<]*\/fixture-connection<\/loc>\s*<lastmod>[^<]+<\/lastmod>/)?.[0];
    assert.ok(locationAndDate(sitemap));
    assert.equal(locationAndDate(await fixture('sitemap')), locationAndDate(sitemap), 'Reading a guide must not change lastmod.');

    async function move(edit, cluster) {
        await go(editor, edit);
        await editor.getByText('Move to another cluster', { exact: true }).click();
        await editor.getByLabel('Destination cluster').selectOption(cluster);
        assert.ok((await editor.locator('#move-guide-preview').innerText()).includes('/' + cluster + '/'));
        await submit(save, edit.replace(/\/edit$/, ''), edit);
    }

    async function statusAt(path, status, destination = null) {
        const response = await go(publicPage, path);
        const previous = response.request().redirectedFrom();
        if (destination) {
            assert.equal(response.status(), 200);
            assert.equal(response.url(), origin + destination);
            assert.equal(previous.url(), origin + path);
            assert.equal(previous.redirectedFrom(), null);
            assert.equal((await previous.response()).status(), status);
        } else {
            assert.equal(previous, null);
            assert.equal(response.status(), status, path);
        }
    }

    const movedHub = '/tradingview-automation';
    const movedPillar = movedHub + '/fixture-exchange';
    const movedGuide = movedPillar + '/fixture-connection';
    await move(pillarEdit, 'cryptocurrencies');
    await move(pillarEdit, 'tradingview-automation');
    for (const oldHub of [hub, '/cryptocurrencies']) {
        await statusAt(oldHub + '/fixture-exchange', 301, movedPillar);
        await statusAt(oldHub + '/fixture-exchange/fixture-connection', 301, movedGuide);
        await go(publicPage, oldHub);
        assert.equal(await publicPage.getByRole('link', { name: 'Fixture Exchange', exact: true }).count(), 0);
    }
    await go(publicPage, movedHub);
    await publicPage.getByRole('link', { name: 'Fixture Exchange' }).click();
    await publicPage.getByRole('navigation', { name: 'Supporting guides' }).getByRole('link', { name: 'Fixture Connection' }).click();
    assert.equal(await publicPage.locator('link[rel="canonical"]').getAttribute('href'), origin + movedGuide);
    assert.equal(await crumbs.getByRole('link', { name: 'Fixture Exchange' }).getAttribute('href'), origin + movedPillar);
    assert.equal(await crumbs.getByRole('link', { name: 'TradingView automation guides' }).getAttribute('href'), origin + movedHub);
    const movedSitemap = await fixture('sitemap');
    for (const path of [movedGuide, movedPillar]) assert.ok(movedSitemap.includes('<loc>' + origin + path + '</loc>'));
    assert.ok(!movedSitemap.includes(origin + pillar));
    await setStatus(guideEdit, '0');
    await statusAt(guide, 404);
    await statusAt(movedGuide, 404);
    await setStatus(guideEdit, '1');
    await setStatus(pillarEdit, '0');
    await statusAt(movedPillar, 404);
    await statusAt(movedGuide, 404);
    assert.equal((await go(publicPage, pillar)).status(), 404);
    assert.equal((await go(publicPage, guide)).status(), 404);
    const existingPaths = [hub + '/binance', '/cryptocurrencies/bitcoin/mining', '/trading-indicators/rsi', '/tradingview-automation/how-it-works'];
    const afterUnpublish = await fixture('sitemap');
    assert.doesNotMatch(afterUnpublish, /fixture-exchange(?:[</])/);
    for (const path of existingPaths) {
        assert.equal((await go(publicPage, path)).status(), 200, path);
        assert.equal(await publicPage.locator('link[rel="canonical"]').getAttribute('href'), origin + path);
        assert.ok(afterUnpublish.includes(`<loc>${origin + path}</loc>`), path);
    }
    await move(pillarEdit, 'crypto-exchanges');
    await setStatus(pillarEdit, '1');
    await statusAt(pillar, 200);
    await statusAt(guide, 200);
    await statusAt(movedPillar, 301, pillar);
    await statusAt(movedGuide, 301, guide);
    await statusAt(movedGuide + '?ref=guide', 301, guide + '?ref=guide');

    // This draft fits the current cluster but exceeds the URL limit in the destination.
    const longSlug = 'a'.repeat(255 - pillar.length - 1);
    await draft('Fixture Long Guide', longSlug, null, pillarId);
    await move(pillarEdit, 'tradingview-automation');
    await editor.getByText('Guide URL unavailable: ' + movedPillar + '/' + longSlug, { exact: true }).first().waitFor();
    await statusAt(pillar, 200);
    await statusAt(guide, 200);
    await statusAt(movedGuide, 301, guide);

    const conflict = await draft('Fixture RSI', 'rsi', 'crypto-exchanges');
    await move(conflict, 'trading-indicators');
    await editor.getByText('Guide URL unavailable: /trading-indicators/rsi', { exact: true }).first().waitFor();
    await statusAt('/trading-indicators/rsi', 200);
    console.log('Verified publishing, cluster moves, conflicts, redirects, breadcrumbs, sitemap and draft visibility.');
}
