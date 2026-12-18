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

// Reuse the isolated trading fixture; never touch the local application database.
const root = fileURLToPath(new URL('../../', import.meta.url));
assert.equal(readFileSync(join(root, '../assets/extra/css/dashboard-trading.css'), 'utf8'), readFileSync(join(root, 'public/assets/extra/css/dashboard-trading.css'), 'utf8'));
const router = fileURLToPath(new URL('TradingFixture.php', import.meta.url));
const temporaryRoot = realpathSync(tmpdir());
const directory = mkdtempSync(join(temporaryRoot, 'pslab-trading-dashboard-'));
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
    foreach ($db->query('SELECT id FROM bots ORDER BY id LIMIT 2 OFFSET 1')->fetchAll(PDO::FETCH_COLUMN) as $index => $otherBot) {
        $insert->execute([$otherBot, $index === 0 ? -2 : 2, '2026-10-12 12:00:00', '2026-10-12 12:00:00']);
    }
    $db->exec('UPDATE bots SET cumulative_pnl = 4, total_trades = 3, total_wins = 2, total_losses = 1 WHERE id = ' . (int) $bot);
    $db->exec('CREATE TABLE user_bot_dashboard_metrics (id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE, total_bots INTEGER DEFAULT 0, active_bots INTEGER DEFAULT 0, total_trades INTEGER DEFAULT 0, total_wins INTEGER DEFAULT 0, total_losses INTEGER DEFAULT 0, cumulative_pnl DECIMAL DEFAULT 0, win_rate DECIMAL, chart_data TEXT, calculated_at DATETIME, created_at DATETIME, updated_at DATETIME)');
    $db->exec('CREATE TABLE generated_images (id INTEGER PRIMARY KEY, user_id INTEGER, expiry_at DATETIME, prompt TEXT, negative_prompt TEXT)');
    $cache = $db->prepare('INSERT INTO user_bot_dashboard_metrics (user_id, cumulative_pnl, calculated_at, chart_data) VALUES (?, ?, ?, ?)');
    $cache->execute([$db->query('SELECT user_id FROM bots WHERE id = ' . (int) $bot)->fetchColumn(), 999, date('Y-m-d H:i:s'), json_encode(['equity_days' => 90])]);
    $activity = $db->prepare('INSERT INTO bot_histories (bot_id, type, name, description, pnl, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (['TradingView', 'Manual'] as $source) $activity->execute([$bot, 'trade', $source . ' close recorded', 'private-secret Activity source: ' . $source . '.', 2, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    $db->exec('UPDATE bots SET status = 0 WHERE id = (SELECT MAX(id) FROM bots)');
`, join(directory, 'trading.sqlite')], { cwd: root, env, encoding: 'utf8' });
assert.equal(history.status, 0, history.error?.message || history.stdout + history.stderr);
const server = spawn(php, ['-S', host, router], { cwd: root, env, stdio: ['ignore', 'pipe', 'pipe'] });
let serverLog = '';
server.stderr.on('data', chunk => { serverLog += chunk; });
let browser;
let passed = false;
const output = join(root, '../output/playwright/dashboard-trading');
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
        const response = await page.goto(`${base}/user/dashboard${query}`, { waitUntil: 'networkidle' });
        assert.equal(response.status(), 200, (await response.text()).slice(0, 500));
    };
    await page.setViewportSize({ width: 1440, height: 1100 });
    await visit('?clear_filters=1');
    // The affiliate invitation is shown on first visit; dismiss it as a user
    // before exercising the unrelated dashboard controls.
    const promotion = page.locator('#affiliatePromotionModal');
    if (await promotion.count()) {
        await promotion.waitFor({ state: 'visible' });
        await promotion.getByRole('button', { name: 'Maybe later' }).click();
        await promotion.waitFor({ state: 'hidden' });
    }


    assert.ok(await page.locator('.acx-trading-dashboard > :first-child').evaluate(element => element.classList.contains('acx-dashboard-header')), 'overview comes first');
    assert.equal(await page.locator('.acx-dashboard-header .acx-subscription-item').count(), 0, 'subscription details are outside the overview');
    assert.equal(await page.locator('.acx-subscription-summary, .acx-subscription-disclosure').count(), 0, 'duplicate subscription summary is removed');
    assert.equal(await page.locator('.acx-subscription-item').count(), 3, 'status, plan and billing are retained');
    assert.ok(await page.locator('.acx-dashboard-header').getByRole('link', { name: 'Manage Subscription' }).isVisible());
    assert.equal(await page.locator('.acx-subscription-item:visible').count(), 3);
    assert.equal(await page.locator('.acx-trading-metrics .bot-metric').count(), 4);

    assert.ok(await page.getByRole('region', { name: 'Subscription overview', exact: true }).isVisible());
    for (const title of ['Overall P&L', 'Win Rate', 'Closed Trades', 'Bots', 'Cumulative P&L', 'Monthly P&L', 'P&L by Bot', 'Pair Capital Allocation', 'Bot Controller', 'Execution Stream']) {
        assert.ok((await page.locator('.acx-trading-dashboard').textContent()).includes(title), title + ' retained or added');
    }
    assert.equal(await page.locator('.acx-controller-row').count(), 5);
    assert.match(await page.locator('.acx-performance-section .acx-stat-value').first().innerText(), /\+4\.00 USDT/, 'older 90-day caches use a fresh read-only snapshot');
    assert.equal(await page.locator('.acx-activity-row').count(), 2);
    assert.ok(!(await page.content()).includes('private-secret'));
    await page.waitForFunction(() => Object.keys(Chart.instances).length === 4);
    const contribution = await page.evaluate(() => {
        const chart = Chart.getChart('botDashboardContributionChart');
        return { values: chart.data.datasets[1].data, colors: chart.data.datasets[1].backgroundColor };
    });
    assert.deepEqual([...contribution.values].sort((a,b) => b-a), [4,2,2]);
    assert.equal(new Set(contribution.colors).size, 2, 'negative contributions retain a distinct semantic color');
    const equity = () => page.evaluate(() => Chart.getChart('botDashboardEquityChart').options.scales.x.max);
    assert.equal(await equity(), 89);
    for (const days of [7, 30, 365]) {
        await page.locator('[data-equity-days="' + days + '"]').click();
        assert.equal(await equity(), days - 1);
        assert.equal(await page.locator('[data-equity-window]').innerText(), String(days));
    }
    await page.locator('[data-dashboard-activity-filter="tradingview"]').click();
    assert.equal(await page.locator('.acx-activity-row:visible').count(), 1);
    await page.locator('[data-dashboard-activity-filter="manual"]').click();
    assert.equal(await page.locator('.acx-activity-row:visible').count(), 1);
    await page.locator('[data-dashboard-activity-filter="all"]').click();
    const firstControl = page.locator('[data-dashboard-bot-status]').first();
    const formId = await firstControl.getAttribute('data-form-id');
    await firstControl.click();
    await page.locator('#dashboardBotStatusModal').waitFor({ state: 'visible' });
    assert.equal(await page.locator('[data-dashboard-status-confirm]').getAttribute('form'), formId);
    assert.match(await page.locator('[data-dashboard-status-copy]').innerText(), /clos/i);
    await page.locator('#dashboardBotStatusModal').getByRole('button', { name: 'Cancel', exact: true }).click();
    await page.locator('#dashboardBotStatusModal').waitFor({ state: 'hidden' });
    const botList = await context.newPage();
    assert.equal((await botList.goto(base + '/user/bots', { waitUntil: 'networkidle' })).status(), 200);
    const cardStyle = element => {
        const style = getComputedStyle(element);
        return Object.fromEntries(['backgroundColor', 'backgroundImage', 'borderTopColor', 'borderTopWidth', 'borderRightColor', 'borderRightWidth', 'borderBottomColor', 'borderBottomWidth', 'borderLeftColor', 'borderLeftWidth', 'borderRadius', 'paddingTop', 'paddingLeft', 'boxShadow', 'fontFamily'].map(key => [key, style[key]]));
    };
    for (const theme of ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        await botList.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        await page.waitForTimeout(300);
        assert.equal(await equity(), 364, 'selected period survives theme change');
        assert.equal(await page.evaluate(() => Object.keys(Chart.instances).length), 4);
        for (const width of [1440, 1024, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await botList.setViewportSize({ width, height: 1000 });
            await page.evaluate(() => window.scrollTo(0,0));
            await page.waitForTimeout(450);
            const subscription = await page.locator('.acx-subscription-section').boundingBox();
            const overview = await page.locator('.acx-dashboard-header').boundingBox();
            const actions = await page.locator('.acx-trading-toolbar-actions').boundingBox();
            const actionButtons = await page.locator('.acx-trading-toolbar-actions .btn').evaluateAll(items => items.map(item => ({ right: item.getBoundingClientRect().right, height: item.getBoundingClientRect().height, font: parseFloat(getComputedStyle(item).fontSize), standard: item.classList.contains('btn-md') })));
            assert.ok(actionButtons.every(button => button.standard && button.height >= 40 && button.font >= 14), 'overview actions use the standard button size');
            assert.ok(Math.abs(Math.max(...actionButtons.map(button => button.right)) - (actions.x + actions.width)) < 2, 'overview buttons align to the right');
            assert.ok(subscription.y >= overview.y + overview.height, 'subscription panel follows the overview');
            const metrics = await page.locator('.acx-trading-metrics').boundingBox();
            assert.ok(subscription.y + subscription.height <= metrics.y + 1, theme + ' ' + width + ' subscription stays on top');
            const metricCards = page.locator('.acx-trading-metrics .bot-metric');
            const referenceStyle = await botList.locator('.bot-list-primary-metrics .bot-metric').first().evaluate(cardStyle);
            for (const card of await metricCards.all()) {
                await card.hover();
                const actualStyle = await card.evaluate(cardStyle);
                assert.deepEqual(actualStyle, referenceStyle, theme + ' ' + width + ' uses the bot-list card surface, border and spacing on hover');
                assert.ok(['none', 'normal'].includes(await card.evaluate(element => getComputedStyle(element, '::before').content)), 'no colored top strip');
            }
            const cards = await metricCards.evaluateAll(items => items.map(item => ({ y: Math.round(item.getBoundingClientRect().top), width: item.getBoundingClientRect().width })));
            assert.equal(new Set(cards.map(card => card.y)).size, width < 992 ? 2 : 1);
            assert.ok(Math.max(...cards.map(card => card.width)) - Math.min(...cards.map(card => card.width)) < 2, 'metric cards have equal widths');
            const equityPanel = await page.locator('.acx-equity-panel').boundingBox();
            const equityFooter = await page.locator('.acx-equity-footer').boundingBox();
            assert.ok(equityFooter.y + equityFooter.height <= equityPanel.y + equityPanel.height, 'equity summary remains inside the chart card');
            const sidebar = await page.locator('.acx-trading-sidebar').boundingBox();
            const contributionCanvas = await page.locator('#botDashboardContributionChart').boundingBox();
            const contributionCard = await page.locator('.acx-trading-sidebar > article').first().boundingBox();
            assert.ok(contributionCanvas.y + contributionCanvas.height <= contributionCard.y + contributionCard.height, 'every contribution row fits inside its card');
            const workspace = await page.locator('.acx-trading-workspace').boundingBox();
            const monthly = await page.locator('.acx-trading-monthly').boundingBox();
            if (width >= 992) {
                assert.ok(equityPanel.x + equityPanel.width <= sidebar.x + 1);
                assert.ok(Math.abs(equityPanel.y - sidebar.y) < 2 && Math.abs(equityPanel.height - sidebar.height) < 2, 'main chart aligns with stacked sidebar');
            }
            assert.ok(workspace.y >= Math.max(equityPanel.y + equityPanel.height, sidebar.y + sidebar.height));
            assert.ok(monthly.y >= workspace.y + workspace.height, 'existing monthly chart follows controls and activity');
            if (width === 390) {
                assert.equal(await page.locator('.acx-subscription-item:visible').count(), 3, 'subscription details remain available on mobile');
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'mobile subscription fits');
                await page.evaluate(() => window.scrollTo(0,0));
            }
            await page.screenshot({ path: join(output, theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
            if (width === 1440) await page.screenshot({ path: join(output, 'dashboard-' + theme + '.png'), fullPage: true, animations: 'disabled' });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), theme + ' ' + width + ' overflow ' + JSON.stringify(await page.evaluate(() => [...document.querySelectorAll('.acx-dashboard *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1).map(el => [el.tagName, el.id, el.className, Math.round(el.getBoundingClientRect().width)]))));
        }
    }
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.locator('[data-equity-days="7"]').click();
    assert.equal(await page.evaluate(() => Chart.getChart('botDashboardEquityChart').options.animation.duration), 0);
    await context.setExtraHTTPHeaders({ ...headers, 'X-PSLAB-Trading-QA-Role': 'copier' });
    await visit('');
    assert.equal(await page.locator('.acx-controller-row').count(), 0);
    assert.equal(await page.locator('#botDashboardAllocationChart').count(), 0);
    assert.ok(await page.locator('[data-chart-empty="equity"]').isVisible());
    assert.equal(await page.locator('[data-dashboard-activity-empty]').isVisible(), true);
    assert.deepEqual(errors, [], 'local response and browser errors');
    assert.doesNotMatch(serverLog, /ERROR|CRITICAL|PHP Fatal error/);
    assert.equal(existsSync(join(directory, 'orders.jsonl')), false, 'UI checks do not submit trades');
    passed = true;
    console.log('Dashboard passed: retained content, four charts, period and activity filters, confirmation, empty account, both themes at three widths. Screenshots: ' + output);
} catch (error) {
    console.error('Fixture diagnostics: ' + directory + '\n' + serverLog.slice(-2200));
    throw error;
} finally {
    await browser?.close();
    const stopped = new Promise(resolve => server.once('close', resolve));
    server.kill();
    await stopped;
    if (passed && dirname(directory) === temporaryRoot && basename(directory).startsWith('pslab-trading-dashboard-')) rmSync(directory, { recursive: true, force: true });
}
