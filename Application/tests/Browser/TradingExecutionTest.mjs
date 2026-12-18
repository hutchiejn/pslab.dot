import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes, randomUUID } from 'node:crypto';
import { appendFileSync, closeSync, existsSync, mkdirSync, mkdtempSync, openSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../../', import.meta.url));
const router = fileURLToPath(new URL('TradingFixture.php', import.meta.url));
const local = process.argv.includes('--local');
const ci = !local && process.env.GITHUB_ACTIONS === 'true' && process.platform === 'linux';
const php = local
    ? realpathSync(process.env.PSLAB_QA_PHP || 'C:/ProgramData/envkit/services/php/8.5.13/php.exe')
    : process.env.PSLAB_QA_PHP || 'php';
const phpArgs = local
    ? ['-n', '-d', 'variables_order=EGPCS', '-d', 'display_errors=stderr', '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,mail,exec,shell_exec,system,passthru,popen,proc_open',
        '-d', 'extension_dir=' + join(dirname(php), 'ext'),
        ...['fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip'].flatMap(name => ['-d', 'extension=' + name])]
    : [];
const copierOnly = process.argv.includes('--copier');
const realClock = !copierOnly && process.argv.includes('--real-clock');
assert.ok(!local || !realClock, 'Run the real-clock scheduler check with the Windows Sandbox runner.');
const temporaryRoot = realpathSync(tmpdir());
const directory = mkdtempSync(join(temporaryRoot, 'pslab-trading-'));
const token = randomBytes(16).toString('hex');

const listener = createServer();
await new Promise((resolve, reject) => listener.once('error', reject).listen(0, '127.0.0.1', resolve));
const host = '127.0.0.1:' + listener.address().port;
await new Promise(resolve => listener.close(resolve));
const base = 'http://' + host;
const env = {
    ...(local ? { SystemRoot: process.env.SystemRoot, TEMP: temporaryRoot, TMP: temporaryRoot } : process.env),
    HTTP_PROXY: 'http://127.0.0.1:1',
    HTTPS_PROXY: 'http://127.0.0.1:1',
    NO_PROXY: '127.0.0.1',
    PSYSH_CONFIG: join(directory, 'psysh.php'),
    PSLAB_TRADING_QA_DIR: directory,
    PSLAB_TRADING_QA_URL: base,
    PSLAB_TRADING_QA_TOKEN: token,
    PSLAB_TRADING_QA_LOCAL: local ? '1' : '0',
};
const headers = { 'X-PSLAB-Trading-QA': token };
const logPath = join(directory, 'server.log');
const consoleLog = join(directory, 'console.log');
const workerLog = join(directory, 'worker.log');
const log = openSync(logPath, 'w');
let server;
let worker;
let browser;
let page;
let passed = false;

function runFixture(...args) {
    const result = spawnSync(php, [...phpArgs, router, ...args], { cwd: root, env, encoding: 'utf8', timeout: 30000 });
    appendFileSync(consoleLog, (args[0] === 'schedule' ? result.stdout ?? '' : '') + (result.stderr ?? ''));
    assert.equal(result.status, 0, result.error?.message || `${args.join(' ')}\n${result.stdout}${result.stderr}`);
    return result.stdout;
}

try {
    for (const path of ['sessions', 'views', 'storage/app/public', 'storage/logs']) {
        mkdirSync(join(directory, path), { recursive: true });
    }
    if (local) writeFileSync(join(directory, 'run-token'), token, { flag: 'wx' });
    writeFileSync(env.PSYSH_CONFIG, "<?php return ['configDir' => __DIR__, 'dataDir' => __DIR__];");
    if (!local) {
        const copierTests = ['BotCoinSelectionServiceTest', 'test_copied_symbol_mismatch_rejects_before_order_submission'];
        const backendTests = copierOnly ? copierTests : [
            'Phase13MultiExchangeExecutionTest',
            'BotScheduledMultiTargetSafetyTest',
            'BotScheduledActionReleaseLifecycleTest',
            'ScheduledOpenPositionSpecificSlTpTest',
            'RegisteredExchangeScaleInMatrixTest',
            'BotSlTpDirectionalSafetyTest',
            'SlTpDispatchWorkerPipelineTest',
            ...copierTests,
        ];
        const backend = spawnSync(php, ['vendor/bin/phpunit', '--do-not-cache-result', '--filter', backendTests.join('|')], {
            cwd: root,
            env: {
                ...env,
                DB_CONNECTION: 'sqlite',
                DB_DATABASE: ':memory:',
                ...(ci ? {} : { DATABASE_URL: '', APP_CONFIG_CACHE: join(directory, 'config.php'),
                    APP_ROUTES_CACHE: join(directory, 'routes.php'), VIEW_COMPILED_PATH: join(directory, 'views') }),
                LOG_CHANNEL: 'stderr',
            },
            stdio: 'inherit',
        });
        assert.equal(backend.status, 0, backend.error?.message || 'Trading PHPUnit regression failed.');
    }
    runFixture('seed');
    if (copierOnly) {
        const logo = spawnSync(php, [...phpArgs, '-r', `
            $db = new PDO('sqlite:' . $argv[1]);
            $db->exec("UPDATE exchanges SET logo_url = '/images/icon-logo.svg' WHERE driver = 'binance_futures'");
        `, join(directory, 'trading.sqlite')], { cwd: root, env, encoding: 'utf8' });
        assert.equal(logo.status, 0, logo.stderr);
    }
    server = spawn(php, [...phpArgs, '-S', host, router], { cwd: root, env, stdio: ['ignore', log, log] });
    let pages;
    for (let attempt = 0; attempt < 30 && !pages; attempt++) {
        const response = await fetch(base + '/__qa/pages', { headers, redirect: 'manual', signal: AbortSignal.timeout(1500) }).catch(() => null);
        if (response) {
            assert.ok(response.ok, 'Trading fixture startup returned HTTP ' + response.status);
            pages = await response.json();
        } else {
            assert.equal(server.exitCode, null, 'Trading fixture server stopped during startup.');
            await delay(200);
        }
    }
    assert.ok(pages?.manual?.startsWith(base + '/'), 'The isolated Laravel fixture did not start.');
    browser = await chromium.launch({
        channel: process.env.PSLAB_QA_BROWSER_CHANNEL || (local ? 'chrome' : undefined),
        args: local ? ['--no-proxy-server'] : [],
    });
    const context = await browser.newContext({ extraHTTPHeaders: headers, timezoneId: 'Asia/Singapore', serviceWorkers: 'block' });
    if (!local) await context.route(url => url.origin !== base, route => route.abort());
    page = await context.newPage();
    page.setDefaultTimeout(local ? 15000 : 8000);
    page.setDefaultNavigationTimeout(local ? 35000 : 8000);
    const errors = [];
    if (local) {
        // Chrome's network process may not have direct loopback access on Windows.
        const cdp = await context.newCDPSession(page);
        const assets = new Map();

        async function forward(request, url) {
            const forwarded = new Headers(request.headers);
            forwarded.delete('content-length');
            const response = await fetch(url, {
                method: request.method,
                headers: forwarded,
                body: request.postData,
                redirect: 'manual',
                signal: AbortSignal.timeout(30000),
            });
            const responseHeaders = [...response.headers]
                .filter(([name]) => !['set-cookie', 'content-length', 'transfer-encoding', 'content-encoding'].includes(name))
                .map(([name, value]) => ({ name, value }));
            responseHeaders.push(...response.headers.getSetCookie().map(value => ({ name: 'set-cookie', value })));
            return {
                responseCode: response.status,
                responseHeaders,
                body: Buffer.from(await response.arrayBuffer()).toString('base64'),
            };
        }

        cdp.on('Fetch.requestPaused', async ({ requestId, request }) => {
            try {
                const url = new URL(request.url);
                if (url.origin !== base) {
                    await cdp.send('Fetch.failRequest', { requestId, errorReason: 'BlockedByClient' });
                    return;
                }
                const asset = request.method === 'GET' && /^\/(?:assets|images)\//.test(url.pathname);
                if (asset && !assets.has(url.href)) assets.set(url.href, forward(request, url));
                const result = await (asset ? assets.get(url.href) : forward(request, url));
                if (request.method === 'POST') {
                    appendFileSync(consoleLog, 'POST ' + url.pathname + ': HTTP ' + result.responseCode + '\n');
                }
                await cdp.send('Fetch.fulfillRequest', { requestId, ...result });
            } catch (error) {
                appendFileSync(consoleLog, request.method + ' ' + request.url + ': ' + (error.cause?.message ?? error.message) + '\n');
                await cdp.send('Fetch.failRequest', { requestId, errorReason: 'Failed' }).catch(() => {});
            }
        });
        await cdp.send('Fetch.enable');
    }
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
        if (message.type() !== 'error' || !message.location().url.startsWith(base + '/')) return;
        const content = message.text();
        // The isolated browser blocks the external FingerprintJS script.
        if (content.startsWith('Fingerprint initialization failed: Error: Failed to load FingerprintJS\n')) return;
        errors.push(content);
    });
    page.on('response', response => {
        if (response.status() >= 400 && response.url().startsWith(base + '/')) {
            errors.push(response.status() + ' ' + new URL(response.url()).pathname);
        }
    });

    async function visit(name) {
        const response = await page.goto(pages[name], { waitUntil: 'domcontentloaded' });
        assert.equal(response.status(), 200, name + ' Bot Details');
    }

    function inspect(name, operation = 'tinker', params = {}) {
        const price = String(params.price ?? 50000);
        if (operation === 'schedule') {
            runFixture('schedule', name, price, params.due ? 'due' : '');
            return JSON.parse(runFixture('tinker', name));
        }
        return JSON.parse(runFixture(operation, name, price));
    }

    async function submit(button, path, expected = 200) {
        const reloaded = page.waitForEvent('framenavigated', {
            predicate: frame => frame === page.mainFrame(), timeout: local ? 35000 : 10000,
        }).catch(error => error);
        const [response] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname.endsWith(path),
                { timeout: local ? 30000 : 8000 }),
            button.click(),
        ]);
        if (response.status() !== expected) {
            assert.fail(path + ' returned ' + response.status() + ' ' + (await response.text()).slice(0, 500));
        }
        if (expected === 200) {
            const result = await response.json();
            assert.equal(result.status, 'success', JSON.stringify(result));
        }
        const navigation = await reloaded;
        if (navigation instanceof Error) throw navigation;
        await page.waitForLoadState('domcontentloaded');
    }

    async function reviewOpenPosition(direction = 'long') {
        await page.getByRole('button', { name: 'Open Position', exact: true }).click();
        const modal = page.locator('#botOpenPositionModal');
        await modal.getByRole('combobox', { name: 'Direction' }).selectOption(direction);
        await modal.getByRole('button', { name: 'Review Order' }).click();
        const confirmation = page.getByRole('dialog', { name: 'Confirm Open Position' });
        await confirmation.waitFor();
        assert.equal((await confirmation.locator('#botOpenPositionDirection').innerText()).toLowerCase(), direction);
        return confirmation;
    }

    async function openPosition(expected = 200, direction = 'long') {
        const confirmation = await reviewOpenPosition(direction);
        await submit(confirmation.getByRole('button', { name: 'Confirm Open', exact: true }), '/open-position', expected);
    }

    function assertFill(state, execution, { reduceOnly = false, status = 'completed' } = {}) {
        assert.equal(execution?.status, status, JSON.stringify(state));
        assert.ok(execution.client_order_id);
        assert.ok(execution.exchange_order_id);
        const order = state.orders.find(row => row.client_order_id === execution.client_order_id);
        assert.ok(order, 'No matching simulator order for ' + execution.client_order_id);
        assert.equal(order.exchange_order_id, execution.exchange_order_id);
        assert.equal(order.status, 'FILLED');
        assert.equal(order.reduce_only, reduceOnly);
        assert.ok(order.quantity > 0);
        return order;
    }

    async function createSchedule(name, action, trigger, value, takeProfit = null) {
        await visit(name);
        await page.getByRole('button', { name: 'Schedule Action', exact: true }).click();
        await page.locator('#botScheduledAction').selectOption(action);
        if (action === 'open') await page.locator('#botScheduledPositionType').selectOption('long');
        await page.locator('#botScheduledTriggerType').selectOption(trigger);
        if (trigger === 'datetime') {
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Singapore', year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
            }).formatToParts(value ?? Date.now() + 86400000);
            const part = type => parts.find(item => item.type === type).value;
            const date = ['year', 'month', 'day'].map(part).join('-');
            const time = value === undefined ? '12:00' : part('hour') + ':' + part('minute');
            await page.locator('#botScheduledFor').fill(date + 'T' + time);
        } else if (trigger === 'target_price') {
            await page.locator('#botScheduledTargetPrice').fill(String(value));
        } else {
            await page.locator('#botScheduledPercentage').fill(String(value));
        }
        if (takeProfit !== null) {
            await page.locator('#botScheduledSlTpEnabled').check();
            await page.locator('#botScheduledTakeProfitPercentage').fill(String(takeProfit));
        }
        await submit(page.locator('#botScheduleActionModal button[type=submit]'), '/scheduled-actions');
        const state = inspect(name);
        const schedule = state.schedules.at(-1);
        assert.equal(schedule.status, 'pending');
        assert.equal(schedule.trigger_type, trigger);
        assert.equal(schedule.action, action);
        assert.equal(schedule.user_timezone, 'Asia/Singapore');
        return state;
    }

    function assertScheduledFill(executed, existingOrders, closing) {
        const schedule = executed.schedules.at(-1);
        assert.equal(schedule.status, 'executed', JSON.stringify(schedule));
        const position = executed.positions.find(position => position.id === schedule.bot_position_id);
        assert.ok(position, 'The executed schedule must link to its position.');
        assert.equal(executed.orders.length, existingOrders + 1);
        const order = assertFill(executed, executed.executions.at(-1), { reduceOnly: closing });
        return { position, order };
    }

    function verifySchedule(name, initial, params, closing = false) {
        const pending = inspect(name, 'schedule');
        assert.equal(pending.schedules.at(-1).status, 'pending', JSON.stringify(pending.schedules));
        assert.equal(pending.orders.length, initial.orders.length);
        const executed = inspect(name, 'schedule', params);
        assertScheduledFill(executed, initial.orders.length, closing);
        assert.equal(inspect(name, 'schedule', params).orders.length, executed.orders.length, 'Scheduler retry duplicated the order');
        return executed;
    }

    async function verifyRealClockSchedule(action, previousPosition) {
        const closing = action === 'close';
        // The form stores whole minutes. Leave enough time to submit and inspect the pending row.
        const due = Math.ceil((Date.now() + 45000) / 60000) * 60000;
        const initial = await createSchedule('clock', action, 'datetime', due);
        const schedule = initial.schedules.at(-1);
        const existingOrders = closing ? 1 : 0;
        assert.equal(Date.parse(schedule.scheduled_at), due);
        assert.equal(initial.orders.length, existingOrders);
        if (closing) assert.equal(schedule.bot_position_id, previousPosition.id);
        console.log('Waiting for real-clock ' + action + ' at ' + schedule.scheduled_at);

        await delay(Math.max(0, due - Date.now() - 8000));
        const before = inspect('clock');
        assert.ok(Date.now() < due, 'Could not inspect the action before its due time.');
        assert.equal(before.schedules.at(-1).status, 'pending');
        assert.equal(before.orders.length, existingOrders);

        let status;
        do {
            assert.equal(worker.exitCode, null, 'The isolated scheduler worker exited.');
            status = inspect('clock').schedules.at(-1);
            assert.equal(status.id, schedule.id);
            assert.ok(['pending', 'executing', 'executed'].includes(status.status), JSON.stringify(status));
            if (status.status === 'executed') break;
            await delay(1800);
        } while (Date.now() < due + 30000);
        assert.equal(status.status, 'executed', action + ' did not execute within 30 seconds of the due minute.');
        const executedAt = Date.parse(status.executed_at);
        assert.ok(executedAt >= due && executedAt <= due + 30000, 'Unexpected execution time: ' + status.executed_at);

        const { position, order } = assertScheduledFill(inspect('clock'), existingOrders, closing);
        assert.equal(order.quantity, Number(position.contracts));
        if (closing) assert.equal(position.close_source, 'scheduled_action');
        console.log('PASS real-clock ' + action + ' at ' + status.executed_at + ' with Tinker fill ' + order.exchange_order_id);
        return position;
    }

    async function verifyTradingExecution() {
        await visit('manual');
        const openForm = page.locator('#botOpenPositionForm');
        const invalidOpen = await page.request.post(await openForm.getAttribute('action'), {
            headers: { Accept: 'application/json' },
            maxRedirects: 0,
            form: {
                _token: await openForm.locator('[name=_token]').getAttribute('value'),
                position_type: 'invalid',
                open_request_id: 'invalid',
            },
        });
        assert.equal(invalidOpen.status(), 422, await invalidOpen.text());
        assert.deepEqual(Object.keys((await invalidOpen.json()).errors).sort(), ['open_request_id', 'position_type']);
        assert.deepEqual(inspect('manual').orders, []);
        assert.deepEqual(inspect('manual').positions, []);

        const openRequests = [];
        const captureOpen = request => {
            if (request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/open-position')) {
                openRequests.push(request);
            }
        };
        page.on('request', captureOpen);
        try {
            const confirmation = await reviewOpenPosition('short');
            assert.match(await confirmation.innerText(), /Short position for BTCUSDT/);
            assert.equal(openRequests.length, 0);
            await confirmation.getByRole('button', { name: 'Back', exact: true }).click();
            const selection = page.getByRole('dialog', { name: 'Open Position', exact: true });
            assert.equal(await selection.getByRole('combobox', { name: 'Direction' }).inputValue(), 'short');
            await selection.getByRole('button', { name: 'Cancel', exact: true }).click();
            await selection.waitFor({ state: 'hidden' });

            const dismissed = await reviewOpenPosition('short');
            await dismissed.getByRole('button', { name: 'Confirm Open', exact: true }).click({ trial: true });
            await page.keyboard.press('Escape');
            await dismissed.waitFor({ state: 'hidden' });
            await page.waitForFunction(() => document.activeElement?.id === 'botOpenPositionTrigger');
            assert.equal(openRequests.length, 0);
            assert.deepEqual(inspect('manual').orders, []);
            assert.deepEqual(inspect('manual').positions, []);

            await openPosition(200, 'short');
            assert.equal(openRequests.length, 1);
        } finally {
            page.off('request', captureOpen);
        }
        console.log('PASS Open Position review shows the direction and symbol, Back preserves the choice, cancellation sends no POST, and Confirm Open sends exactly one');
        const opened = inspect('manual');
        assert.equal(opened.positions.length, 1);
        assert.equal(opened.positions[0].type, 'short');
        const entry = assertFill(opened, opened.executions[0]);
        assert.equal(Number(opened.positions[0].contracts), entry.quantity);
        assert.deepEqual([entry.symbol, entry.side, entry.quantity], ['BTCUSDT', 'SELL', 0.02]);
        await page.locator('[data-bot-close-position-trigger]').waitFor();

        const scaleForm = page.locator('#botScaleInForm');
        const invalidScale = await page.request.post(await scaleForm.getAttribute('action'), {
            headers: { Accept: 'application/json' },
            maxRedirects: 0,
            form: { _token: await scaleForm.locator('[name=_token]').getAttribute('value'),
                scale_in_request_id: randomUUID(), margin_percentage: '101' },
        });
        assert.equal(invalidScale.status(), 422, await invalidScale.text());
        assert.deepEqual(Object.keys((await invalidScale.json()).errors), ['margin_percentage']);
        assert.deepEqual(inspect('manual'), opened, 'Rejected scale-in must leave the position and orders unchanged');
        console.log('PASS invalid direction, request ID and scale-in percentage returned 422 without an order');

        await page.getByRole('button', { name: 'Scale In', exact: true }).click();
        await page.locator('#botScaleInPercentage').fill('10');
        await submit(page.locator('#botScaleInModal').getByRole('button', { name: 'Confirm Scale-In' }), '/scale-in');
        const scaled = inspect('manual');
        const scaleOrder = assertFill(scaled, scaled.scale_ins.at(-1), { status: 'filled' });
        assert.deepEqual([scaleOrder.symbol, scaleOrder.side, scaleOrder.quantity], ['BTCUSDT', 'SELL', 0.002]);
        assert.equal(scaled.positions[0].id, opened.positions[0].id);
        assert.equal(Number(scaled.positions[0].contracts), Number((Number(opened.positions[0].contracts) + scaleOrder.quantity).toFixed(8)));

        await page.locator('[data-bot-close-position-trigger]').click();
        await submit(page.locator('#botClosePositionConfirmModal button[type=submit]'), '/close-position');
        const closed = inspect('manual');
        assert.equal(closed.positions[0].close_source, 'manual_ui');
        const exit = assertFill(closed, closed.executions.at(-1), { reduceOnly: true });
        assert.deepEqual([exit.symbol, exit.side, exit.quantity], ['BTCUSDT', 'BUY', Number(scaled.positions[0].contracts)]);
        await page.getByRole('button', { name: 'Open Position', exact: true }).waitFor();
        console.log('PASS manual open, scale-in and reduce-only close, matched to simulator fills');

        const cancelled = await createSchedule('scheduled', 'open', 'datetime');
        await page.locator('[data-scheduled-action-cancel-trigger]:visible').click();
        await submit(page.locator('#botScheduledActionCancelModal button[type=submit]'), '/scheduled-actions/' + cancelled.schedules[0].id);
        const afterCancel = inspect('scheduled', 'schedule', { due: '1' });
        assert.equal(afterCancel.schedules[0].status, 'cancelled');
        assert.equal(afterCancel.orders.length, 0);

        const scheduledOpen = verifySchedule('scheduled', await createSchedule('scheduled', 'open', 'datetime'), { due: '1' });
        assert.equal(scheduledOpen.positions.length, 1);
        const scheduledClose = await createSchedule('scheduled', 'close', 'datetime');
        assert.equal(scheduledClose.schedules.at(-1).bot_position_id, scheduledOpen.positions[0].id);
        const scheduledClosed = verifySchedule('scheduled', scheduledClose, { due: '1' }, true);
        assert.equal(scheduledClosed.positions[0].close_source, 'scheduled_action');

        for (const [name, trigger, value, price] of [
            ['target', 'target_price', 51000, 51000],
            ['rise', 'price_increase_percentage', 2, 51000],
            ['fall', 'price_decrease_percentage', 2, 49000],
        ]) {
            const takeProfit = name === 'target' ? 1 : null;
            const initial = await createSchedule(name, 'open', trigger, value, takeProfit);
            const result = verifySchedule(name, initial, { price });
            assert.equal(result.positions.length, 1);
            if (takeProfit !== null) {
                assert.equal(initial.schedules.at(-1).sl_tp_config.take_profit.value, takeProfit);
                assert.deepEqual(result.positions[0].sl_tp_config, initial.schedules.at(-1).sl_tp_config);
                const protectedClose = inspect(name, 'sltp', { price });
                assert.equal(protectedClose.positions[0].close_reason, 'take_profit');
                assertFill(protectedClose, protectedClose.executions.at(-1), { reduceOnly: true });
            }
        }
        console.log('PASS scheduled open, close, cancellation, price triggers and retries');

        for (const [reason, price] of [['take_profit', 52000], ['stop_loss', 48000]]) {
            await visit(reason);
            await openPosition();
            const initial = inspect(reason);
            assertFill(initial, initial.executions[0]);
            await page.locator('#bot-sltp-tab').click();
            const form = page.locator('#botSlTpForm');
            await form.locator('#slTpActive').check();
            await form.locator('[name=' + reason + '_type]').selectOption('percentage');
            await form.locator('[name=' + reason + '_value]').fill('1');
            await submit(form.getByRole('button', { name: 'Save SL/TP Settings' }), '/sl-tp');
            const unchanged = inspect(reason, 'sltp');
            assert.equal(unchanged.orders.length, 1);
            const protectedClose = inspect(reason, 'sltp', { price });
            assert.equal(protectedClose.positions[0].close_reason, reason);
            assertFill(protectedClose, protectedClose.executions.at(-1), { reduceOnly: true });
        }
        console.log('PASS stop-loss and take-profit settings and triggered reduce-only fills');

        await visit('partial');
        await openPosition(302);
        const toast = page.locator('.vironeer-toast-error').filter({ hasText: 'Insufficient balance' });
        await toast.waitFor({ state: 'visible' });
        assert.match(await toast.innerText(), /1 of 2/);
        const partial = inspect('partial');
        assert.equal(partial.positions.length, 1);
        assert.deepEqual(partial.orders.map(order => order.status), ['FILLED', 'REJECTED']);
        assertFill(partial, partial.executions.find(execution => execution.status === 'completed'));
        console.log('PASS multi-exchange partial open and account-specific error');

        await page.getByRole('button', { name: 'Scale In', exact: true }).click();
        await page.locator('#botScaleInPercentage').fill('10');
        await submit(page.locator('#botScaleInModal').getByRole('button', { name: 'Confirm Scale-In' }), '/scale-in');
        const scaledPartial = inspect('partial');
        assert.deepEqual(scaledPartial.positions.map(position => position.id), partial.positions.map(position => position.id));
        assert.equal(scaledPartial.orders.length, partial.orders.length + 1, 'A flat target must receive no order');
        const partialScaleOrder = assertFill(scaledPartial, scaledPartial.scale_ins.at(-1), { status: 'filled' });
        assert.equal(partialScaleOrder.account, partial.orders[0].account);
        console.log('PASS manual multi-exchange Scale-In only adds to the open target');
    }

    async function verifyCloseReconciliation() {
        const phaseFile = join(directory, 'reconciliation-phase');
        writeFileSync(phaseFile, 'partial');
        await visit('reconciliation');
        await openPosition();

        const form = page.locator('#botClosePositionForm');
        const closeUrl = await form.getAttribute('action');
        const fields = await form.evaluate(element => Object.fromEntries(new FormData(element)));
        const replayClose = async expected => {
            const response = await page.request.post(closeUrl, {
                headers: { Accept: 'application/json' },
                form: fields,
                maxRedirects: 0,
            });
            assert.equal(response.status(), 200, await response.text());
            const result = await response.json();
            assert.equal(result.status, expected, JSON.stringify(result));
        };

        await page.locator('[data-bot-close-position-trigger]').click();
        const [response] = await Promise.all([
            page.waitForResponse(response => response.url() === closeUrl && response.request().method() === 'POST'),
            page.locator('#botClosePositionConfirmModal button[type=submit]').click(),
        ]);
        assert.equal(response.status(), 200);
        const result = await response.json();
        assert.equal(result.status, 'pending', JSON.stringify(result));
        const partial = inspect('reconciliation');
        assert.deepEqual(partial.executions.map(row => row.status), ['completed', 'unknown']);
        const submitted = partial.orders.filter(row => row.reduce_only);
        assert.equal(submitted.length, 1);
        assert.equal(partial.executions.at(-1).client_order_id, submitted[0].client_order_id);
        assert.equal(partial.positions.length, 1);
        assert.equal(partial.positions[0].close_source, null);
        assert.equal(partial.accounting.price_exit, null);
        await replayClose('pending');
        assert.deepEqual(inspect('reconciliation'), partial, 'A partial-fill replay must leave positions and orders unchanged');

        writeFileSync(phaseFile, 'filled');
        await replayClose('success');
        const pending = inspect('reconciliation');
        assert.equal(pending.positions[0].close_status, 'pending_sync');
        assert.equal(pending.accounting.price_exit, null);
        assert.equal(pending.accounting.close_client_order_id, submitted[0].client_order_id);
        assert.equal(pending.accounting.close_exchange_order_id, submitted[0].exchange_order_id);
        assert.deepEqual(pending.orders, partial.orders);
        console.log('PASS timed-out close stayed unresolved through a partial fill and recovered the original order after a full fill');

        const dashboard = async (pnl, trades) => {
            const response = await page.goto(pages.dashboard, { waitUntil: 'domcontentloaded' });
            assert.equal(response.status(), 200, 'Trading dashboard: ' + (await response.text()).slice(0, 300));
            const metrics = page.getByRole('region', { name: 'Overall bot performance' });
            const pnlValue = metrics.locator('.bot-metric').filter({ hasText: 'Overall P&L' }).locator('.acx-stat-value');
            assert.equal((await pnlValue.innerText()).replace(/\s+/g, ' ').trim(), pnl);
            const closed = metrics.locator('.bot-metric').filter({ hasText: 'Win Rate / Closed Trades' });
            assert.equal(await closed.locator('.acx-metric-meta').innerText(), trades + ' trades');
        };
        assert.deepEqual(JSON.parse(runFixture('accounting-worker')), { queued: [1], failed: 0 });
        const retry = inspect('reconciliation');
        assert.equal(retry.positions[0].close_status, 'pending_sync');
        assert.match(retry.accounting.close_sync_error, /accounting is still pending/);
        assert.equal(retry.dashboard.total_trades, 0);
        await dashboard('0.00 USDT', 0);
        console.log('PASS the queue retried delayed close accounting and the dashboard excluded the pending position');

        writeFileSync(phaseFile, 'accounting');
        assert.deepEqual(JSON.parse(runFixture('accounting-worker')), { queued: [], failed: 0 });
        const synced = inspect('reconciliation');
        assert.equal(synced.positions[0].id, pending.positions[0].id);
        assert.equal(synced.positions[0].close_status, 'synced');
        assert.equal(synced.accounting.close_sync_error, null);
        assert.equal(Number(synced.accounting.price_exit), 51000);
        assert.equal(Number(synced.accounting.gross_pnl), 20);
        assert.equal(Number(synced.accounting.pnl), 19);
        assert.equal(Number(synced.accounting.close_fee_amount), 0.6);
        assert.equal(synced.accounting.close_fee_asset, 'USDT');
        const details = synced.accounting.closing_data.final_sync.data;
        assert.equal(details.funding_fee_total, -0.4);
        assert.deepEqual(details.funding_fee_rows.map(row => row.income), [-0.4]);
        assert.deepEqual(synced.close_history.map(Number), [19]);
        for (const totals of [synced.totals, synced.dashboard]) {
            assert.deepEqual([Number(totals.cumulative_pnl), totals.total_trades, totals.total_wins], [19, 1, 1]);
        }
        await dashboard('+19.00 USDT', 1);
        await page.waitForFunction(() => window.Chart?.getChart('botDashboardContributionChart'));
        assert.deepEqual(await page.evaluate(() => Chart.getChart('botDashboardContributionChart').data.datasets[1].data), [19]);
        await replayClose('success');
        assert.deepEqual(JSON.parse(runFixture('accounting-worker', 'replay')), { queued: [], failed: 0 });
        assert.deepEqual(inspect('reconciliation'), synced, 'Replaying the close and its sync job must preserve orders and realized totals');
        console.log('PASS realized dashboard P&L was +19.00 USDT after fees and in-position funding, with one closed trade and no duplicate orders or accounting');
    }

    if (local && !copierOnly) await verifyCloseReconciliation();
    if (!copierOnly) await verifyTradingExecution();
    if (local && !copierOnly) {
        await visit('binance_timestamp');
        await openPosition(200, 'short');
        const opened = inspect('binance_timestamp');
        assert.equal(opened.positions.length, 1);
        await page.locator('[data-bot-close-position-trigger]').click();
        await submit(page.locator('#botClosePositionConfirmModal button[type=submit]'), '/close-position');
        const closed = inspect('binance_timestamp');
        assert.equal(closed.positions[0].close_source, 'manual_ui');
        assert.equal(closed.orders.length, opened.orders.length + 1);
        const order = assertFill(closed, closed.executions.at(-1), { reduceOnly: true });
        assert.deepEqual([order.symbol, order.side, order.quantity], ['ETHUSDT', 'BUY', Number(opened.positions[0].contracts)]);
        console.log('PASS Binance recovered from HTTP 400 / -1021 and closed ETHUSDT with exactly one reduce-only order');
    }
    if (local && !copierOnly) {
        await visit('bybit_timestamp');
        const before = inspect('bybit_timestamp');
        assert.deepEqual(before.positions, []);
        await openPosition();
        const opened = inspect('bybit_timestamp');
        assert.equal(opened.positions.length, 1);
        assert.equal(opened.orders.length, before.orders.length + 1);
        assert.equal(opened.executions.length, 1);
        const order = assertFill(opened, opened.executions[0]);
        assert.deepEqual([order.symbol, order.side], ['ETHUSDT', 'BUY']);
        console.log('PASS Bybit recovered from an HTTP 200 / 10002 position rejection and opened ETHUSDT with exactly one order');
    }

    await page.setExtraHTTPHeaders({ ...headers, 'X-PSLAB-Trading-QA-Role': 'copier' });
    await visit('coin_invite');
    const availableCoins = page.locator('.bot-copy-note').filter({ hasText: 'Available to copy' });
    assert.match(await availableCoins.innerText(), /BTCUSDT/);
    assert.doesNotMatch(await availableCoins.innerText(), /SOLUSDT/);
    const copyCoin = page.getByLabel('Coin to copy');
    assert.equal(await copyCoin.inputValue(), 'BTCUSDT');
    assert.equal(await copyCoin.getAttribute('readonly'), '');
    const copyForm = copyCoin.locator('xpath=ancestor::form');
    const invitePath = new URL(pages.coin_invite).pathname;
    await copyForm.locator('[name="name"]').fill('Trading QA Coin Copier');
    const primaryExchange = copyForm.locator('#copyExchangeAccount');
    const binanceOption = primaryExchange.getByRole('option', { name: /Copier Binance Futures/ });
    const binanceId = await binanceOption.getAttribute('value');
    const accountPicker = page.locator('#copyExchangeAccount + .bot-rich-select-ui');
    const pickerButton = accountPicker.locator('.bot-rich-select-button');
    try {
        await pickerButton.click();
    } catch (error) {
        const geometry = await pickerButton.evaluate(button => {
            const rect = button.getBoundingClientRect();
            const target = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
            const footer = document.querySelector('footer');
            const copyPage = document.querySelector('.bot-copy-page');
            return { button: rect.toJSON(), target: target?.className, footer: footer?.getBoundingClientRect().toJSON(),
                copyPage: copyPage?.getBoundingClientRect().toJSON(), viewport: [innerWidth, innerHeight],
                parent: button.parentElement?.getBoundingClientRect().toJSON() };
        });
        console.error('Copy picker layout geometry:', JSON.stringify(geometry));
        throw error;
    }
    const binanceItem = page.locator('.bot-select-menu-item[data-value="' + binanceId + '"]');
    if (copierOnly) {
        assert.equal(await binanceItem.locator('img').getAttribute('src'), '/images/icon-logo.svg');
        assert.ok(await page.locator('.bot-select-menu-item').filter({ hasText: 'Copier Bybit Futures' }).locator('.bot-select-logo-fallback').isVisible(), 'missing logo uses the standard fallback');
    }
    await page.getByRole('textbox', { name: 'Search exchange accounts', exact: true }).fill('Binance');
    await binanceItem.click();
    assert.equal(await primaryExchange.inputValue(), binanceId);
    if (copierOnly) {
        const selectedLogo = accountPicker.locator('.bot-rich-select-button img');
        assert.equal(await selectedLogo.getAttribute('src'), '/images/icon-logo.svg');
        await selectedLogo.evaluate(image => image.decode());
        assert.equal(await page.locator('label[for="copyTarget' + binanceId + '"] img').getAttribute('src'), '/images/icon-logo.svg');
        assert.equal(await page.locator('[data-copy-target-card][data-account-id="' + binanceId + '"] strong img').getAttribute('src'), '/images/icon-logo.svg');
    }
    await copyForm.getByRole('checkbox', { name: /Copier Bybit Futures/ }).check();
    for (const target of await copyForm.locator('[data-copy-target-card]:visible').all()) {
        await target.locator('input[name$="[investment_value]"]').fill('100');
        await target.locator('input[name$="[leverage]"]').fill('10');
    }
    const copyScreenshots = local ? join(directory, 'copy-trade') : join(root, '../output/playwright/copy-trade');
    mkdirSync(copyScreenshots, { recursive: true });
    assert.equal(await page.locator('.bot-copy-stat.bot-metric').count(), 4);
    for (const theme of local ? [] : ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.waitForTimeout(250);
            const panelStyle = await page.locator('.bot-copy-page .bot-panel').first().evaluate(element => {
                const style = getComputedStyle(element);
                return { background: style.backgroundColor, border: style.borderTopColor, radius: style.borderRadius };
            });
            for (const card of await page.locator('.bot-copy-page .bot-metric:visible').all()) {
                await card.hover();
                assert.deepEqual(await card.evaluate(element => {
                    const style = getComputedStyle(element);
                    return { background: style.backgroundColor, border: style.borderTopColor, radius: style.borderRadius };
                }), panelStyle, theme + ' copy cards use the standard bot surface and border');
                assert.equal(await card.evaluate(element => getComputedStyle(element).backgroundImage), 'none');
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), theme + ' copy form fits the viewport');
            await page.evaluate(() => scrollTo(0, 0));
            await page.screenshot({ path: join(copyScreenshots, theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    await copyForm.getByRole('button', { name: 'Start Copying This Bot' }).click();
    const consent = page.getByRole('dialog', { name: 'Terms & trading risks' });
    const agree = consent.getByRole('button', { name: 'Agree and Start Copying' });
    await agree.waitFor();
    assert.equal(await agree.isEnabled(), false);
    await consent.getByRole('checkbox').check();
    await submit(agree, invitePath + '/accept');
    const copyRow = page.getByRole('row').filter({ hasText: 'Trading QA Coin Copier' });
    assert.match(await copyRow.innerText(), /Copied[\s\S]*BTCUSDT[\s\S]*2 execution targets/);
    pages.coin_copier = new URL(await copyRow.getByRole('link', { name: 'Details' }).getAttribute('href'), page.url()).href;
    console.log('PASS invite submission creates a BTCUSDT copy bot with two exchange targets');
    await page.setExtraHTTPHeaders(headers);

    await visit('coin_parent');
    await page.locator('#bot-shares-tab').click();
    const copiersPanel = page.locator('#bot-shares-pane .bot-panel').filter({ has: page.getByRole('heading', { name: /Active Copiers/ }) });
    const copierActions = copiersPanel.locator('[data-bs-toggle="dropdown"]').first();
    const copierMenu = copiersPanel.locator('.dropdown-menu').first();
    const actionScreenshots = local ? join(directory, 'copier-actions') : join(root, '../output/playwright/copier-actions');
    mkdirSync(actionScreenshots, { recursive: true });
    for (const theme of local ? [] : ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await copierActions.click();
            await copierMenu.waitFor({ state: 'visible' });
            await page.waitForTimeout(150);
            assert.equal(await copierMenu.evaluate(menu => getComputedStyle(menu).position), 'fixed');
            const geometry = await copierMenu.evaluate(menu => {
                const rect = menu.getBoundingClientRect();
                const table = menu.closest('.table-responsive');
                const bounds = table.getBoundingClientRect();
                const items = Array.from(menu.querySelectorAll('.dropdown-item'));
                return { outside: rect.bottom > bounds.bottom + 1 || rect.top < bounds.top - 1,
                    reachable: items.every(item => {
                        const r = item.getBoundingClientRect();
                        return item.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
                    }), scrollable: table.scrollHeight > table.clientHeight + 1 };
            });
            assert.equal(geometry.outside, true, 'copier menu extends outside its table');
            assert.equal(geometry.reachable, true, 'every menu item is visible and clickable outside the scroll container');
            assert.equal(geometry.scrollable, false, 'opening the menu does not create a vertical table scrollbar');
            await page.screenshot({ path: join(actionScreenshots, theme + '-' + width + '.png'), animations: 'disabled' });
            await page.keyboard.press('Escape');
            await copierMenu.waitFor({ state: 'hidden' });
        }
    }
    await copierActions.click();
    await copierMenu.getByRole('button', { name: /Details/ }).click();
    const copierDetails = page.locator('[id^="copierDetailModal"].show');
    await copierDetails.waitFor({ state: 'visible' });
    await copierDetails.getByRole('button', { name: 'Close', exact: true }).first().click();
    await copierDetails.waitFor({ state: 'hidden' });
    await copierActions.click();
    await copierMenu.getByRole('button', { name: /Disable/ }).click();
    await page.locator('#copierToggleModal').waitFor({ state: 'visible' });
    await page.locator('#copierToggleModal').getByRole('button', { name: 'Cancel', exact: true }).click();
    await page.locator('#copierToggleModal').waitFor({ state: 'hidden' });
    console.log(local ? 'PASS copier Details and Disable modals'
        : 'PASS copier menus escape table clipping, support Escape and preserve Details/Disable modals in both themes and widths');

    await visit('coin_create');
    await page.locator('#parent-trade-symbols').waitFor({ state: 'visible' });

    const selectedCoins = picker => picker.evaluate(select => Array.from(select.selectedOptions, option => option.value).sort());
    const parentCoins = page.locator('#parent-trade-symbols');
    await visit('coin_edit');
    assert.deepEqual(await selectedCoins(parentCoins), ['BTCUSDT', 'SOLUSDT']);
    for (const coins of [[], ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']]) {
        await parentCoins.selectOption(coins);
        await page.locator('[data-step="4"]').click();
        await submit(page.getByRole('button', { name: 'Save Changes' }), new URL(pages.coin_parent).pathname, 302);
        assert.equal(page.url(), pages.coin_parent, (await page.locator('.alert-danger, small.text-danger').allTextContents()).join('\n'));
        await visit('coin_edit');
        assert.deepEqual(await selectedCoins(parentCoins), coins);
    }

    await page.setExtraHTTPHeaders({ ...headers, 'X-PSLAB-Trading-QA-Role': 'copier' });
    await visit('coin_copier');
    const copierCoins = page.locator('#child-symbol-filter');
    const preferredCoins = page.locator('[data-copier-preferred-coins]');
    assert.equal(await copierCoins.isVisible(), false, 'coin selector is dismissed after starting a copy');
    assert.match(await preferredCoins.innerText(), /BTCUSDT/);
    assert.doesNotMatch(await preferredCoins.innerText(), /All parent coins|ETHUSDT|SOLUSDT/);
    await page.getByRole('button', { name: 'Edit Preferences', exact: true }).click();
    await page.locator('#copierCoinPreferenceEditor.collapse.show').waitFor({ state: 'visible' });
    assert.deepEqual(await selectedCoins(copierCoins), ['BTCUSDT']);
    assert.deepEqual(await copierCoins.locator('option').evaluateAll(options => options.map(option => option.value).sort()),
        ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']);
    await copierCoins.selectOption(['ETHUSDT']);
    await page.locator('#copierCoinPreferenceEditor').getByRole('link', { name: 'Cancel', exact: true }).click();
    await page.waitForLoadState('networkidle');
    await copierCoins.waitFor({ state: 'hidden' });
    assert.deepEqual(await selectedCoins(copierCoins), ['BTCUSDT'], 'cancel restores the saved preference');

    await page.getByRole('button', { name: 'Edit Preferences', exact: true }).click();
    await page.locator('#copierCoinPreferenceEditor.collapse.show').waitFor({ state: 'visible' });
    await copierCoins.evaluate(select => select.append(new Option('INVALIDUSDT', 'INVALIDUSDT')));
    await copierCoins.selectOption(['INVALIDUSDT']);
    await submit(page.getByRole('button', { name: 'Save Coin Preferences' }), '/copy-symbol-filter', 302);
    assert.ok(await copierCoins.isVisible(), 'validation errors keep the editor open');
    assert.match(await page.locator('#copierCoinPreferenceEditor .text-danger').innerText(), /not a selected parent bot symbol/);
    assert.match(await preferredCoins.innerText(), /BTCUSDT/, 'invalid preferences do not replace saved coins');
    await page.locator('#copierCoinPreferenceEditor').getByRole('link', { name: 'Cancel', exact: true }).click();
    await page.waitForLoadState('networkidle');
    await copierCoins.waitFor({ state: 'hidden' });
    assert.deepEqual(await selectedCoins(copierCoins), ['BTCUSDT'], 'cancel also restores saved coins after validation errors');

    const coinScreenshots = local ? join(directory, 'copier-preferences') : join(root, '../output/playwright/copier-preferences');
    mkdirSync(coinScreenshots, { recursive: true });
    const preferencePanel = page.locator('.bot-panel').filter({ has: page.getByRole('heading', { name: 'Copier Coin Preferences', exact: true }) });
    for (const theme of local ? [] : ['dark', 'light']) {
        await page.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 950 });
            await preferencePanel.screenshot({ path: join(coinScreenshots, theme + '-' + width + '-saved.png'), animations: 'disabled' });
            await page.getByRole('button', { name: 'Edit Preferences', exact: true }).click();
            await page.locator('#copierCoinPreferenceEditor.collapse.show').waitFor({ state: 'visible' });
            await preferencePanel.screenshot({ path: join(coinScreenshots, theme + '-' + width + '-edit.png'), animations: 'disabled' });
            await page.locator('#copierCoinPreferenceEditor').getByRole('link', { name: 'Cancel', exact: true }).click();
            await page.waitForLoadState('networkidle');
            await copierCoins.waitFor({ state: 'hidden' });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'coin preferences fit the viewport');
        }
    }

    async function saveCopierCoins(coins) {
        await page.getByRole('button', { name: 'Edit Preferences', exact: true }).click();
        await page.locator('#copierCoinPreferenceEditor.collapse.show').waitFor({ state: 'visible' });
        await copierCoins.selectOption(coins);
        await submit(page.getByRole('button', { name: 'Save Coin Preferences' }), '/copy-symbol-filter', 302);
        await visit('coin_copier');
        assert.equal(await copierCoins.isVisible(), false, 'saving dismisses the selector');
        assert.deepEqual(await selectedCoins(copierCoins), coins);
        const displayed = await preferredCoins.innerText();
        if (!coins.length) assert.match(displayed, /All parent coins/);
        else {
            assert.doesNotMatch(displayed, /All parent coins/);
            for (const coin of ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']) assert.equal(displayed.includes(coin), coins.includes(coin));
        }
    }

    const ledgerPath = join(directory, 'orders.jsonl');
    const readOrders = () => existsSync(ledgerPath)
        ? readFileSync(ledgerPath, 'utf8').trim().split('\n').map(JSON.parse)
        : [];
    let coinAlertId = 0;
    function coinAlert(symbol, closing = false) {
        return {
            alert_id: 'coin-preferences-' + ++coinAlertId, timestamp: new Date().toISOString(), symbol,
            message: closing ? 'Action: Long Exit' : 'Action: Long Entry',
            side: closing ? 'sell' : 'buy', webhook_id: pages.coin_webhook_id,
        };
    }

    async function sendCoinAlert(data, expectedStatus) {
        const response = await context.request.post(pages.coin_webhook, { data, maxRedirects: 0 });
        const result = await response.json();
        assert.equal(response.status(), expectedStatus, JSON.stringify(result));
        return result;
    }

    async function verifyBtcFills({ closing = false, copied = true, repeat = false } = {}) {
        const before = readOrders().length;
        const payload = coinAlert('BTCUSDT', closing);
        const accepted = await sendCoinAlert(payload, 202);
        assert.equal(accepted.status, 'pending');
        assert.ok(accepted.event_id);
        assert.equal(readOrders().length, before, 'Order should wait for the queued webhook job');
        if (repeat) assert.equal((await sendCoinAlert(payload, 202)).event_id, accepted.event_id);
        runFixture('process-copy');
        const fills = readOrders().slice(before);
        const orderIds = new Set(fills.map(order => order.exchange_order_id));
        assert.equal(fills.length, copied ? 3 : 1, `Expected ${closing ? 'close' : 'open'} fills for ${payload.alert_id}: ${JSON.stringify(fills)}`);
        assert.equal(new Set(fills.map(order => order.account)).size, fills.length);
        for (const [bot, expected] of [['coin_parent', 1], ['coin_copier', copied ? 2 : 0]]) {
            const state = inspect(bot);
            const executions = state.executions.filter(execution => orderIds.has(execution.exchange_order_id));
            assert.equal(executions.length, expected, bot + ' new executions');
            for (const execution of executions) {
                const order = assertFill(state, execution, { reduceOnly: closing });
                assert.deepEqual([order.symbol, order.side], ['BTCUSDT', closing ? 'SELL' : 'BUY']);
            }
        }
        if (repeat) {
            const replay = await sendCoinAlert(payload, 200);
            assert.equal(replay.event_id, accepted.event_id);
            assert.equal(replay.status, 'success');
            runFixture('process-copy');
            assert.deepEqual(readOrders().slice(before), fills, 'Repeated alert must not submit another order');
        }
        if (closing) {
            // Start the next entry outside BotOrderExecutionService's five-second reopen cooldown.
            await delay(5_000);
        }
    }

    const beforeOtherCoins = readOrders().length;
    for (const symbol of ['ETHUSDT', 'SOLUSDT']) {
        assert.match((await sendCoinAlert(coinAlert(symbol), 422)).message, /symbol does not match/i);
    }
    assert.equal(readOrders().length, beforeOtherCoins);

    await saveCopierCoins(['ETHUSDT']);
    await verifyBtcFills({ copied: false });
    assert.equal(inspect('coin_copier').positions.length, 0);
    await verifyBtcFills({ closing: true, copied: false });

    await saveCopierCoins(['BTCUSDT', 'ETHUSDT']);
    await verifyBtcFills({ repeat: true });
    assert.equal(inspect('coin_copier').positions.length, 2);
    await saveCopierCoins(['ETHUSDT']);
    await verifyBtcFills({ closing: true });

    await saveCopierCoins([]);
    await verifyBtcFills();
    await page.setExtraHTTPHeaders(headers);
    console.log('PASS copier filter on two exchanges: skips excluded entries, follows included or blank selections, and allows existing positions to close');
    console.log('PASS ETH and SOL remain unsupported on the BTC parent webhook');
    console.log('PASS repeated alerts reused the same event before and after processing without placing another order');

    if (realClock) {
        const workerFd = openSync(workerLog, 'w');
        try {
            worker = spawn(php, [router, 'schedule:work'], { cwd: root, env, stdio: ['ignore', workerFd, workerFd] });
        } finally {
            closeSync(workerFd);
        }
        const position = await verifyRealClockSchedule('open');
        await verifyRealClockSchedule('close', position);
    }
    assert.deepEqual([...new Set(errors)], [], 'Unexpected browser or first-party HTTP errors');
    const logs = [logPath, consoleLog];
    if (!local && !copierOnly) logs.push(join(directory, 'scheduled-command.log'));
    if (realClock) logs.push(workerLog);
    const serverErrors = logs
        .flatMap(file => readFileSync(file, 'utf8').split('\n'))
        .filter(line => /\.(ERROR|CRITICAL|ALERT|EMERGENCY):|PHP Fatal error/i.test(line));
    assert.deepEqual(serverErrors, [], 'Unexpected Laravel or PHP errors');
    passed = true;
} finally {
    if (!passed) {
        await page?.screenshot({ path: join(directory, 'failure.png') }).catch(() => {});
        for (const path of [consoleLog, logPath]) {
            if (existsSync(path)) console.error(readFileSync(path, 'utf8').split(/\r?\n/).slice(-25).join('\n'));
        }
        console.error('Trading QA diagnostics: ' + directory);
    }
    try {
        await browser?.close();
    } finally {
        for (const child of [worker, server]) {
            if (child && child.exitCode === null && child.signalCode === null) {
                const stopped = new Promise(resolve => child.once('close', resolve));
                child.kill();
                await Promise.race([stopped, delay(2000)]);
            }
        }
        closeSync(log);
        if (passed && dirname(directory) === temporaryRoot && basename(directory).startsWith('pslab-trading-')) {
            rmSync(directory, { recursive: true, force: true });
        }
    }
}
