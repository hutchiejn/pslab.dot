import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from 'playwright';
import postcss from 'postcss';

// Reuse the isolated trading fixture; never touch the local application database.
const root = fileURLToPath(new URL('../../', import.meta.url));
const cardCss = readFileSync(join(root, '../assets/extra/css/bot-list-metrics.css'), 'utf8');
postcss.parse(cardCss).walkRules(rule => {
    assert.ok(/^\.bot-ui \.bot-list-(primary|secondary)-metrics\b/.test(rule.selector), 'metric CSS must not affect other classic elements');
});
const router = fileURLToPath(new URL('TradingFixture.php', import.meta.url));
const temporaryRoot = realpathSync(tmpdir());
const directory = mkdtempSync(join(temporaryRoot, 'pslab-trading-list-'));
for (const name of ['views', 'sessions']) mkdirSync(join(directory, name));
const listener = createServer();
await new Promise(resolve => listener.listen(0, '127.0.0.1', resolve));
const host = `127.0.0.1:${listener.address().port}`;
await new Promise(resolve => listener.close(resolve));
const base = `http://${host}`;
const token = randomBytes(16).toString('hex');
const env = {
    ...process.env,
    HTTP_PROXY: 'http://127.0.0.1:1', HTTPS_PROXY: 'http://127.0.0.1:1', NO_PROXY: '127.0.0.1',
    PSLAB_TRADING_QA_DIR: directory, PSLAB_TRADING_QA_URL: base, PSLAB_TRADING_QA_TOKEN: token,
};
const php = process.env.PSLAB_QA_PHP || 'php';
const seed = spawnSync(php, [router, 'seed'], { cwd: root, env, encoding: 'utf8' });
assert.equal(seed.status, 0, seed.error?.message || seed.stdout + seed.stderr);
const history = spawnSync(php, ['-r', `
    $db = new PDO('sqlite:' . $argv[1]);
    $bot = $db->query('SELECT MIN(id) FROM bots')->fetchColumn();
    $insert = $db->prepare("INSERT INTO bot_positions (bot_id, side, type, price_entry, price_exit, contracts, pnl, close_status, created_at, updated_at) VALUES (?, 'buy', 'long', 50000, 50100, 0.02, ?, 'synced', ?, ?)");
    foreach ([5, -3, 2] as $index => $pnl) {
        $date = '2026-10-' . (10 + $index) . ' 12:00:00';
        $insert->execute([$bot, $pnl, $date, $date]);
    }
    $db->exec('UPDATE bots SET cumulative_pnl = 4, total_trades = 3, total_wins = 2, total_losses = 1 WHERE id = ' . (int) $bot);
    $db->exec('UPDATE bots SET status = 0 WHERE id = (SELECT MAX(id) FROM bots)');
`, join(directory, 'trading.sqlite')], { cwd: root, env, encoding: 'utf8' });
assert.equal(history.status, 0, history.error?.message || history.stdout + history.stderr);
const server = spawn(php, ['-S', host, router], { cwd: root, env, stdio: ['ignore', 'pipe', 'pipe'] });
let serverLog = '';
server.stderr.on('data', chunk => { serverLog += chunk; });
let browser;
let passed = false;
const output = join(root, '../output/playwright/bot-list-metrics');
mkdirSync(output, { recursive: true });

try {
    const headers = { 'X-PSLAB-Trading-QA': token };
    let ready = false;
    for (let attempt = 0; attempt < 40 && !ready; attempt++) {
        ready = (await fetch(`${base}/__qa/pages`, { headers }).catch(() => null))?.ok;
        if (!ready) await delay(200);
    }
    assert.ok(ready, serverLog);
    browser = await chromium.launch({ channel: process.env.PSLAB_QA_BROWSER_CHANNEL || undefined });
    const context = await browser.newContext({ extraHTTPHeaders: headers, serviceWorkers: 'block' });
    await context.route(url => url.origin !== base, route => route.abort());
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
        if (message.type() === 'error' && message.location().url.startsWith(base)
            && !message.text().startsWith('Fingerprint initialization failed: Error: Failed to load FingerprintJS')) errors.push(message.text());
    });
    page.on('response', response => {
        if (response.status() >= 400 && response.url().startsWith(base)) errors.push(`${response.status()} ${response.url()}`);
    });
    const visit = async query => {
        const response = await page.goto(`${base}/user/bots${query}`, { waitUntil: 'networkidle' });
        assert.equal(response.status(), 200, (await response.text()).slice(0, 500));
    };
    await page.setViewportSize({ width: 1440, height: 1100 });
    await visit('?clear_filters=1');

    assert.equal(await page.locator('.bot-list-primary-metrics > .bot-metric').count(), 4);
    assert.match(await page.locator('.bot-list-primary-metrics').innerText(), /66\.7%/);
    assert.match(await page.locator('.bot-list-primary-metrics').innerText(), /1,100\.00/);
    const statisticKeys = await page.locator('.bot-list-secondary-metrics [data-metric-key]').evaluateAll(items => items.map(item => item.dataset.metricKey));
    assert.equal(statisticKeys.length, 8);
    assert.equal(new Set(statisticKeys).size, 8, 'each statistic appears once');
    assert.equal(await page.locator('.bot-list-desktop-metrics, .bot-list-mobile-metrics').count(), 0, 'separate desktop/mobile duplicate grids are removed');
    assert.equal(await page.getByText('Highest Cumulative Drawdown', { exact: true }).count(), 0);
    assert.equal(await page.getByText('Max Cumulative Drawdown', { exact: true }).count(), 1);
    assert.equal(await page.getByRole('link', { name: /experimental|classic layout/i }).count(), 0);
    assert.equal(await page.locator('.bot-list-experimental, [data-bot-list-search], [data-bot-quick-filter], .bot-experiment-status-switch').count(), 0);
    assert.equal(await page.locator('link[href*="bot-list-experimental.css"]').count(), 0);
    assert.deepEqual(await page.locator('.bot-list-table th').allTextContents(), ['Bot / Asset', 'Exchange targets', 'Target investment', 'Performance', 'Status', 'Actions']);
    assert.equal(await page.locator('#botFilterExchange').isVisible(), false, 'classic filters remain in the dropdown');
    assert.equal(await page.locator('.bot-list-table tbody tr').count(), 10);
    const table = await page.locator('.bot-list-table').boundingBox();
    const summary = await page.locator('.bot-list-primary-metrics').boundingBox();
    const panelHeader = await page.locator('.bot-panel-header').boundingBox();
    assert.ok(panelHeader.y < summary.y && summary.y < table.y, 'classic panel layout is preserved');
    await page.locator('.bot-row-actions .dropdown-toggle').first().click();
    await page.locator('.dropdown-menu [data-bot-status-trigger]').first().click();
    const modal = page.locator('#botStatusConfirmModal');
    await modal.waitFor({ state: 'visible' });
    assert.ok(await modal.locator('[data-processing-submit]').getAttribute('form'));
    await modal.getByRole('button', { name: 'Cancel', exact: true }).click();
    await modal.waitFor({ state: 'hidden' });
    for (const theme of ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 1024, 390]) {
            await page.setViewportSize({ width, height: 1100 });
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({ path: join(output, theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), theme + ' ' + width + ' page overflow');
            const typography = await page.locator('.bot-list-primary-metrics').evaluate(grid => ({
                font: getComputedStyle(document.body).fontFamily,
                values: Array.from(grid.querySelectorAll('.bot-metric-value')).map(element => getComputedStyle(element).fontFamily),
                columns: getComputedStyle(grid).gridTemplateColumns.split(' ').length,
            }));
            assert.ok(typography.values.every(font => font === typography.font), 'cards use the classic font');
            assert.equal(typography.columns, width >= 1200 ? 4 : 2);
            assert.ok(await page.locator('[data-metric-key="worst-year"]').isVisible(), 'compact statistics remain available on mobile');
            const primary = await page.locator('.bot-list-primary-metrics').boundingBox();
            const strip = await page.locator('.bot-list-secondary-metrics').boundingBox();
            assert.ok(strip.y >= primary.y + primary.height, 'secondary statistics sit below the main cards');
            if (width === 1440) assert.ok(strip.height < primary.height, 'secondary statistics form a compact strip');
        }
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.locator('.bot-filter-btn').click();
    await page.locator('#botFilterStatus').selectOption('active');
    await page.getByRole('button', { name: 'Apply', exact: true }).click();
    await page.waitForLoadState('networkidle');
    assert.equal(new URL(page.url()).searchParams.get('status'), 'active');
    await page.getByRole('link', { name: 'Clear', exact: true }).click();
    await page.waitForLoadState('networkidle');
    await page.locator('.bot-market-tabs').getByRole('link', { name: 'Spot', exact: true }).click();
    await page.waitForLoadState('networkidle');
    assert.ok(await page.locator('.bot-empty').isVisible());
    assert.equal(await page.locator('.bot-list-win-meter').count(), 0);
    await visit('?design=experimental&clear_filters=1');
    assert.equal(await page.locator('.bot-list-experimental').count(), 0, 'old preview URL renders the standard page');
    assert.equal(await page.locator('.bot-list-primary-metrics > .bot-metric').count(), 4);
    assert.deepEqual(errors, [], 'local response and browser errors');
    assert.doesNotMatch(serverLog, /ERROR|CRITICAL|PHP Fatal error/);
    assert.equal(existsSync(join(directory, 'orders.jsonl')), false, 'UI checks do not submit trades');
    passed = true;
    console.log('Classic metrics checks passed: 4 cards, 8 compact unique statistics, original table/filters, both themes, 3 widths. Screenshots: ' + output);
} catch (error) {
    console.error(`Fixture diagnostics: ${directory}\n${serverLog.match(/.*(?:ERROR|PHP Fatal|syntax error).*/g)?.join('\n') || serverLog.slice(-1000)}`);
    throw error;
} finally {
    await browser?.close();
    const stopped = new Promise(resolve => server.once('close', resolve));
    server.kill();
    await stopped;
    if (passed && dirname(directory) === temporaryRoot && basename(directory).startsWith('pslab-trading-list-')) {
        rmSync(directory, { recursive: true, force: true });
    }
}
