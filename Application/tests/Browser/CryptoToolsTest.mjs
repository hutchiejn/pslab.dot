import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';

// Read-only browser regression against the local development site.
const origin = 'http://pscriptlab.test';
const examples = [
    ['crypto-profit-calculator', { fee: '0' }, '$200.00'],
    ['trading-fee-calculator', {}, '$4.00'],
    ['dca-calculator', { prices: '100, 50', current: '100' }, '$300.00'],
    ['liquidation-calculator', {}, '90.4522613'],
    ['position-size-calculator', {}, '20'],
    ['risk-reward-calculator', {}, '1 : 3'],
    ['crypto-converter', { amount: '2', rate: '50000' }, '100,000 USD'],
    ['strategy-backtester', { prices: '100, 110, 121, 100', window: '2', fee: '0' }, '$826.45'],
    ['exchange-comparison-tool', {}, '$1.00'],
    ['portfolio-calculator', {}, '$2,400.00'],
    ['bitcoin-halving-tracker', { height: '839999' }, '1'],
    ['market-sentiment-tracker', {}, '60 / 100 · Greed'],
];
const browser = await chromium.launch({ channel: 'chrome' });
try {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
    await context.addCookies([{ name: 'cookie_accepted', value: '1', url: origin }]);
    const page = await context.newPage();
    await page.route('https://api.alternative.me/**', route => route.fulfill({ json: { data: [
        { value: '60', value_classification: 'Greed', timestamp: '1728000000' },
        { value: '40', value_classification: 'Fear', timestamp: '1727913600' },
    ] } }));
    await page.route('https://api.coinbase.com/**', route => route.fulfill({ json: { data: { rates: { USD: '48000' } } } }));
    await page.route('https://mempool.space/**', route => route.fulfill({ json: 840000 }));
    const go = async path => {
        const response = await page.goto(origin + path, { waitUntil: 'load' });
        assert.equal(response.status(), 200, path);
    };
    await go('/tools');
    const links = await page.locator('.ct-card').evaluateAll(cards => cards.map(a => a.href));
    const search = page.getByRole('searchbox', {name:'Search tools'});
    await search.fill('liquidation');
    assert.equal(await page.locator('.ct-card:visible').count(),1);
    await page.getByLabel('Category', {exact:true}).selectOption('market-research');
    await page.getByRole('button',{name:'Clear filters'}).click();
    assert.equal(await page.locator('.ct-card:visible').count(), links.length);
    await page.setViewportSize({ width: 1280, height: 900 });
    const marketChip = page.locator('[data-category="market-research"]');
    await marketChip.click();
    assert.equal(await marketChip.getAttribute('aria-pressed'), 'true');
    assert.equal(await page.getByLabel('Category', {exact:true}).inputValue(), 'market-research');
    assert.equal(await page.locator('.ct-group:visible').count(), 1);
    await page.locator('[data-category=""]').click();
    assert.equal(await page.locator('.ct-card:visible').count(), links.length);
    await page.setViewportSize({ width: 390, height: 844 });
    const titles = new Set();
    for (const [slug, inputs, result] of examples) {
        const path = '/tools/' + slug;
        assert.ok(links.includes(origin + path), slug);
        await go(path);
        assert.equal(await page.locator('main h1').count(), 1);
        assert.equal(await page.locator('link[rel="canonical"]').getAttribute('href'), origin + path);
        assert.ok(await page.locator('meta[name="description"]').getAttribute('content'));
        titles.add(await page.title());
        const schemas = await page.locator('script[type="application/ld+json"]').evaluateAll(scripts => scripts.map(s => JSON.parse(s.textContent)));
        assert.ok(schemas.some(s => s['@type'] === 'SoftwareApplication' && s.url === origin + path));
        assert.ok(schemas.some(s => s['@type'] === 'BreadcrumbList'));
        const form = page.locator('#crypto-form');
        assert.equal(await page.locator('.ct-panel-head').count(), 2);
        assert.equal(await page.locator('.ct-related nav').count(), 1);
        await page.locator('#ct-results dd').first().waitFor();
        for (const [name, value] of Object.entries(inputs)) await form.locator('[name="' + name + '"]').fill(value);
        await form.locator('button[type=submit]').click();
        await page.waitForFunction(value => document.querySelector('#ct-results dd')?.textContent === value, result, { timeout: 4000 });
        const fits = await page.locator('main.ct-page').evaluate(el => el.scrollWidth <= innerWidth);
        assert.ok(fits, slug + ' overflows mobile width');
        if (slug === 'portfolio-calculator' || slug === 'dca-calculator') {
            await form.getByRole('button',{name:'Edit as rows'}).click();
            const table = form.locator('.ct-row-editor table');
            const rows = await table.locator('tbody tr').count();
            await form.getByRole('button',{name:/Add holding|Add purchase/}).click();
            assert.equal(await table.locator('tbody tr').count(),rows+1);
            await table.getByRole('button',{name:'Remove'}).last().click();
            await table.locator('input').last().fill('75');
            await form.getByRole('button',{name:'Paste or edit text'}).click();
            assert.ok((await form.locator('textarea').inputValue()).endsWith('75'));
            await form.getByRole('button',{name:'Reset'}).click();
            assert.ok(!(await form.locator('textarea').inputValue()).endsWith('75'));
        }
        if (slug === 'crypto-converter') {
            await form.getByRole('button',{name:/Swap currencies/}).click();
            assert.equal(await form.locator('[name=from]').inputValue(),'USD');
            assert.equal(Number(await form.locator('[name=rate]').inputValue()),1/50000);
        }
        if (slug === 'strategy-backtester') {
            assert.equal(await page.locator('#ct-visuals svg').count(),2);
            await page.getByText('Executed fills (1)',{exact:true}).click();
            assert.equal(await page.locator('.ct-records tbody tr').count(),1);
        }
        if (slug === 'bitcoin-halving-tracker') {
            await form.locator('[name=height]').fill('840000');
            await form.locator('button[type=submit]').click();
            assert.equal(await page.locator('#ct-results dd').first().textContent(), '210,000');
        }
        if (slug === 'risk-reward-calculator') {
            await form.locator('[name=stop]').fill('120');
            await form.locator('button[type=submit]').click();
            assert.match(await page.locator('#ct-status').textContent(), /opposite sides/);
            assert.equal(await page.locator('#ct-results dd').count(), 0);
        }
    }
    assert.equal(titles.size, examples.length);
    await page.route('https://api.alternative.me/**', route => route.abort());
    await page.getByRole('button', { name: 'Load readings' }).click();
    await page.getByText('Readings are unavailable.', { exact: false }).waitFor();
    assert.equal(await page.locator('#ct-results dd').count(), 0);
    const sitemap = await readFile(new URL('../../../sitemap_1.xml', import.meta.url), 'utf8');
    for (const [slug] of examples) assert.equal(sitemap.split('<loc>' + origin + '/tools/' + slug + '</loc>').length, 2, slug);
    assert.ok(!sitemap.includes('/tools/strategy-performance-table'));
    console.log('Passed all 12 tools, calculation examples, input validation, provider failure, mobile layout, metadata and generated sitemap checks.');
} finally {
    await browser.close();
}
