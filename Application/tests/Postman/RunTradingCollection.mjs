import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { closeSync, existsSync, mkdirSync, mkdtempSync, openSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { delimiter, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import { tradingCases } from './TradingCases.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const fixture = join(root, 'tests', 'Browser', 'TradingFixture.php');
const serve = process.argv.includes('--serve');
const suite = process.argv.find(arg => arg.startsWith('--format='))?.slice('--format='.length);
const cases = tradingCases.filter(row => !suite || row.format === suite);
assert.ok(cases.length > 0, 'Choose adaptive, native or strategy for --format.');
const cacheRunner = (process.env.PATH ?? '').split(delimiter)
    .map(path => resolve(path, '..', 'newman', 'bin', 'newman.js'))
    .find(path => existsSync(path));
const newman = process.env.PSLAB_NEWMAN_JS || cacheRunner;
assert.ok(serve || (newman && existsSync(newman)), 'Run via npm exec --yes --package=newman@6.2.3 -- node, or set PSLAB_NEWMAN_JS.');

const php = realpathSync(process.env.PSLAB_QA_PHP || 'C:/ProgramData/envkit/services/php/8.5.13/php.exe');
const phpArgs = [
    '-n', '-d', 'variables_order=EGPCS', '-d', 'display_errors=stderr', '-d', 'allow_url_fopen=0',
    '-d', 'disable_functions=curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,mail,exec,shell_exec,system,passthru,popen,proc_open',
    '-d', 'extension_dir=' + join(dirname(php), 'ext'),
    ...['fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip'].flatMap(name => ['-d', 'extension=' + name]),
];
const temp = realpathSync(tmpdir());
const directory = mkdtempSync(join(temp, 'pslab-trading-'));
const outputArgument = process.argv.find(arg => arg.startsWith('--output='));
const output = outputArgument ? resolve(outputArgument.slice('--output='.length)) : mkdtempSync(join(temp, 'pslab-postman-results-'));
const token = randomBytes(16).toString('hex');
const listener = createServer();
await new Promise((done, fail) => listener.once('error', fail).listen(0, '127.0.0.1', done));
const host = '127.0.0.1:' + listener.address().port;
await new Promise(done => listener.close(done));
const base = 'http://' + host;
const env = {
    SystemRoot: process.env.SystemRoot, TEMP: temp, TMP: temp,
    HTTP_PROXY: 'http://127.0.0.1:1', HTTPS_PROXY: 'http://127.0.0.1:1', NO_PROXY: '127.0.0.1',
    PSLAB_TRADING_QA_DIR: directory, PSLAB_TRADING_QA_URL: base, PSLAB_TRADING_QA_TOKEN: token,
    PSLAB_TRADING_QA_LOCAL: '1', PSLAB_TRADING_QA_POSTMAN: '1',
};
const qaHeader = 'X-PSLAB-Trading-QA';
const collectionPath = join(output, 'TradingWebhooks.postman_collection.json');
const environmentPath = join(directory, 'TradingFixtures.postman_environment.json');
const rawReportPath = join(directory, 'newman.json');
let server;
let log;

const script = (listen, ...exec) => ({ listen, script: { type: 'text/javascript', exec } });
const formats = { adaptive: 'Adaptive Strategy', native: 'Native Signal', strategy: 'Strategy Message' };
const preRequest = script('prerequest',
    'const base = pm.environment.get("base_url");',
    'const url = pm.variables.replaceIn(pm.request.url.toString());',
    'if (!/^http:\\/\\/127\\.0\\.0\\.1:[0-9]+$/.test(base) || !url.startsWith(base + "/api/v1/bot/webhook/") || !pm.environment.get("qa_token")) {',
    '    pm.request.url.update("http://127.0.0.1:1/");',
    '    throw new Error("The collection requires the isolated loopback trading fixture.");',
    '}',
);

function requestItem(row, fixtureData, index) {
    const { name, bot, format, fields, expected } = row;
    const sample = fixtureData.templates[format];
    const alert = expected.replay || expected.remember || format + '-' + index;
    const raw = {
        ...sample,
        alert_id: 'postman-' + alert,
        timestamp: '{{timestamp}}',
        symbol: 'BINANCE:' + fixtureData.symbol,
        webhook_id: '{{id_' + bot + '}}',
        ...fields,
    };
    for (const [key, value] of Object.entries(sample)) {
        assert.ok(Object.hasOwn(raw, key) && (raw[key] !== value || !String(value).includes('{{')),
            'Populate new TradingView template field ' + key + ' in ' + name);
    }
    if (raw.fill_price === 'UNRESOLVED_TRADINGVIEW_PRICE') raw.fill_price = '{{strategy.order.price}}';
    const tests = script('test',
        'const expected = ' + JSON.stringify(expected) + ';',
        'const bot = ' + JSON.stringify(bot) + ';',
        'const response = pm.response.json();',
        'const http = expected.status ?? 202;',
        'pm.test("Webhook HTTP " + pm.response.code + " and accepted state", () => {',
        '    pm.expect(pm.response.code, response.message).to.eql(http);',
        '    pm.expect(response.status).to.eql(http === 202 ? "pending" : (expected.final ?? "success"));',
        '    pm.expect(response.success).to.eql(http < 400);',
        '    if (http === 202) pm.expect(response.event_id).to.be.a("string").and.not.empty;',
        '    if (expected.message && http === 422) pm.expect(response.message).to.include(expected.message);',
        '});',
        'if (expected.remember) pm.collectionVariables.set("event_" + expected.remember, response.event_id);',
        'if (expected.replay) pm.test("Replay returns the original event", () => pm.expect(response.event_id).to.eql(pm.collectionVariables.get("event_" + expected.replay)));',
        'const event = encodeURIComponent(response.event_id || "");',
        'pm.sendRequest({ url: pm.environment.get("base_url") + "/__qa/postman/settle/" + bot + "?event=" + event,',
        '    method: "POST", header: { "X-PSLAB-Trading-QA": pm.environment.get("qa_token") } }, (err, settled) => {',
        '    pm.test("Worker runs without failed jobs", () => {',
        '        pm.expect(err).to.equal(null);',
        '        pm.expect(settled.code).to.equal(200);',
        '        pm.expect(settled.json().failed_jobs).to.equal(0);',
        '    });',
        '    if (err || settled.code !== 200) return;',
        '    const state = settled.json();',
        '    const offset = Number(pm.collectionVariables.get("orders_" + bot) || 0);',
        '    const newOrders = state.orders.slice(offset);',
        '    pm.collectionVariables.set("orders_" + bot, state.orders.length);',
        '    pm.test("Simulated orders match side, reduce-only flag and fill outcome", () => {',
        '        pm.expect(state.orders.length).to.eql(offset + expected.orders.length);',
        '        pm.expect(newOrders.map(order => order.side + (order.reduce_only ? " reduce-only" : "") + (order.status === "REJECTED" ? " rejected" : ""))).to.eql(expected.orders);',
        '        pm.expect(newOrders.every(order => order.quantity > 0 && (order.status === "FILLED" || order.status === "REJECTED"))).to.eql(true);',
        '        pm.expect(newOrders.every(order => order.status !== "FILLED" || order.exchange_order_id)).to.eql(true);',
        '    });',
        '    pm.test("Persisted open positions match expected directions", () => {',
        '        pm.expect(state.active_positions.map(position => position.type)).to.eql(expected.active);',
        '        pm.expect(state.active_positions.every(position => Number(position.contracts) > 0)).to.eql(true);',
        '    });',
        '    if (expected.copiers) pm.test("Follower uses a separate account and mirrors the position", () => {',
        '        pm.expect(state.copier_positions).to.eql(expected.copiers);',
        '        pm.expect(new Set(newOrders.map(order => order.account)).size).to.eql(2);',
        '    });',
        '    pm.test("Webhook event settles to the expected result", () => {',
        '        if (expected.message && !response.event_id) return pm.expect(state.event).to.eql(null);',
        '        pm.expect(state.event.status, state.event.status_message).to.eql(expected.final ?? "success");',
        '        if (expected.action) pm.expect(state.event.action).to.eql(expected.action);',
        '        if (expected.message) pm.expect(state.event.status_message).to.include(expected.message);',
        '        if (expected.verified) pm.expect(state.verified).to.eql(true);',
        '        if (expected.scale) {',
        '            pm.expect(state.scale_ins).to.eql(expected.scale);',
        '            pm.expect(Number(state.active_positions[0].contracts)).to.be.greaterThan(Number(pm.collectionVariables.get("contracts_" + bot)));',
        '        }',
        '    });',
        '    pm.collectionVariables.set("contracts_" + bot, state.active_positions[0]?.contracts ?? 0);',
        '});',
    );

    return {
        name,
        protocolProfileBehavior: { followRedirects: false },
        request: {
            method: 'POST',
            url: '{{base_url}}{{path_' + bot + '}}',
            header: [{ key: qaHeader, value: '{{qa_token}}' }, { key: 'Accept', value: 'application/json' },
                { key: 'Content-Type', value: 'application/json' }],
            body: { mode: 'raw', raw: JSON.stringify(raw, null, 2), options: { raw: { language: 'json' } } },
        },
        event: [
            script('prerequest',
                'const key = "stamp_" + ' + JSON.stringify(alert) + ';',
                expected.replay
                    ? 'pm.variables.set("timestamp", pm.collectionVariables.get(key));'
                    : 'const timestamp = new Date().toISOString(); pm.collectionVariables.set(key, timestamp); pm.variables.set("timestamp", timestamp);',
            ),
            tests,
        ],
    };
}

async function readTemplates(bot) {
    const url = base + '/__qa/postman/templates/' + bot;
    for (let attempt = 0; attempt < 30; attempt++) {
        const response = await fetch(url, { headers: { [qaHeader]: token }, redirect: 'error', signal: AbortSignal.timeout(3000) }).catch(() => null);
        if (response) {
            assert.equal(response.status, 200, 'Could not render templates for ' + bot);
            return response.json();
        }
        await delay(200);
    }
    assert.fail('The trading fixture did not start.');
}

try {
    for (const path of ['sessions', 'views', 'storage/app/public', 'storage/logs']) mkdirSync(join(directory, path), { recursive: true });
    mkdirSync(output, { recursive: true });
    writeFileSync(join(directory, 'run-token'), token, { flag: 'wx' });
    const seed = spawnSync(php, [...phpArgs, fixture, 'seed'], { cwd: root, env, encoding: 'utf8', timeout: 30000 });
    assert.equal(seed.status, 0, seed.error?.message || seed.stderr || seed.stdout);
    log = openSync(join(directory, 'server.log'), 'w');
    server = spawn(php, [...phpArgs, '-S', host, fixture], { cwd: root, env, stdio: ['ignore', log, log] });
    const fixtures = {};
    for (const bot of new Set(cases.map(row => row.bot))) fixtures[bot] = await readTemplates(bot);

    const values = [{ key: 'base_url', value: base }, { key: 'qa_token', value: token }];
    for (const [bot, data] of Object.entries(fixtures)) {
        assert.match(data.webhook_path, /^\/api\/v1\/bot\/webhook\/[a-zA-Z0-9_-]+$/);
        values.push({ key: 'path_' + bot, value: data.webhook_path }, { key: 'id_' + bot, value: data.templates.native.webhook_id });
    }
    const collection = {
        info: {
            name: 'PineScriptLab TradingView Webhook QA',
            description: 'Run from a fresh isolated TradingFixture using RunTradingCollection.mjs. Each request checks the HTTP reply, queued result, simulated orders and persisted positions. Run folders in order for stateful scenarios.',
            schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        },
        event: [preRequest],
        item: Object.entries(formats).map(([format, name]) => ({
            name,
            item: cases.filter(row => row.format === format).map((row, index) => requestItem(row, fixtures[row.bot], index)),
        })).filter(folder => folder.item.length > 0),
    };
    writeFileSync(collectionPath, JSON.stringify(collection, null, 2) + '\n');
    writeFileSync(environmentPath, JSON.stringify({ name: 'PineScriptLab disposable fixture', values, _postman_variable_scope: 'environment' }, null, 2));
    console.log('Collection: ' + collectionPath);

    if (serve) {
        console.log('Environment: ' + environmentPath);
        console.log('Import both files in Postman and select the disposable environment. Press Ctrl+C after the run.');
        await new Promise(done => {
            process.once('SIGINT', done);
            process.once('SIGTERM', done);
            server.once('exit', done);
        });
    } else {
        const runner = spawn(process.execPath, [newman, 'run', collectionPath, '--environment', environmentPath,
            '--ignore-redirects', '--timeout-request', '30000', '--reporters', 'cli,json',
            '--reporter-json-export', rawReportPath], { cwd: root, stdio: 'inherit' });
        const code = await new Promise((done, fail) => { runner.once('error', fail); runner.once('exit', done); });
        if (existsSync(rawReportPath)) {
            const { run } = JSON.parse(readFileSync(rawReportPath, 'utf8'));
            // Newman records the nested settle request under the same collection item.
            const requests = [...new Map(run.executions.map(row => [row.cursor.ref, row])).values()];
            assert.equal(requests.length, cases.length, 'Newman must report every webhook scenario.');
            const report = {
                passed: code === 0, stats: run.stats,
                scenarios: requests.map((row, index) => ({
                    folder: formats[cases[index].format],
                    name: row.item.name,
                    http: Number(row.assertions?.[0]?.assertion?.match(/^Webhook HTTP (\d+)/)?.[1]) || null,
                    assertions: row.assertions?.map(({ assertion, error }) => ({ assertion, failure: error?.message })),
                })),
            };
            writeFileSync(join(output, 'TradingWebhookResults.json'), JSON.stringify(report, null, 2) + '\n');
        }
        process.exitCode = code ?? 1;
    }
} catch (error) {
    if (log !== undefined) console.error(readFileSync(join(directory, 'server.log'), 'utf8').split(/\r?\n/).slice(-20).join('\n'));
    throw error;
} finally {
    if (server && server.exitCode === null) {
        const stopped = new Promise(done => server.once('exit', done));
        server.kill();
        await stopped;
    }
    if (log !== undefined) closeSync(log);
    rmSync(directory, { recursive: true, force: true });
}
