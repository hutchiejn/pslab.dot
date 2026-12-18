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

const root = fileURLToPath(new URL('../../', import.meta.url));
const marker = '/* Bot detail sidebar: compact configuration and webhook panels. */';
const sidebarCss = path => {
    const css = readFileSync(path, 'utf8');
    assert.equal(css.split(marker).length, 2);
    const endMarker = '/* Bot terms modal: scoped to the consent component in both creation flows. */';
    const end = css.indexOf(endMarker, css.indexOf(marker));
    assert.ok(end > css.indexOf(marker), 'sidebar section ends before separate risk-consent styles');
    return css.slice(css.indexOf(marker), end).replaceAll('\r\n', '\n');
};
const css = sidebarCss(join(root, '../assets/extra/css/extra.css'));
assert.equal(css, sidebarCss(join(root, 'public/assets/extra/css/extra.css')));
postcss.parse(css).walkRules(rule => assert.ok(rule.selector.startsWith('.bot-ui ')));
const php = process.env.PSLAB_QA_PHP || 'php';
const router = join(root, 'tests/Browser/TradingFixture.php');
const temporaryRoot = realpathSync(tmpdir());
const directory = mkdtempSync(join(temporaryRoot, 'pslab-trading-sidebar-'));
for (const name of ['views', 'sessions']) mkdirSync(join(directory, name));
const listener = createServer();
await new Promise(resolve => listener.listen(0, '127.0.0.1', resolve));
const host = `127.0.0.1:${listener.address().port}`;
await new Promise(resolve => listener.close(resolve));
const base = `http://${host}`;
const token = randomBytes(16).toString('hex');
const env = { ...process.env, HTTP_PROXY: 'http://127.0.0.1:1', HTTPS_PROXY: 'http://127.0.0.1:1', NO_PROXY: '127.0.0.1',
    PSLAB_TRADING_QA_DIR: directory, PSLAB_TRADING_QA_URL: base, PSLAB_TRADING_QA_TOKEN: token };
const run = args => {
    const result = spawnSync(php, args, { cwd: root, env, encoding: 'utf8' });
    assert.equal(result.status, 0, result.error?.message || result.stdout + result.stderr);
    return result.stdout;
};
run([router, 'seed']);
const ids = JSON.parse(readFileSync(join(directory, 'fixtures.json'), 'utf8'));
run(['-r', `
    $db = new PDO('sqlite:' . $argv[1]);
    $query = $db->prepare('UPDATE bots SET execution_settings_editable = 1 WHERE id = ?'); $query->execute([$argv[2]]);
    $settings = json_decode($db->query("SELECT value FROM settings WHERE key = 'trading_bots'")->fetchColumn(), true);
    $settings['execution_settings_editable'] = false;
    $query = $db->prepare("UPDATE settings SET value = ? WHERE key = 'trading_bots'"); $query->execute([json_encode($settings)]);
`, join(directory, 'trading.sqlite'), String(ids.bots.manual)]);
const snapshot = () => JSON.parse(run(['-r', `
    $db = new PDO('sqlite:' . $argv[1]); $db->exec('PRAGMA query_only = ON');
    $query = $db->prepare('SELECT id, entry_direction, execution_end_date, entry_execution_limit, entry_execution_tracking_started_at FROM bots WHERE id IN (?, ?) ORDER BY id');
    $query->execute([$argv[2], $argv[3]]); echo json_encode($query->fetchAll(PDO::FETCH_ASSOC));
`, join(directory, 'trading.sqlite'), String(ids.bots.manual), String(ids.bots.scheduled)]));
const server = spawn(php, ['-S', host, router], { cwd: root, env, stdio: ['ignore', 'pipe', 'pipe'] });
let serverLog = '';
server.stderr.on('data', chunk => { serverLog += chunk; });
const output = join(root, '../output/playwright/bot-detail-sidebar');
mkdirSync(output, { recursive: true });
let browser;
let passed = false;
try {
    const headers = { 'X-PSLAB-Trading-QA': token };
    let pages;
    for (let attempt = 0; attempt < 40 && !pages; attempt++) {
        const response = await fetch(base + '/__qa/pages', { headers }).catch(() => null);
        if (response?.ok) pages = await response.json();
        else await delay(200);
    }
    assert.ok(pages, serverLog);
    browser = await chromium.launch({ channel: process.env.PSLAB_QA_BROWSER_CHANNEL || undefined });
    const context = await browser.newContext({ extraHTTPHeaders: headers, serviceWorkers: 'block', permissions: ['clipboard-read', 'clipboard-write'] });
    await context.route(url => url.origin !== base, route => route.abort());
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
        if (message.type() === 'error' && message.location().url.startsWith(base)
            && !message.text().startsWith('Fingerprint initialization failed: Error: Failed to load FingerprintJS')) errors.push(message.text());
    });
    page.on('response', response => { if (response.status() >= 400 && response.url().startsWith(base)) errors.push(`${response.status()} ${response.url()}`); });
    const visit = async name => assert.equal((await page.goto(pages[name], { waitUntil: 'networkidle' })).status(), 200);
    await page.setViewportSize({ width: 1440, height: 1100 });
    await visit('manual');
    assert.equal(await page.locator('details.bot-rule-notes, details.bot-config-details').count(), 0, 'configuration information cannot collapse');
    assert.ok(await page.locator('#botExecutionEndDateHelp').isVisible());
    assert.ok(await page.locator('#botEntryExecutionLimitHelp').isVisible());
    assert.ok(await page.locator('.bot-config-details .bot-kv').isVisible());
    const baseline = snapshot();
    const current = () => snapshot().find(row => row.id === ids.bots.manual);
    assert.equal(await page.locator('#bot-execution-rules form').count(), 3);
    assert.equal(await page.locator('#botSavedTradingMode').getAttribute('readonly'), '');
    assert.equal(await page.locator('#botSavedMarginMode').getAttribute('readonly'), '');
    const cutoff = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
    const settingRequests = [];
    page.on('request', request => {
        if (request.method() === 'POST' && /\/(entry-direction|execution-end-date|entry-execution-limit)$/.test(new URL(request.url()).pathname)) settingRequests.push(request);
    });
    const ruleConfirmation = page.locator('#botExecutionRuleConfirmModal');
    await page.locator('#botEntryExecutionLimit').fill('0');
    await page.locator('#botEntryExecutionLimit').press('Enter');
    assert.equal(await page.locator('#botEntryExecutionLimit').evaluate(field => field.checkValidity()), false);
    assert.equal(await ruleConfirmation.isVisible(), false, 'invalid fields retain native validation');
    await page.locator('#botEntryExecutionLimit').fill('');
    async function save(formId, field, button) {
        const form = page.locator('#' + formId);
        const path = new URL(await form.getAttribute('action')).pathname;
        const before = snapshot();
        const requestCount = settingRequests.length;
        const unsaved = await page.locator('#bot-execution-rules [name]:not([type="hidden"])').evaluateAll(items => items.map(item => item.value));
        await form.getByRole('button', { name: button, exact: true }).click();
        await ruleConfirmation.waitFor({ state: 'visible' });
        assert.equal(await ruleConfirmation.locator('[data-rule-confirm-submit]').getAttribute('form'), formId);
        assert.equal(await ruleConfirmation.locator('[data-rule-confirm-label]').textContent(), await form.locator('label').textContent());
        const input = form.locator('[name="' + field + '"]');
        const value = await input.evaluate(element => element.selectedOptions ? element.selectedOptions[0].textContent : (element.value || (element.type === 'date' ? 'No cutoff' : 'Unlimited')));
        assert.equal(await ruleConfirmation.locator('[data-rule-confirm-value]').textContent(), value);
        assert.equal(settingRequests.length, requestCount, 'opening the modal does not save');
        await ruleConfirmation.getByRole('button', { name: 'Cancel', exact: true }).click();
        await ruleConfirmation.waitFor({ state: 'hidden' });
        assert.equal(settingRequests.length, requestCount, 'cancelling does not submit');
        assert.deepEqual(snapshot(), before, 'cancelling leaves saved settings untouched');
        assert.deepEqual(await page.locator('#bot-execution-rules [name]:not([type="hidden"])').evaluateAll(items => items.map(item => item.value)), unsaved, 'cancelling preserves unsaved values');
        if (field === 'execution_end_date') await input.press('Enter');
        else await form.getByRole('button', { name: button, exact: true }).click();
        await ruleConfirmation.waitFor({ state: 'visible' });
        const [response] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === path),
            ruleConfirmation.getByRole('button', { name: 'Confirm Save', exact: true }).click(),
        ]);
        assert.equal(response.status(), 302);
        assert.deepEqual([...new URLSearchParams(response.request().postData()).keys()].sort(), ['_method', '_token', field].sort(), 'only this setting is submitted');
        await page.waitForLoadState('networkidle');
    }
    await page.locator('#botEntryDirection').selectOption('long');
    await page.locator('#botExecutionEndDate').fill(cutoff);
    await page.locator('#botEntryExecutionLimit').fill('7');
    await save('bot-entry-direction', 'entry_direction', 'Save Entry Direction');
    assert.deepEqual([current().entry_direction, current().execution_end_date, current().entry_execution_limit], ['long', null, null]);
    await page.locator('#botExecutionEndDate').fill(cutoff);
    await page.locator('#botEntryExecutionLimit').fill('6');
    await save('bot-execution-end-date', 'execution_end_date', 'Save Cutoff Date');
    assert.deepEqual([current().entry_direction, current().execution_end_date, current().entry_execution_limit], ['long', cutoff, null]);
    await page.locator('#botEntryDirection').selectOption('short');
    await page.locator('#botExecutionEndDate').fill('');
    await page.locator('#botEntryExecutionLimit').fill('3');
    await save('bot-entry-execution-limit', 'entry_execution_limit', 'Save Entry Limit');
    assert.deepEqual([current().entry_direction, current().execution_end_date, current().entry_execution_limit], ['long', cutoff, 3]);
    const trackingStart = current().entry_execution_tracking_started_at;
    await page.locator('#botExecutionEndDate').fill('');
    await save('bot-execution-end-date', 'execution_end_date', 'Save Cutoff Date');
    assert.deepEqual([current().entry_direction, current().execution_end_date, current().entry_execution_limit], ['long', null, 3]);
    await page.locator('#botEntryExecutionLimit').fill('');
    await save('bot-entry-execution-limit', 'entry_execution_limit', 'Save Entry Limit');
    assert.equal(current().entry_execution_limit, null);
    assert.equal(current().entry_execution_tracking_started_at, trackingStart, 'clearing the limit does not reset usage tracking');
    assert.deepEqual(snapshot().find(row => row.id === ids.bots.scheduled), baseline.find(row => row.id === ids.bots.scheduled));
    const webhook = page.locator('#webhook-setup');
    const templates = page.locator('#botWebhookTemplatesDisclosure');
    assert.equal(await templates.evaluate(element => element.tagName), 'DETAILS');
    assert.ok(await templates.isVisible());
    assert.equal(await templates.evaluate(element => element.open), false);
    await templates.locator(':scope > summary').press('Enter');
    assert.equal(await templates.evaluate(element => element.open), true, 'templates expand using the keyboard');
    assert.ok(await templates.getByRole('link', { name: 'Full Tutorial', exact: true }).isVisible());
    const tutorialUrl = await templates.getByRole('link', { name: 'Full Tutorial', exact: true }).getAttribute('href');
    const guide = templates.locator('[data-tradingview-tutorial]');
    assert.equal(await guide.evaluate(element => element.open), false);
    await guide.locator(':scope > summary').click();
    const starter = guide.locator('textarea').first();
    assert.ok(await starter.isVisible());
    await guide.getByRole('button', { name: 'Copy Strategy Starter', exact: true }).click();
    assert.equal((await page.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n'), await starter.inputValue());
    await guide.locator(':scope > summary').click();
    assert.equal(await guide.evaluate(element => element.open), false);
    await page.waitForFunction(id => getComputedStyle(document.querySelector('#' + id + ' > summary i')).transform === 'none', await guide.getAttribute('id'));
    function assertTemplatePayload(actual, expected) {
        if (String(expected.alert_id).startsWith('manual-')) {
            assert.ok(Math.abs(Date.now() - Date.parse(actual.timestamp)) < 120000, 'manual test timestamp stays fresh');
            assert.deepEqual(actual, { ...expected, timestamp: actual.timestamp });
        } else assert.deepEqual(actual, expected);
    }
    for (const [selector, copyName] of [
        ['textarea[id^="tradingTemplate"]', 'Copy Template'],
        ['[data-tradingview-adaptive-template] textarea', 'Copy Adaptive Template'],
        ['[data-tradingview-native-template] textarea', 'Copy Selected Native Template'],
        ['textarea[id^="manualOpenTemplate"]', 'Copy Test Template'],
        ['textarea[id^="manualCloseTemplate"]', 'Copy Close JSON'],
    ]) {
        const field = templates.locator(selector);
        assert.ok(await field.isVisible(), copyName + ' is available after opening the container');
        const payload = JSON.parse(await field.getAttribute('data-raw-template-value'));
        assert.match(await field.inputValue(), /^\*+/);
        await templates.getByRole('button', { name: copyName, exact: true }).click();
        assertTemplatePayload(JSON.parse(await page.evaluate(() => navigator.clipboard.readText())), payload);
        const toggle = templates.locator('[data-template-toggle-target="' + await field.getAttribute('id') + '"]');
        await toggle.click();
        assertTemplatePayload(JSON.parse(await field.inputValue()), payload);
        await toggle.click();
        assert.match(await field.inputValue(), /^\*+/);
    }
    await templates.locator('[data-native-signal-selector] select').selectOption('close|long');
    const nativePayload = JSON.parse(await templates.locator('[data-tradingview-native-template] textarea').getAttribute('data-raw-template-value'));
    assert.equal(nativePayload.action, 'close');
    assert.equal(nativePayload.position_type, 'long');
    await templates.locator(':scope > summary').click();
    assert.equal(await templates.evaluate(element => element.open), false);
    await page.evaluate(id => { location.hash = id; }, await guide.getAttribute('id'));
    await page.waitForFunction(() => document.querySelector('[data-tradingview-tutorial]').open);
    assert.equal(await templates.evaluate(element => element.open), true, 'nested tutorial links open their parent');
    await guide.locator(':scope > summary').click();
    const endpoint = await webhook.locator('.bot-webhook-endpoint input').inputValue();
    await webhook.locator('.bot-webhook-endpoint .bot-copy').click();
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), endpoint);
    const tabs = webhook.getByRole('tab');
    assert.equal(await tabs.count(), 3);
    for (let index = 0; index < 3; index++) {
        await tabs.nth(index).click();
        const pane = webhook.locator('.bot-webhook-quick-code .tab-pane.active');
        const field = pane.locator('textarea');
        const payload = JSON.parse(await field.getAttribute('data-raw-template-value'));
        assert.match(await field.inputValue(), /^\*+/);
        await pane.getByRole('button', { name: 'Copy JSON', exact: true }).click();
        assert.deepEqual(JSON.parse(await page.evaluate(() => navigator.clipboard.readText())), payload, 'copy uses real JSON while masked');
        await pane.getByRole('button', { name: /Reveal/ }).click();
        assert.deepEqual(JSON.parse(await field.inputValue()), payload);
    }
    await webhook.locator('.bot-webhook-quick').screenshot({ path: join(output, 'payload-tabs.png'), animations: 'disabled' });
    await webhook.getByRole('button', { name: 'Rotate Token', exact: true }).click();
    await page.locator('#rotateWebhookTokenConfirmModal').waitFor({ state: 'visible' });
    await page.locator('#rotateWebhookTokenConfirmModal').getByRole('button', { name: 'Cancel', exact: true }).click();
    await page.locator('#rotateWebhookTokenConfirmModal').waitFor({ state: 'hidden' });
    assert.equal(await webhook.locator('.bot-webhook-endpoint input').inputValue(), endpoint);
    for (const theme of ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 1024, 390]) {
            await page.setViewportSize({ width, height: 1100 });
            await page.waitForTimeout(200);
            await page.evaluate(() => window.scrollTo(0, 0));
            const sidebar = await page.locator('.bot-sidebar-stack').boundingBox();
            await page.screenshot({ path: join(output, theme + '-' + width + '.png'), clip: sidebar, fullPage: true, animations: 'disabled' });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), theme + ' ' + width + ' overflow');
            const fields = await page.locator('.bot-rule-grid').first().locator('input').evaluateAll(items => items.map(item => item.getBoundingClientRect().top));
            assert.ok(Math.abs(fields[0] - fields[1]) < 2, 'trading and margin mode stay aligned');
        }
    }
    await visit('scheduled');
    assert.equal(await page.locator('#bot-execution-rules button[type="submit"]').count(), 0, 'read-only policy remains enforced');
    assert.equal(await page.locator('#bot-execution-rules form[action]').count(), 0, 'read-only settings expose no save endpoints');
    assert.equal(await page.locator('#botEntryDirection').isDisabled(), true);
    await visit('partial');
    const targets = page.locator('#botExecutionTargetSettings');
    assert.equal(await targets.evaluate(element => element.tagName), 'DETAILS');
    assert.equal(await targets.evaluate(element => element.open), false);
    await targets.locator(':scope > summary').click();
    assert.equal(await targets.locator('.bot-execution-target-card:visible').count(), 2);
    assert.ok(await targets.getByText('Full execution target settings', { exact: true }).isVisible());
    for (const theme of ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1100 });
            await page.evaluate(() => window.scrollTo(0, 0));
            const bounds = await targets.boundingBox();
            await page.screenshot({ path: join(output, 'targets-' + theme + '-' + width + '.png'), clip: bounds, fullPage: true, animations: 'disabled' });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
    }
    await targets.locator(':scope > summary').press('Enter');
    assert.equal(await targets.evaluate(element => element.open), false);
    await page.goto(pages.partial + '#botExecutionTargetSettings', { waitUntil: 'networkidle' });
    await page.waitForFunction(() => document.querySelector('#botExecutionTargetSettings').open);
    assert.equal((await page.goto(tutorialUrl, { waitUntil: 'networkidle' })).status(), 200);
    const topics = page.locator('.bot-tutorial-content > details');
    assert.equal(await topics.count(), 8);
    assert.equal(await page.locator('.bot-tutorial-content > details[open]').count(), 1);
    assert.ok((await page.locator('.bot-tutorial-topic').evaluateAll(items => items.map(item => getComputedStyle(item).alignItems))).every(value => value === 'flex-start'), 'tutorial titles align consistently');
    for (const link of await page.locator('[data-tutorial-toc-link]').all()) {
        const id = await link.getAttribute('data-tutorial-toc-link');
        await link.click();
        assert.equal(await page.locator('#' + id).evaluate(element => element.open), true, id + ' opens from contents');
    }
    for (const button of await page.locator('.bot-tutorial-content [data-copy-target]').all()) {
        const id = await button.getAttribute('data-copy-target');
        const expected = await page.locator('#' + id).inputValue();
        await button.click();
        assert.equal((await page.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n'), expected, 'tutorial sample copy: ' + id);
    }
    await page.goto(tutorialUrl + '#strategy-starter', { waitUntil: 'networkidle' });
    await page.waitForFunction(() => document.querySelector('#strategy-starter').open);
    for (const theme of ['dark', 'light']) {
        await page.goto(tutorialUrl, { waitUntil: 'networkidle' });
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1100 });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'tutorial ' + theme + ' ' + width + ' overflow');
            await page.screenshot({ path: join(output, 'tutorial-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    assert.equal(existsSync(join(directory, 'orders.jsonl')), false, 'sidebar settings do not place trades');
    assert.deepEqual(errors, []);
    assert.doesNotMatch(serverLog, /\.ERROR:|\.CRITICAL:|PHP Fatal error/);
    passed = true;
    console.log('PASS: confirmed independent saves, cancel preserves saved/unsaved values, keyboard confirmation, native validation, read-only policy, collapsible panels, deep links, tutorial copies, payload controls, both themes/mobile, no console/server errors or orders. Screenshots: ' + output);
} catch (error) {
    if (browser) {
        const page = browser.contexts()[0]?.pages()[0];
        await page?.screenshot({ path: join(output, 'failure.png'), fullPage: true }).catch(() => {});
    }
    console.error('Fixture diagnostics: ' + directory + '\n' + serverLog.slice(-1000));
    throw error;
} finally {
    await browser?.close();
    const stopped = new Promise(resolve => server.once('close', resolve));
    server.kill();
    await stopped;
    if (passed && dirname(directory) === temporaryRoot && basename(directory).startsWith('pslab-trading-sidebar-')) rmSync(directory, { recursive: true, force: true });
}
