import assert from 'node:assert/strict';
import { execFile, spawn } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { mkdir, mkdtemp, readFile, realpath, rm, writeFile } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { basename, dirname, join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = 'C:\\pslab-test';
const local = process.argv.includes('--local');
const ci = process.argv.includes('--ci');
assert.ok(!(local && ci), 'Select only one fixture runner.');
const marketplace = process.argv.includes('--marketplace');
const publicBot = process.argv.includes('--public-bot');
const history = process.argv.includes('--tradingview-history');
const access = process.argv.includes('--marketplace-access');
const billing = process.argv.includes('--stripe-billing');
const crud = process.argv.includes('--plan-crud');
const coupons = process.argv.includes('--coupon-crud');
const blogSilo = process.argv.includes('--blog-silo');
const selectedChecks = [marketplace, publicBot, history, access, billing, crud, coupons, blogSilo].filter(Boolean).length;
assert.ok(local || selectedChecks === 0 || (ci && crud), 'Only plan CRUD is additionally enabled in hosted CI.');
assert.ok(selectedChecks <= 1, 'Select one browser check at a time.');
const application = await realpath(fileURLToPath(new URL('../../', import.meta.url)));
if (!local && !ci) {
    const runId = process.env.PSLAB_ISOLATED_RUN;
    assert.equal(application, join(root, 'Application'));
    assert.match(runId ?? '', /^[a-f0-9]{32}$/);
    assert.equal(await readFile(join(root, 'run-id'), 'utf8'), runId);
}
const php = local
    ? await realpath(process.env.PSLAB_QA_PHP ?? 'C:\\ProgramData\\envkit\\services\\php\\8.5.13\\php.exe')
    : ci ? 'php' : join(root, 'php', 'php.exe');
const router = fileURLToPath(new URL('AdminPlanFixture.php', import.meta.url));
const phpArgs = local
    ? ['-n', '-d', 'variables_order=EGPCS', '-d', 'display_errors=stderr', '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,mail,exec,shell_exec,system,passthru,popen,proc_open',
        '-d', 'extension_dir=' + join(dirname(php), 'ext'),
        ...['fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip'].flatMap(name => ['-d', 'extension=' + name])]
    : ci ? [] : ['-c', join(root, 'php', 'test.ini')];
const token = randomBytes(16).toString('hex');
let address = '127.0.0.1:17337';
if (!local) {
    const listener = createServer();
    await new Promise((ready, fail) => listener.once('error', fail).listen(0, '127.0.0.1', ready));
    address = '127.0.0.1:' + listener.address().port;
    await new Promise(done => listener.close(done));
}
const origin = 'http://' + address;
const temporary = await realpath(local || ci ? tmpdir() : join(root, 'tmp'));
const scratch = await mkdtemp(join(temporary, 'admin-forms-'));
const env = {
    ...(local ? {
        SystemRoot: process.env.SystemRoot,
        TEMP: temporary,
        TMP: temporary,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_DEBUG: 'false',
        DB_CONNECTION: 'sqlite',
        CACHE_DRIVER: 'array',
        MAIL_MAILER: 'array',
        LOG_CHANNEL: 'stderr',
        APP_CONFIG_CACHE: join(scratch, 'config.php'),
        APP_PACKAGES_CACHE: join(scratch, 'packages.php'),
        APP_SERVICES_CACHE: join(scratch, 'services.php'),
        APP_ROUTES_CACHE: join(scratch, 'routes.php'),
        APP_EVENTS_CACHE: join(scratch, 'events.php'),
        PSLAB_ADMIN_FORMS_LOCAL: '1',
        PSLAB_ADMIN_FORMS_MARKETPLACE: marketplace ? '1' : '0',
        PSLAB_ADMIN_FORMS_PUBLIC_BOT: publicBot ? '1' : '0',
        PSLAB_ADMIN_FORMS_HISTORY: history ? '1' : '0',
        PSLAB_ADMIN_FORMS_ACCESS: access ? '1' : '0',
        PSLAB_ADMIN_FORMS_BLOG_SILO: blogSilo ? '1' : '0',
        PSLAB_ADMIN_FORMS_BILLING: billing ? '1' : coupons ? 'coupons' : '',
    } : process.env),
    ...(ci ? { PSLAB_ADMIN_FORMS_CI: '1' } : {}),
    PSLAB_ADMIN_FORMS_DIR: scratch,
    PSLAB_ADMIN_FORMS_ORIGIN: origin,
    PSLAB_ADMIN_FORMS_TOKEN: token,
};
const headers = local ? {} : { 'X-PSLAB-Admin-Forms': token };
let server;
let logs = '';
let browser;
const options = { cwd: application, env, timeout: 30000, maxBuffer: 16 * 1024 * 1024, windowsHide: true };

function fixture(command, input) {
    return new Promise((resolve, reject) => {
        const child = execFile(php, [...phpArgs, router, command], options, (error, stdout, stderr) => {
            if (stderr) {
                const lines = stderr.split(/\r?\n/).filter(line => line.trim());
                const summary = lines.find(line => /\.ERROR:|Warning:|Fatal error:/.test(line)) ?? lines[0];
                logs = (logs + '\n' + command + (input?.path ? ' ' + input.path : '') + ': ' + summary?.slice(0, 1800)).slice(-10000);
            }
            if (error) {
                reject(error);
                return;
            }
            try { resolve(JSON.parse(stdout)); } catch (parseError) { reject(parseError); }
        });
        child.stdin.on('error', reject);
        child.stdin.end(input === undefined ? undefined : JSON.stringify(input));
    });
}

try {
    if (local) {
        await writeFile(join(scratch, 'run-token'), token, { flag: 'wx' });
        await Promise.all(['framework/views', 'framework/sessions', 'app/public', 'logs'].map(path =>
            mkdir(join(scratch, 'storage', path), { recursive: true })));
        if (marketplace) {
            await writeFile(join(scratch, '.env'), 'APP_TIMEZONE=UTC\n', { flag: 'wx' });
            await mkdir(join(scratch, 'assets', 'extra', 'css'), { recursive: true });
        }
    }
    const data = await fixture('seed');
    const originalSubscriptions = await fixture('subscription');
    assert.equal(originalSubscriptions.length, access ? 2 : billing || coupons ? 0 : 1);
    if (coupons) {
        await writeFile(join(scratch, 'stripe-state.json'), JSON.stringify({ now: Math.floor(Date.now() / 1000) }));
    }
    if (!local) {
        server = spawn(php, [...phpArgs, '-S', address, router], { ...options, stdio: ['ignore', 'ignore', 'pipe'] });
        server.stderr.on('data', chunk => { logs = (logs + chunk).slice(-16000); });
        for (let count = 0; count < 40; count++) {
            const response = await fetch(origin + data.login, { headers, redirect: 'manual', signal: AbortSignal.timeout(1500) }).catch(() => null);
            if (response) {
                assert.equal(response.status, 200, 'The isolated login page must load.');
                break;
            }
            assert.ok(count < 39 && server.exitCode === null, 'The disposable PHP server did not start.');
            await delay(200);
        }
    }

    browser = await chromium.launch(ci ? {} : local ? { channel: 'chrome', args: ['--no-proxy-server'] }
        : { executablePath: join(root, 'browser', 'chrome-headless-shell.exe') });
    const admin = await browser.newContext({ extraHTTPHeaders: headers, serviceWorkers: 'block' });
    const guest = await browser.newContext({ extraHTTPHeaders: headers, serviceWorkers: 'block' });
    const memberContext = access ? await browser.newContext({ serviceWorkers: 'block' }) : null;
    for (const context of [admin, guest, ...(memberContext ? [memberContext] : [])]) {
        if (!local) await context.route(url => url.origin !== origin, route => route.abort());
        context.setDefaultTimeout(20000);
        context.setDefaultNavigationTimeout(35000);
    }
    if (ci) {
        // Fulfil only explicitly enumerated catalog image requests with a synthetic SVG.
        // All other external requests continue to be blocked; OKX deliberately fails.
        const logoUrls = new Set([
            ...['binance', 'bitget', 'kucoin'].map(vendor => 'https://logos.example.invalid/exchanges/' + vendor),
            ...['btc', 'eth', 'sol'].map(ticker => 'https://logos.example.invalid/coins/' + ticker),
            'https://s2.coinmarketcap.com/static/img/exchanges/64x64/521.png',
        ]);
        await guest.route(url => logoUrls.has(url.href), route => route.fulfill({
            status: 200, contentType: 'image/svg+xml',
            body: '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" fill="#8f37ff"/></svg>',
        }));
    }
    const editor = await admin.newPage();
    const publicPage = await guest.newPage();
    const memberPage = await memberContext?.newPage();
    if (local) {
        // CDP intercepts every redirect hop, including Laravel's session redirects.
        const assets = new Map();
        for (const page of [editor, publicPage, ...(memberPage ? [memberPage] : [])]) {
            const cdp = await page.context().newCDPSession(page);
            cdp.on('Fetch.requestPaused', async ({ requestId, request }) => {
                try {
                    const url = new URL(request.url);
                    if (url.origin !== origin) {
                        await cdp.send('Fetch.failRequest', { requestId, errorReason: 'BlockedByClient' });
                        return;
                    }
                    const path = url.pathname + url.search;
                    const input = {
                        path,
                        method: request.method,
                        headers: Object.fromEntries(Object.entries(request.headers).map(([name, value]) => [name.toLowerCase(), value])),
                        body: request.postData ?? null,
                    };
                    const contentType = input.headers['content-type'];
                    if (contentType?.startsWith('multipart/form-data;')) {
                        let body = input.body;
                        if (history && path === data.history.update) {
                            const entries = request.postDataEntries;
                            assert.ok(entries?.length && entries.every(entry => typeof entry.bytes === 'string'), 'Chrome must provide the raw workbook upload bytes.');
                            body = Buffer.concat(entries.map(entry => Buffer.from(entry.bytes, 'base64')));
                        }
                        const form = await new Response(body, { headers: { 'content-type': contentType } }).formData();
                        const fields = new URLSearchParams();
                        for (const [name, value] of form) {
                            if (typeof value === 'string') fields.append(name, value);
                            else if (value.name !== '') {
                                assert.ok(history && path === data.history.update && name === 'tradingview_history' && !input.workbook, 'Unexpected browser test file field.');
                                input.workbook = { name: value.name, bytes: Buffer.from(await value.arrayBuffer()).toString('base64') };
                            }
                        }
                        input.body = fields.toString();
                        input.headers['content-type'] = 'application/x-www-form-urlencoded';
                        delete input.headers['content-length'];
                    }
                    const asset = request.method === 'GET' && /^\/(?:assets|images)\//.test(path);
                    if (asset && !assets.has(path)) assets.set(path, fixture('request', input));
                    const { status, headers, body } = await (asset ? assets.get(path) : fixture('request', input));
                    const responseHeaders = Object.entries(headers).flatMap(([name, values]) =>
                        [values].flat().map(value => ({ name, value })));
                    await cdp.send('Fetch.fulfillRequest', { requestId, responseCode: status, responseHeaders, body });
                } catch (error) {
                    logs = (logs + '\n' + request.method + ' ' + request.url + ': ' + error.message).slice(-16000);
                    await cdp.send('Fetch.failRequest', { requestId, errorReason: 'Failed' }).catch(() => {});
                }
            });
            await cdp.send('Fetch.enable');
        }
    }
    const go = (page, path) => page.goto(origin + path, { waitUntil: 'domcontentloaded' });
    if (billing) {
        const { verifyStripeBilling } = await import('./StripeBillingTest.mjs');
        await verifyStripeBilling({ page: editor, data, go, fixture, origin, scratch, token });
    } else {
    const { edit, update } = history ? data.history : publicBot || access ? data.publicBot : marketplace ? data.marketplace : data;
    const entry = blogSilo ? data.blog.create : coupons ? data.coupons.create : crud ? data.create : edit;
    assert.equal((await go(editor, entry)).status(), 200);
    assert.equal(new URL(editor.url()).pathname, data.login, 'The form must require an admin sign-in.');
    await editor.locator('input[name="email"]').fill(data.email);
    await editor.locator('input[name="password"]').fill(token);
    const [login] = await Promise.all([
        editor.waitForResponse(response => response.url() === origin + data.login && response.request().method() === 'POST'),
        editor.getByRole('button', { name: 'Login', exact: true }).click(),
    ]);
    assert.equal(login.status(), 302);
    assert.equal((await go(editor, entry)).status(), 200);
    assert.equal(new URL(editor.url()).pathname, entry, 'The signed-in admin must reach the form.');

    async function checkPublic(visible) {
        for (const path of data.publicPages) {
            assert.equal((await go(publicPage, path)).status(), 200, path);
            if (ci && visible && path === '/') {
                const set = await fixture('homepage-marketplace', { enabled: false });
                assert.equal(set.enabled, false);
                try {
                    const footerMarketplace = publicPage.locator('footer').getByRole('navigation', { name: 'Platform', exact: true }).getByRole('link', { name: 'Marketplace', exact: true });
                    for (const enabled of [false, true]) {
                        const configured = await fixture('homepage-marketplace', { enabled });
                        assert.equal(configured.enabled, enabled);
                        assert.equal((await go(publicPage, path)).status(), 200);
                        assert.equal(await footerMarketplace.count(), enabled ? 1 : 0, 'Footer Marketplace link follows the actual synthetic admin setting');
                        assert.equal(await publicPage.locator('.tl-hero').getByRole('link', { name: 'Browse Marketplace', exact: true }).count(), enabled ? 1 : 0);
                        const menuLabels = await publicPage.locator('.nav-bar-primary > .link .link-title > span, .nav-bar-primary > .nav-section-dropdown > button > span').allTextContents();
                        assert.deepEqual(menuLabels, ['Copy Trading', ...(enabled ? ['Marketplace'] : []), 'Pricing', 'Tools', 'Learn', 'More'], 'Pricing follows Marketplace without exposing a disabled Marketplace');
                    }
                } finally {
                    await fixture('homepage-marketplace', { enabled: set.previous });
                    assert.equal((await go(publicPage, path)).status(), 200);
                }
                const main = publicPage.locator('#main-content');
                await main.getByRole('heading', { level: 1, name: /Turn TradingView alerts into automated exchange orders/i }).waitFor();
                const preview = main.getByRole('article', { name: 'Illustrative automation preview' });
                await preview.waitFor();
                assert.match(await preview.innerText(), /Automation preview · example/i);
                assert.equal(await main.locator('.tl-hero-copy > p').innerText(), 'Connect your exchange and automate your strategy with webhook-driven bots. Share your signals privately while each trader keeps control of their own account.');
                assert.deepEqual(await main.locator('.tl-hero-copy .tl-proof span').allTextContents(), ['Spot & futures', 'Private copy trading', 'Your exchange credentials stay private']);
                assert.equal(await preview.locator('.tl-map-node').count(), 3);
                assert.equal(await preview.locator('.tl-map-connector').count(), 2);
                assert.equal(await preview.locator('.tl-map-controls span').count(), 3);
                // The diagram remains readable without motion; enable motion again to inspect its real CSS timeline.
                await preview.scrollIntoViewIfNeeded();
                await publicPage.waitForFunction(() => document.querySelector('.tl-signal-map').classList.contains('tl-map-playing'));
                await publicPage.emulateMedia({ reducedMotion: 'reduce' });
                const packets = preview.locator('.tl-map-packet');
                assert.equal(await packets.count(), 2);
                await publicPage.waitForFunction(() => matchMedia('(prefers-reduced-motion: reduce)').matches && [...document.querySelectorAll('.tl-map-packet')].every(packet => getComputedStyle(packet).opacity === '0' && packet.getAnimations().length === 0), null, { timeout: 3000 });
                assert.ok(await preview.evaluate(el => [...el.querySelectorAll('.tl-map-packet')].every(packet => packet.getAnimations().length === 0 && getComputedStyle(packet).opacity === '0')), 'Reduced motion keeps the static diagram');
                assert.ok(await preview.evaluate(el => [...el.querySelectorAll('.tl-map-node')].every(node => getComputedStyle(node, '::after').animationName === 'none')), 'Reduced motion disables stage pulses');
                await publicPage.emulateMedia({ reducedMotion: 'no-preference' });
                await publicPage.waitForFunction(() => [...document.querySelectorAll('.tl-map-packet')].every(packet => getComputedStyle(packet).animationName === 'tl-map-travel' && packet.getAnimations().length > 0), null, { timeout: 3000 });
                const motion = await preview.evaluate(el => {
                    const nodes = [...el.querySelectorAll('.tl-map-node')].map(node => {
                        const style = getComputedStyle(node, '::after');
                        return [style.animationName, Number.parseFloat(style.animationDelay), Number.parseFloat(style.animationDuration), style.animationIterationCount];
                    });
                    const packets = [...el.querySelectorAll('.tl-map-packet')].map(packet => {
                        const animation = packet.getAnimations()[0];
                        if (!animation) return null;
                        const timing = animation.effect.getTiming();
                        animation.pause();
                        animation.currentTime = timing.delay + timing.duration * 0.25;
                        const start = packet.getBoundingClientRect().top;
                        const visible = Number(getComputedStyle(packet).opacity);
                        animation.currentTime = timing.delay + timing.duration * 0.75;
                        const end = packet.getBoundingClientRect().top;
                        animation.finish();
                        return { delay: timing.delay, duration: timing.duration, iterations: timing.iterations, travel: end - start, visible };
                    });
                    return { nodes, packets };
                });
                assert.deepEqual(motion.nodes.map(node => node[0]), ['tl-map-stage', 'tl-map-stage', 'tl-map-stage']);
                assert.ok(motion.nodes.every(node => node[1] + node[2] < 5 && node[3] === '1'));
                assert.ok(motion.packets.every(packet => packet && packet.travel > 10 && packet.visible > 0 && packet.iterations === 1 && packet.delay + packet.duration < 5000), 'Signals move down each connector once: ' + JSON.stringify(motion));
                assert.ok(motion.packets[0].delay < motion.packets[1].delay && motion.nodes[0][1] < motion.nodes[1][1] && motion.nodes[1][1] < motion.nodes[2][1], 'The illustrative flow progresses in sequence');
                await publicPage.evaluate(() => window.scrollTo(0, 0));
                assert.match(await preview.locator('.tl-map-source').innerText(), /TradingView/);
                assert.match(await preview.locator('.tl-map-engine').innerText(), /Validate the signal and apply bot rules/);
                assert.match(await preview.locator('.tl-map-destination').innerText(), /Bybit Futures/);
                assert.match(await preview.locator('.tl-map-note').innerText(), /Illustrative workflow only · no live account or order data/);
                const exchangeLogoUrl = slug => slug === 'bybit'
                    ? 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/521.png'
                    : 'https://logos.example.invalid/exchanges/' + slug;
                const coinLogoUrl = slug => 'https://logos.example.invalid/coins/' + slug;
                assert.equal(await preview.locator('.tl-map-note img').getAttribute('src'), coinLogoUrl('btc'));
                assert.equal(await preview.locator('.tl-map-exchange img').getAttribute('src'), exchangeLogoUrl('bybit'));
                assert.equal(await preview.locator('.tl-map-exchange img').getAttribute('referrerpolicy'), 'no-referrer');
                await publicPage.waitForFunction(() => {
                    const imgs = [...document.querySelectorAll('.tl-signal-map img')];
                    return imgs.length === 2 && imgs.every(img => img.complete && img.naturalWidth > 0);
                });
                assert.equal(await main.locator('.tl-trust-grid > div').count(), 4);
                assert.match(await main.locator('.tl-trust').innerText(), /Token-authenticated bot alerts/);
                assert.match(await main.locator('.tl-trust').innerText(), /Independent capital and positions/);
                assert.ok(await main.evaluate(root => {
                    const order = ['#top', '.tl-supported', '#features', '#how', '#copy', '.tl-trust', '#pricing', '#faq', '#resources', '.tl-cta'];
                    return order.slice(1).every((selector, i) => root.querySelector(order[i]).compareDocumentPosition(root.querySelector(selector)) & Node.DOCUMENT_POSITION_FOLLOWING);
                }), 'Core platform sections precede the compact learning hub and CTA');
                assert.equal(await main.locator('.tl-feature-primary').count(), 2);
                assert.equal(await main.locator('.tl-feature-card').count(), 6);
                assert.equal(await main.locator('.tl-step-card').count(), 4);
                assert.equal(await main.locator('.tl-copy-row').count(), 4);
                assert.equal(await main.locator('.tl-exchange-tile').count(), 5);
                for (const [slug, label] of [['binance', 'Binance'], ['bybit', 'Bybit'], ['bitget', 'Bitget'], ['kucoin', 'KuCoin'], ['okx', 'OKX']]) {
                    const tile = main.locator('.tl-exchange-tile').filter({ hasText: label });
                    const logo = tile.locator('.tl-exchange-logo img');
                    assert.equal(await logo.getAttribute('src'), exchangeLogoUrl(slug));
                    assert.equal(await logo.getAttribute('alt'), '');
                    assert.equal(await logo.getAttribute('referrerpolicy'), 'no-referrer');
                    const fallback = tile.locator('.tl-catalog-fallback');
                    if (slug === 'okx') {
                        await fallback.waitFor({ state: 'visible' });
                        assert.equal(await logo.isVisible(), false, 'Broken exchange image reveals its fallback');
                    } else {
                        await fallback.waitFor({ state: 'hidden' });
                        await publicPage.waitForFunction(url => [...document.querySelectorAll('.tl-exchange-tile img')].some(img => img.src === url && img.complete && img.naturalWidth === 64), exchangeLogoUrl(slug));
                    }
                }
                assert.equal(await main.locator('.tl-exchange-tile .tl-catalog-logo').count(), 5);
                assert.equal(await main.locator('.tl-hero').getByRole('link', { name: 'Start Automating' }).getAttribute('href'), '#pricing');
                assert.equal(await main.locator('.tl-hero').getByRole('link', { name: 'See How It Works' }).getAttribute('href'), '#how');
                const cta = main.getByRole('region', { name: /Build the automation once.*Run it where you trade/i });
                await cta.waitFor();
                const start = cta.getByRole('link', { name: 'Start Automating' });
                const learn = cta.getByRole('link', { name: 'See How It Works' });
                assert.equal(await start.getAttribute('href'), '#pricing');
                assert.equal(await learn.getAttribute('href'), '#how');
                assert.match(await cta.innerText(), /Trading involves risk/);
                assert.match(await cta.innerText(), /Your exchange account/);
                assert.equal(await main.getByRole('heading', { name: 'Explore cryptocurrency' }).count(), 1);
                assert.equal(await main.locator('.tl-explore-grid a').count(), 8);
                assert.equal(await main.locator('.tl-exchange-row').count(), 2);
                for (const [slug, label] of [['btc', 'Bitcoin'], ['eth', 'Ethereum'], ['sol', 'Solana'], ['xrp', 'XRP']]) {
                    const link = main.locator('.tl-coin-grid a').filter({ hasText: label });
                    const logo = link.locator('.tl-coin-logo img');
                    if (slug === 'xrp') {
                        assert.equal(await logo.count(), 0, 'Insecure or disabled symbol logo must not appear in public markup');
                        await link.locator('.tl-catalog-fallback').waitFor({ state: 'visible' });
                    } else {
                        assert.equal(await logo.getAttribute('src'), coinLogoUrl(slug));
                        assert.equal(await logo.getAttribute('alt'), '');
                        assert.equal(await logo.getAttribute('referrerpolicy'), 'no-referrer');
                    }
                    assert.equal(new URL(await link.getAttribute('href')).searchParams.get('q'), label);
                }
                for (const [slug, label] of [['binance', 'Binance review'], ['bybit', 'Bybit review']]) {
                    const link = main.locator('.tl-exchange-row').filter({ hasText: label });
                    const logo = link.locator('.tl-exchange-logo img');
                    assert.equal(await logo.getAttribute('src'), exchangeLogoUrl(slug));
                    assert.equal(await logo.getAttribute('alt'), '');
                }
                await publicPage.waitForFunction(() => {
                    const logos = [...document.querySelectorAll('.tl-coin-grid .tl-coin-logo img, .tl-exchange-row .tl-exchange-logo img')];
                    return logos.length === 5 && logos.every(img => img.complete && img.naturalWidth === 64 && img.naturalHeight === 64);
                });
                const guides = main.locator('.tl-guide-card');
                assert.equal(await guides.count(), 2);
                assert.match(await guides.first().innerText(), /Published homepage guide two/);
                assert.match(await guides.last().innerText(), /Published homepage guide one/);
                assert.doesNotMatch(await main.innerText(), /Hidden homepage|Unrelated homepage article/);
                assert.equal(await main.locator('.tl-calculator-grid a').count(), 4);
                assert.equal(await main.locator('.tl-calculator-grid a').first().getAttribute('href'), origin + '/tools/crypto-profit-calculator');
                const navbar = publicPage.locator('[data-shared-navigation="public"]');
                assert.equal(await navbar.count(), 1);
                const primaryNav = navbar.getByRole('navigation', { name: 'Primary navigation' });
                const navTools = navbar.locator('[data-nav-section="tools"] > button');
                const navLearn = navbar.locator('[data-nav-section="learn"] > button');
                const navMore = navbar.locator('[data-nav-section="more"] > button');
                const pricingLink = primaryNav.getByRole('link', { name: 'Pricing', exact: true });
                const menuToggle = navbar.locator('button.nav-bar-menu-btn');
                assert.equal(await navbar.locator('[data-theme-toggle]').count(), 1);
                assert.equal(new URL(await pricingLink.getAttribute('href'), origin).href, origin + '/pricing');
                for (const theme of ['light', 'dark']) {
                    await publicPage.evaluate(value => {
                        document.documentElement.dataset.theme = value;
                        document.documentElement.classList.toggle('dark', value === 'dark');
                        document.documentElement.classList.toggle('light', value === 'light');
                    }, theme);
                    for (const width of [1920, 1440, 1200]) {
                        await publicPage.setViewportSize({ width, height: 900 });
                        await primaryNav.waitFor();
                        const rail = await primaryNav.boundingBox();
                        const logo = await navbar.locator('.logo').boundingBox();
                        const auth = await navbar.locator('.nav-bar-auth').boundingBox();
                        assert.ok(rail && logo && auth && logo.x + logo.width <= rail.x && rail.x + rail.width <= auth.x && auth.x + auth.width <= width + 1, 'Desktop navbar fits: ' + JSON.stringify({ width, rail, logo, auth }));
                        const spacing = await navbar.evaluate(root => {
                            const selectors = ['.nav-bar-links', '.nav-bar-primary', '.nav-bar-utilities', '.nav-bar-auth'];
                            const groups = selectors.map(selector => getComputedStyle(root.querySelector(selector)).columnGap);
                            const nav = root.querySelector('.nav-bar-primary');
                            const items = [...nav.children].filter(el => el.matches('.link, .drop-down')).map(el => el.getBoundingClientRect());
                            const divider = root.querySelector('.nav-bar-utilities').getBoundingClientRect();
                            return { groups, gaps: items.slice(1).map((item, i) => item.left - items[i].right), border: getComputedStyle(nav).borderTopWidth, dividerGap: divider.left - items.at(-1).right };
                        });
                        assert.deepEqual(spacing.groups, ['4px', '4px', '4px', '10px']);
                        assert.ok(spacing.gaps.length >= 4 && spacing.gaps.every(gap => Math.abs(gap - 4) < 1), 'Equal compact link spacing: ' + JSON.stringify(spacing));
                        assert.equal(spacing.border, '0px', 'Original navbar has no framed navigation rail');
                        assert.ok(spacing.dividerGap >= 14 && spacing.dividerGap <= 15, 'Extra space between More and divider: ' + JSON.stringify(spacing));
                        // Returning from the mobile drawer or changing theme animates border-color.
                        // Inspect the settled desktop style, not the previous mobile border mid-transition.
                        await publicPage.waitForFunction(() => {
                            const button = document.querySelector('[data-shared-navigation="public"] .nav-bar-auth .ldp-signin-btn');
                            return getComputedStyle(button).borderTopColor === 'rgba(152, 86, 236, 0.55)';
                        }, null, { timeout: 3000 });
                        const authSpacing = await navbar.evaluate(root => {
                            const signin = root.querySelector('.nav-bar-auth .ldp-signin-btn');
                            const signup = root.querySelector('.nav-bar-auth .ldp-btn-gradient');
                            const toggle = root.querySelector('.nav-bar-theme .theme-toggle');
                            const icon = [...toggle.querySelectorAll('.theme-toggle__icon')].find(el => el.getClientRects().length);
                            const text = document.createRange();
                            text.selectNodeContents(signin);
                            const label = text.getBoundingClientRect();
                            const style = getComputedStyle(signin);
                            return {
                                padding: [style.paddingLeft, style.paddingRight],
                                outline: [style.borderTopWidth, style.borderTopStyle, style.borderTopColor],
                                themeWidth: toggle.getBoundingClientRect().width,
                                signInWidth: signin.getBoundingClientRect().width,
                                actionGap: signup.getBoundingClientRect().left - signin.getBoundingClientRect().right,
                                themeGap: signin.getBoundingClientRect().left - toggle.getBoundingClientRect().right,
                                themeToSignIn: label.left - icon.getBoundingClientRect().right,
                                signInToSignUp: signup.getBoundingClientRect().left - label.right,
                            };
                        });
                        assert.deepEqual(authSpacing.padding, ['12px', '12px'], 'Global !important padding must not make Sign In oversized');
                        assert.equal(authSpacing.themeWidth, 40);
                        assert.deepEqual(authSpacing.outline, ['3px', 'solid', 'rgba(152, 86, 236, 0.55)'], 'Sign In outline is visibly restored in both themes');
                        assert.ok(authSpacing.signInWidth >= 88 && authSpacing.signInWidth <= 104, 'Sign In is wider without restoring oversized spacing: ' + JSON.stringify(authSpacing));
                        assert.ok(Math.abs(authSpacing.actionGap - 10) < 1 && Math.abs(authSpacing.themeGap - 10) < 1, 'Equal 10px gaps between all three clickable controls: ' + JSON.stringify(authSpacing));
                        assert.ok(authSpacing.themeToSignIn >= 0 && authSpacing.themeToSignIn <= 46 && authSpacing.signInToSignUp >= 0 && authSpacing.signInToSignUp <= 31, 'Visible label gaps remain compact with expanded control spacing: ' + JSON.stringify(authSpacing));
                        for (const trigger of [navTools, navLearn, navMore]) {
                            await trigger.click();
                            assert.equal(await trigger.getAttribute('aria-expanded'), 'true');
                            const panel = navbar.locator('#' + await trigger.getAttribute('aria-controls'));
                            await panel.waitFor();
                            const bounds = await panel.boundingBox();
                            assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width + 1, 'Dropdown fits viewport');
                            assert.ok(await panel.getByRole('link').count() > 0);
                            await publicPage.keyboard.press('ArrowDown');
                            await publicPage.waitForFunction(id => document.getElementById(id).contains(document.activeElement), await panel.getAttribute('id'));
                            await publicPage.keyboard.press('Escape');
                            assert.equal(await trigger.getAttribute('aria-expanded'), 'false');
                            assert.ok(await trigger.evaluate(el => document.activeElement === el));
                        }
                    }
                    await publicPage.setViewportSize({ width: 390, height: 900 });
                    await menuToggle.click();
                    const drawer = navbar.getByRole('dialog');
                    await drawer.waitFor();
                    assert.equal(await menuToggle.getAttribute('aria-expanded'), 'true');
                    assert.equal(await drawer.getAttribute('aria-modal'), 'true');
                    assert.ok(await main.evaluate(el => el.inert || !!el.closest('[inert]')), 'Drawer isolates background');
                    // The drawer slides in; measure the paired actions only after it is in place.
                    await publicPage.waitForFunction(() => {
                        const panel = document.getElementById('navbar-drawer-panel');
                        return panel.getBoundingClientRect().right <= innerWidth + 1;
                    });
                    assert.equal(await drawer.getByRole('link', { name: 'Sign In', exact: true }).count(), 1);
                    assert.equal(await drawer.getByRole('link', { name: 'Sign Up', exact: true }).count(), 1);
                    // Measure both links in the same animation frame to avoid slide-transition drift.
                    const [signin, signup] = await drawer.evaluate(el => [...el.querySelectorAll('.nav-bar-auth .link-btn')].map(link => link.getBoundingClientRect().toJSON()));
                    assert.ok(signin && signup && signup.y >= signin.y + signin.height - 1 && Math.abs(signin.x - signup.x) < 2, 'Original mobile account actions stack: ' + JSON.stringify({ signin, signup }));
                    await navTools.click();
                    assert.equal(await navTools.getAttribute('aria-expanded'), 'true');
                    const mobileTools = navbar.locator('#' + await navTools.getAttribute('aria-controls'));
                    assert.ok(await mobileTools.getByRole('link').count() > 0);
                    await publicPage.keyboard.press('Escape');
                    assert.equal(await navTools.getAttribute('aria-expanded'), 'false');
                    await publicPage.keyboard.press('Escape');
                    assert.equal(await menuToggle.getAttribute('aria-expanded'), 'false');
                    await publicPage.waitForFunction(() => document.activeElement === document.querySelector('.nav-bar-menu-btn'));
                }
                // Follow the actual shared navigation to the existing pricing page.
                await publicPage.setViewportSize({ width: 1440, height: 900 });
                await pricingLink.click();
                await publicPage.waitForURL(origin + '/pricing');
                assert.equal(await navbar.getByRole('link', { name: 'Pricing', exact: true }).getAttribute('aria-current'), 'page');
                assert.equal((await go(publicPage, path)).status(), 200);
                assert.equal(await publicPage.locator('footer .tl-home-footer').count(), 1);
                const footer = publicPage.locator('footer.ldp-footer-container');
                for (const [group, links] of [
                    ['Platform', ['Features', 'How it works', 'Copy trading', 'Pricing']],
                    ['Resources', ['Learn', 'Exchanges', 'Tools']],
                    ['Company', ['About Us', 'Affiliates', 'Affiliate terms']],
                    ['Legal', ['Terms of Service', 'Privacy Policy', 'Refund Policy', 'Disclaimer']],
                ]) {
                    const section = footer.getByRole('navigation', { name: group, exact: true });
                    await section.waitFor();
                    for (const label of links) assert.equal(await section.getByRole('link', { name: label, exact: true }).count(), 1);
                }
                assert.equal(await main.locator('#resources .tl-coin-grid a').count(), 4);
                assert.equal(await main.locator('#resources .tl-guide-card').count(), 2);
                assert.equal(await main.locator('#resources .tl-exchange-row').count(), 2);
                assert.equal(await main.locator('#resources .tl-calculator-grid a').count(), 4);
                const cover = main.locator('.tl-guide-card img').first();
                await cover.scrollIntoViewIfNeeded();
                await publicPage.waitForFunction(() => {
                    const img = document.querySelector('.tl-guide-card img');
                    return img?.complete && img.naturalWidth > 0;
                });
                for (const theme of ['light', 'dark']) {
                    await publicPage.evaluate(value => {
                        document.documentElement.dataset.theme = value;
                        document.documentElement.classList.toggle('dark', value === 'dark');
                        document.documentElement.classList.toggle('light', value === 'light');
                    }, theme);
                    for (const width of [1440, 390]) {
                        await publicPage.setViewportSize({ width, height: 900 });
                        const cards = main.locator('.tl-feature-card');
                        const first = await cards.nth(0).boundingBox();
                        const second = await cards.nth(1).boundingBox();
                        const third = await cards.nth(2).boundingBox();
                        const hero = await main.locator('.tl-hero-copy').boundingBox();
                        const product = await preview.boundingBox();
                        assert.ok(first && second && third && hero && product);
                        if (width === 1440) {
                            assert.ok(second.x > first.x && Math.abs(first.y - second.y) < 2);
                            assert.ok(first.width > third.width * 1.8 && third.y > first.y);
                            assert.ok(product.x >= hero.x + hero.width);
                        } else {
                            assert.ok(second.y >= first.y + first.height && product.y >= hero.y + hero.height);
                        }
                        assert.ok(product.x >= 0 && product.x + product.width <= width + 1, 'Preview fits viewport');
                        for (const logo of await main.locator('.tl-exchange-logo').all()) {
                            const box = await logo.boundingBox();
                            assert.ok(box && box.width === 42 && box.height === 42 && box.x >= 0 && box.x + box.width <= width + 1, 'Exchange logo must fit the viewport without distortion');
                        }
                        for (const logo of await main.locator('.tl-coin-logo').all()) {
                            const box = await logo.boundingBox();
                            const size = width === 390 ? 36 : 42;
                            assert.ok(box && box.width === size && box.height === size && box.x >= 0 && box.x + box.width <= width + 1, 'Coin logo must fit the viewport without distortion');
                        }
                        const source = await preview.locator('.tl-map-source').boundingBox();
                        const engine = await preview.locator('.tl-map-engine').boundingBox();
                        const destination = await preview.locator('.tl-map-destination').boundingBox();
                        assert.ok(source && engine && destination);
                        assert.ok(source.y + source.height < engine.y && engine.y + engine.height < destination.y, 'Execution path flows in order');
                        assert.ok(destination.x > source.x && engine.width > source.width, 'Staggered flow highlights the execution engine');
                        const home = await main.locator('.tl-home').boundingBox();
                        const ctaBand = await cta.boundingBox();
                        const ctaCard = await cta.locator('.tl-cta-box').boundingBox();
                        const ctaHeading = await cta.getByRole('heading').boundingBox();
                        const primary = await start.boundingBox();
                        const secondary = await learn.boundingBox();
                        assert.ok(home && ctaBand && ctaCard && ctaHeading && primary && secondary);
                        assert.ok(Math.abs(ctaBand.x - home.x) < 2 && Math.abs(ctaBand.width - home.width) < 2, 'CTA background spans the full page width');
                        assert.ok(ctaCard.x >= 0 && ctaCard.x + ctaCard.width <= width + 1);
                        assert.ok(primary.height >= 44 && secondary.height >= 44);
                        if (width === 1440) {
                            assert.ok(ctaBand.height < 260, 'Desktop full-width CTA is compact');
                            assert.ok(primary.x >= ctaHeading.x + ctaHeading.width, 'Desktop CTA copy and actions use one band');
                            assert.ok(secondary.x >= primary.x + primary.width && Math.abs(primary.y - secondary.y) < 2, 'Desktop CTA buttons share a row');
                        } else {
                            assert.ok(secondary.y >= primary.y + primary.height && Math.abs(primary.width - secondary.width) < 2, 'Mobile CTA buttons stack: ' + JSON.stringify({ primary, secondary }));
                        }
                        const guideSection = await main.locator('#resources section[aria-labelledby="guides-heading"]').boundingBox();
                        const reviewSection = await main.locator('#resources section[aria-labelledby="exchange-heading"]').boundingBox();
                        const brand = await footer.locator('.tl-footer-brand').boundingBox();
                        const platform = await footer.getByRole('navigation', { name: 'Platform', exact: true }).boundingBox();
                        const trust = await main.locator('.tl-trust-grid').boundingBox();
                        assert.ok(guideSection && reviewSection && brand && platform && trust);
                        if (width === 1440) {
                            assert.ok(reviewSection.x >= guideSection.x + guideSection.width && Math.abs(reviewSection.y - guideSection.y) < 2, 'Resource columns align on desktop');
                            assert.ok(platform.x >= brand.x + brand.width, 'Footer is grouped in columns');
                        } else {
                            assert.ok(reviewSection.y >= guideSection.y + guideSection.height, 'Resource columns stack on mobile');
                            assert.ok(platform.y >= brand.y + brand.height, 'Footer brand is above mobile link groups');
                        }
                        assert.ok(trust.x >= 0 && trust.x + trust.width <= width + 1, 'Trust controls fit viewport');
                        const bounds = await main.locator('.tl-explore-grid').boundingBox();
                        assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width + 1, 'Explore grid must fit viewport');
                        assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Homepage must not scroll horizontally');
                    }
                }
                await publicPage.setViewportSize({ width: 1280, height: 900 });
                await start.click();
                await publicPage.waitForFunction(() => location.hash === '#pricing');
                await learn.click();
                await publicPage.waitForFunction(() => location.hash === '#how');
                console.log('PASS automation homepage: illustrative pipeline, responsive bento cards, real links, published guides, shared navigation, light/dark desktop/mobile layout.');
            }
            await publicPage.getByRole('heading', { name: data.control, exact: true }).waitFor();
            const plan = publicPage.locator('.pricing-plan-title').filter({ hasText: data.plan });
            if (visible) {
                await plan.waitFor();
            } else {
                assert.equal(await plan.count(), 0, 'The hidden plan should be absent from ' + path);
            }
        }
    }

    async function checkMarketplace(enabled) {
        const { home, index, detail, title } = data.marketplace;
        assert.equal((await go(publicPage, home)).status(), 200);
        const nav = publicPage.getByRole('navigation', { name: 'Primary navigation' });
        await nav.waitFor();
        const more = nav.locator('.drop-down-btn');
        await nav.getByRole('link', { name: 'Affiliate', exact: true }).focus();
        await publicPage.keyboard.press('Tab');
        assert.equal(await more.evaluate(trigger => trigger === document.activeElement), true, 'Tab must reach More');
        await publicPage.keyboard.press('Enter');
        assert.equal(await more.getAttribute('aria-expanded'), 'true');
        const about = nav.getByRole('link', { name: 'About Us', exact: true });
        await about.waitFor();
        await publicPage.keyboard.press('Tab');
        assert.equal(await about.evaluate(link => link === document.activeElement), true);
        await publicPage.keyboard.press('Escape');
        assert.equal(await more.getAttribute('aria-expanded'), 'false');
        assert.equal(await more.evaluate(trigger => trigger === document.activeElement), true, 'Escape returns focus to More');
        await publicPage.keyboard.press('ArrowDown');
        await publicPage.waitForFunction(() => document.activeElement.textContent.trim() === 'About Us');
        await publicPage.keyboard.press('ArrowDown');
        await publicPage.waitForFunction(() => document.activeElement.textContent.trim() === 'Terms');
        await publicPage.keyboard.press('ArrowUp');
        await publicPage.waitForFunction(() => document.activeElement.textContent.trim() === 'About Us');
        await publicPage.keyboard.press('Escape');
        assert.equal(await more.getAttribute('aria-expanded'), 'false');
        const link = nav.getByRole('link', { name: 'Marketplace', exact: true });
        const browse = publicPage.getByRole('link', { name: 'Browse Marketplace', exact: true });
        const footerMarketplace = publicPage.locator('footer').getByRole('navigation', { name: 'Platform', exact: true }).getByRole('link', { name: 'Marketplace', exact: true });
        assert.equal(await footerMarketplace.count(), enabled ? 1 : 0, 'Footer Marketplace link follows availability');
        if (enabled) {
            await link.waitFor();
            await browse.waitFor();
            assert.equal(new URL(await link.getAttribute('href'), origin).pathname, index);
            assert.equal(new URL(await browse.getAttribute('href'), origin).pathname, index);
        } else {
            assert.equal(await link.count(), 0, 'The Marketplace link should be removed from navigation.');
            assert.equal(await browse.count(), 0, 'The homepage Marketplace button should be removed.');
        }
        for (const path of [index, detail]) {
            assert.equal((await go(publicPage, path)).status(), enabled ? 200 : 404, path);
            if (enabled) await publicPage.getByRole('heading', { name: title, exact: true }).waitFor();
        }
    }

    async function submit(action, path, redirectTo, page = editor) {
        const [response] = await Promise.all([
            page.waitForResponse(response => response.url() === origin + path && response.request().method() === 'POST'),
            action(),
        ]);
        assert.equal(response.status(), 302, path);
        assert.equal(new URL((await response.headerValue('location')) ?? '', origin).pathname, redirectTo);
        await page.waitForURL(origin + redirectTo, { waitUntil: 'domcontentloaded' });
        return response;
    }

    if (blogSilo) {
        const { verifyBlogSilo } = await import('./BlogSiloPublishingTest.mjs');
        await verifyBlogSilo({ editor, publicPage, data: data.blog, go, submit, fixture, origin });
    } else if (coupons) {
        const { verifyCouponCrud } = await import('./AdminCouponCrudTest.mjs');
        await verifyCouponCrud({ page: editor, buyer: publicPage, data, go, submit, origin, token });
        assert.deepEqual(await fixture('subscription'), originalSubscriptions);
    } else if (crud) {
        const { verifyAdminPlanCrud } = await import('./AdminPlanCrudTest.mjs');
        await verifyAdminPlanCrud({ page: editor, data, go, submit, origin, ciHeaders: ci ? headers : null });
        assert.deepEqual(await fixture('subscription'), originalSubscriptions);
    } else if (access) {
        const { index, detail, title, home } = data.marketplace;
        const { adminIndex } = data.publicBot;
        const { login, logout, metrics, planId, eligible, other } = data.access;
        const metricLabel = '.marketplace-overview-performance .bot-metric-label';
        const cumulativePnl = page => page.locator(metricLabel).filter({ hasText: 'Cumulative P&L' });
        const selected = editor.locator('#publicAccessSelectedPlans');
        const everyone = editor.locator('#publicAccessAllPlans');
        const plan = editor.locator('input[name="public_access_plan_ids[]"][value="' + planId + '"]');
        const save = editor.getByRole('button', { name: 'Save', exact: true });

        async function checkListing(page, visible) {
            assert.equal((await page.goto(origin + index, { waitUntil: 'commit' })).status(), 200);
            await page.getByRole('heading', { name: 'Trading Bots Marketplace', exact: true }).waitFor();
            const card = page.getByRole('heading', { name: title, exact: true });
            if (visible) await card.waitFor();
            else assert.equal(await card.count(), 0);
            assert.equal((await page.goto(origin + detail, { waitUntil: 'commit' })).status(), visible ? 200 : 404);
            if (visible) await page.getByRole('heading', { level: 1, name: title, exact: true }).waitFor();
        }

        async function signIn(account) {
            const returnUrl = encodeURIComponent(origin + index);
            assert.equal((await go(memberPage, login + '?return_to=' + returnUrl)).status(), 200);
            await memberPage.locator('input[name="email"]').fill(account.email);
            await memberPage.locator('input[name="password"]').fill(token);
            await submit(() => memberPage.getByRole('button', { name: 'Sign In', exact: true }).click(), login, index, memberPage);
            assert.equal(await memberPage.locator('.user-menu .user-name').innerText(), account.name);
        }

        async function signOut() {
            const logoutForm = memberPage.locator('#logout-form');
            assert.equal(new URL(await logoutForm.getAttribute('action'), origin).pathname, logout);
            await submit(() => logoutForm.evaluate(form => form.requestSubmit()), logout, home, memberPage);
            assert.equal(await memberPage.locator('.user-menu').count(), 0);
        }

        await checkListing(publicPage, true);
        await cumulativePnl(publicPage).waitFor();
        assert.equal((await go(editor, adminIndex)).status(), 200);
        const metricsSwitch = editor.getByRole('row').filter({ hasText: title }).getByRole('switch');
        assert.equal(await metricsSwitch.isChecked(), false);
        await submit(() => metricsSwitch.click(), metrics, adminIndex);
        assert.equal(await metricsSwitch.isChecked(), true);
        await checkListing(publicPage, true);
        await publicPage.locator('#marketplace-overview-pane').getByRole('heading', { name: 'Sign in to view performance', exact: true }).waitFor();
        assert.equal(await publicPage.locator(metricLabel).count(), 0);

        assert.equal((await go(editor, edit)).status(), 200);
        assert.equal(await everyone.isChecked(), true);
        await selected.check();
        await plan.check();
        await submit(() => save.click(), update, adminIndex);
        await editor.getByText('Bot listed publicly.', { exact: true }).waitFor();
        assert.equal((await go(editor, edit)).status(), 200);
        assert.equal(await selected.isChecked(), true);
        assert.equal(await plan.isChecked(), true);
        await checkListing(publicPage, false);

        await signIn(eligible);
        await checkListing(memberPage, true);
        await cumulativePnl(memberPage).waitFor();
        await signOut();
        await checkListing(memberPage, false);

        await signIn(other);
        await checkListing(memberPage, false);
        assert.deepEqual(await fixture('subscription'), originalSubscriptions);
        console.log('PASS Marketplace sign-in-only metrics and selected-plan access for guests, eligible subscribers, and subscribers on another plan.');
    } else if (history) {
        const fileInput = editor.locator('input[name="tradingview_history"]');
        const uploadButton = editor.locator('form').filter({ has: fileInput }).locator('button[type="submit"]');
        const noHistory = editor.getByText('No TradingView historical trades imported yet.', { exact: true });
        const baseline = await fixture('history');
        const mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        assert.deepEqual(baseline.imported, []);
        assert.equal(baseline.positions.length, 1);

        async function checkPerformance(trades, pnl) {
            assert.equal((await publicPage.goto(origin + data.history.detail, { waitUntil: 'commit' })).status(), 200);
            const metricGrid = publicPage.locator('.marketplace-overview-performance .bot-metric-grid');
            for (const [label, value] of [['Cumulative P&L', pnl], ['Trades', trades]]) {
                const metric = metricGrid.locator('.bot-metric').filter({
                    has: publicPage.getByText(label, { exact: true }),
                });
                assert.equal((await metric.locator('.bot-metric-value').textContent())?.trim(), value);
            }
        }

        async function upload(name, button) {
            const buffer = await readFile(join(scratch, name));
            await fileInput.setInputFiles({ name, mimeType, buffer });
            assert.equal((await uploadButton.textContent()).trim(), button);
            assert.equal(await uploadButton.evaluate(element => new URL(element.form.action).pathname), update);
            assert.deepEqual(await uploadButton.evaluate(element => [...element.form.querySelectorAll(':invalid')].map(input => input.name)), []);
            await submit(() => uploadButton.click(), update, edit);
            return createHash('sha256').update(buffer).digest('hex');
        }

        async function checkImport(name, hash, tradeNumber, importedPnl, publicPnl) {
            await editor.getByText('Imported 1 TradingView historical trade(s).', { exact: true }).waitFor();
            await editor.locator('#tradingViewCalculatedMetrics').getByText('1 Imported Trades', { exact: true }).waitFor();
            const { imported, positions } = await fixture('history');
            assert.deepEqual(positions, baseline.positions);
            assert.equal(imported.length, 1);
            assert.equal(Number(imported[0].source_trade_number), tradeNumber);
            assert.equal(Number(imported[0].net_pnl_usdt), importedPnl);
            assert.equal(imported[0].source_file_name, name);
            assert.equal(imported[0].source_file_hash, hash);
            await checkPerformance('2 (2W / 0L)', publicPnl);
        }

        await noHistory.waitFor();
        await checkPerformance('1 (1W / 0L)', '+5.00 USDT');
        const initialHash = await upload('initial.xlsx', 'Import TradingView History');
        await checkImport('initial.xlsx', initialHash, 1, 10.05, '+15.05 USDT');
        const replacementHash = await upload('replacement.xlsx', 'Replace TradingView History');
        await checkImport('replacement.xlsx', replacementHash, 7, 20, '+25.00 USDT');
        const replacement = await fixture('history');

        await upload('wrong-symbol.xlsx', 'Replace TradingView History');
        await editor.locator('.card-body').filter({ has: fileInput })
            .getByText('TradingView workbook symbol BINANCE:ETHUSDT.P does not match bot symbol BTCUSDT.', { exact: true }).waitFor();
        assert.deepEqual(await fixture('history'), replacement);
        await checkPerformance('2 (2W / 0L)', '+25.00 USDT');

        editor.once('dialog', dialog => dialog.accept());
        await submit(() => editor.locator('button[type="submit"]').filter({ hasText: 'Clear Imported History' }).click(), data.history.clear, edit);
        await noHistory.waitFor();
        assert.deepEqual(await fixture('history'), baseline);
        await checkPerformance('1 (1W / 0L)', '+5.00 USDT');
        console.log('PASS Admin TradingView XLSX import, overlap cutoff, replacement, wrong-symbol rejection, and clearing with real positions preserved.');
    } else if (publicBot) {
        const { adminIndex, unlist } = data.publicBot;
        const { index, detail, title } = data.marketplace;
        const publicTitle = editor.locator('input[name="public_title"]');
        const publish = editor.getByRole('checkbox', { name: 'List this parent bot publicly' });
        const save = editor.getByRole('button', { name: 'Save', exact: true });
        const revisedTitle = 'Updated Browser Marketplace Fixture';
        const revisedSummary = 'This listing description was saved through the admin form.';

        async function checkListing(expectedTitle, visible) {
            assert.equal((await go(publicPage, index)).status(), 200);
            const card = publicPage.getByRole('heading', { name: expectedTitle, exact: true });
            if (visible) await card.waitFor();
            else assert.equal(await card.count(), 0);
            assert.equal((await go(publicPage, detail)).status(), visible ? 200 : 404);
            if (visible) await publicPage.getByRole('heading', { level: 1, name: expectedTitle, exact: true }).waitFor();
        }

        assert.equal(await publish.isChecked(), false);
        await checkListing(title, false);
        await publish.check();
        await publicTitle.fill('');
        await submit(() => save.click(), update, edit);
        await editor.getByText('A public title is required when listing a bot.', { exact: true }).waitFor();
        await checkListing(title, false);

        await publicTitle.fill(title);
        await submit(() => save.click(), update, adminIndex);
        await editor.getByText('Bot listed publicly.', { exact: true }).waitFor();
        await checkListing(title, true);

        assert.equal((await go(editor, edit)).status(), 200);
        assert.equal(await publish.isChecked(), true);
        await publicTitle.fill(revisedTitle);
        await editor.locator('textarea[name="public_short_description"]').fill(revisedSummary);
        await submit(() => save.click(), update, adminIndex);
        await editor.getByText('Bot listed publicly.', { exact: true }).waitFor();
        await checkListing(revisedTitle, true);
        assert.equal(await publicPage.locator('meta[name="description"]').getAttribute('content'), revisedSummary);

        const botRow = editor.getByRole('row').filter({ hasText: revisedTitle });
        await submit(() => botRow.getByRole('button', { name: 'Unlist', exact: true }).click(), unlist, adminIndex);
        await editor.getByText('Bot unlisted from marketplace.', { exact: true }).waitFor();
        await checkListing(revisedTitle, false);
        assert.equal((await go(editor, edit)).status(), 200);
        assert.equal(await publish.isChecked(), false);
        assert.equal(await publicTitle.inputValue(), revisedTitle);
        console.log('PASS Admin Public Bot form rejected a missing title and saved publishing, listing edits, and unlisting on the guest Marketplace.');
    } else {
        const verifyPublic = marketplace ? checkMarketplace : checkPublic;
        const checkbox = editor.locator(marketplace ? 'input[name="actions[marketplace_status]"]' : '#is_visible');
        const siteName = editor.locator('input[name="general[site_name]"]');
        const fixtureBrand = 'Browser Settings Fixture';
        assert.equal(await checkbox.isChecked(), true);
        await verifyPublic(true);
        if (marketplace) await siteName.fill(fixtureBrand);
        for (const visible of [false, true]) {
            await editor.locator('.toggle').filter({ has: checkbox }).click();
            assert.equal(await checkbox.isChecked(), visible);
            await submit(() => editor.getByRole('button', { name: 'Save', exact: true }).click(), update, edit);
            await editor.getByText('Updated Successfully', { exact: true }).waitFor();
            assert.equal((await go(editor, edit)).status(), 200);
            assert.equal(await checkbox.isChecked(), visible, 'The visibility setting must persist after a fresh request.');
            if (marketplace) assert.equal(await siteName.inputValue(), fixtureBrand);
            await verifyPublic(visible);
            assert.deepEqual(await fixture('subscription'), originalSubscriptions);
        }
        if (marketplace) {
            assert.equal((await go(publicPage, data.marketplace.home)).status(), 200);
            assert.match(await publicPage.locator('footer.ldp-footer-container').innerText(), /Browser Settings Fixture/);
            assert.ok((await readFile(join(scratch, '.env'), 'utf8')).includes('APP_URL=' + origin));
            assert.match(await readFile(join(scratch, 'assets', 'extra', 'css', 'colors.css'), 'utf8'), /--primaryColor:/);
            console.log('PASS Admin settings form saved site branding and Marketplace visibility. Guest branding and navigation updated, and listing and detail returned 404 then 200.');
        } else {
            console.log('PASS Admin plan visibility saved, hid and restored the plan on the homepage and pricing page, and preserved its subscription.');
            if (ci) {
                // Real public auth flows against the same disposable fixture/database.
                const authPage = await guest.newPage();
                const returnTo = origin + '/register/success';
                const entry = '/login?return_to=' + encodeURIComponent(returnTo);
                assert.equal((await go(authPage, entry)).status(), 200);
                assert.equal(await authPage.locator('form input[name="_token"]').count(), 1);
                assert.equal(await authPage.locator('input[name="return_to"]').inputValue(), returnTo);
                async function assertAuthLayout(title) {
                    await authPage.getByRole('heading', { level: 1, name: title, exact: true }).waitFor();
                    const form = authPage.locator('.auth-entry-form');
                    const nav = authPage.locator('.sign-nav-entry');
                    const submitButton = form.getByRole('button', { name: title, exact: true });
                    assert.equal(await form.locator('.login-with .btn-social').count(), 1, 'Enabled synthetic OAuth link remains visible');
                    assert.equal(new URL(await form.locator('.login-with .btn-social').getAttribute('href')).pathname, '/oauth/google');
                    for (const theme of ['light', 'dark']) {
                        await authPage.evaluate(theme => window.PinescriptLabTheme.set(theme), theme);
                        const logo = authPage.locator('.auth-entry-brand img:visible');
                        assert.equal(await logo.count(), 1);
                        assert.equal(await logo.getAttribute('src'), await nav.locator('.logo img:visible').getAttribute('src'));
                        assert.ok(await logo.getAttribute('alt'));
                        assert.deepEqual(await authPage.locator('.sign-nav-entry, .sign-body-entry, .sign-footer').evaluateAll(nodes =>
                            nodes.map(el => getComputedStyle(el).backgroundColor)), Array(3).fill('rgba(0, 0, 0, 0)'), 'Auth surfaces share the page background');

                        for (const width of [1440, 390, 320]) {
                            await authPage.setViewportSize({ width, height: 900 });
                            const bounds = await form.boundingBox();
                            assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width + 1, 'Auth form fits: ' + JSON.stringify({ width, bounds }));
                            assert.ok(await submitButton.evaluate(el => el.getBoundingClientRect().height >= 44));
                            assert.ok(await authPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Auth page must not scroll sideways');
                            const navAction = nav.locator('.auth-nav-action');
                            const toggle = nav.locator('[data-theme-toggle]');
                            assert.ok(await navAction.isVisible(), 'Auth switch remains readable on mobile');
                            const actionBounds = await navAction.boundingBox();
                            const toggleBounds = await toggle.boundingBox();
                            assert.ok(actionBounds && toggleBounds && actionBounds.height >= 44 && toggleBounds.width >= 44);
                            assert.ok(Math.abs(actionBounds.x - (toggleBounds.x + toggleBounds.width) - 10) < 1);
                            assert.ok(Math.abs(bounds.x - (width - bounds.width) / 2) <= 12, 'Form remains centered');
                            if (width === 1440) {
                                assert.ok(await nav.getByRole('link', { name: 'Back to home' }).isVisible());
                            }

                        }
                    }
                    assert.ok(await form.locator('[name="email"]').evaluate(el => !!el.labels?.length && el.autocomplete === 'email'));
                    const switcher = form.locator('.auth-entry-switch');
                    assert.equal(await switcher.locator('a').innerText(), title === 'Sign In' ? 'Create an account' : 'Sign In');
                    assert.ok(await switcher.evaluate(el => el.previousElementSibling?.matches('.login-with')));
                    assert.deepEqual(await form.evaluate(el => {
                        const style = getComputedStyle(el);
                        return [style.backgroundColor, style.borderTopWidth, style.boxShadow, getComputedStyle(el.closest('main')).backgroundImage];
                    }), ['rgba(0, 0, 0, 0)', '0px', 'none', 'none'], 'Form sits directly on the page without a panel or grid');
                    assert.equal(await switcher.locator('a').getAttribute('href'), await nav.locator('.auth-nav-action').getAttribute('href'));
                    assert.ok(await switcher.locator('a').evaluate(el => el.getBoundingClientRect().height >= 44));
                    assert.equal(await authPage.locator('main.sign-body-entry').count(), 1);
                    const terms = authPage.locator('.sign-footer').getByRole('link', { name: 'Terms and Conditions' });
                    assert.equal(new URL(await terms.getAttribute('href')).pathname, '/terms');

                    const toggles = form.locator('[data-auth-password-toggle]');
                    assert.equal(await toggles.count(), title === 'Sign In' ? 1 : 2);
                    for (const toggleButton of await toggles.all()) {
                        const input = form.locator('#' + await toggleButton.getAttribute('aria-controls'));
                        assert.equal(await input.getAttribute('type'), 'password');
                        assert.ok(await toggleButton.evaluate(el => el.getBoundingClientRect().width >= 44 && el.getBoundingClientRect().height >= 44));
                        await input.fill('synthetic-preview');
                        await toggleButton.focus();
                        await authPage.keyboard.press('Space');
                        assert.equal(await input.getAttribute('type'), 'text');
                        assert.equal(await input.inputValue(), 'synthetic-preview');
                        assert.equal(await toggleButton.getAttribute('aria-pressed'), 'true');
                        await authPage.keyboard.press('Space');
                        assert.equal(await input.getAttribute('type'), 'password');
                        assert.equal(await toggleButton.getAttribute('aria-pressed'), 'false');
                        assert.equal(await input.inputValue(), 'synthetic-preview');
                        await input.clear();
                    }

                }
                await assertAuthLayout('Sign In');
                assert.equal(await authPage.getByRole('link', { name: 'Forgot Your Password?', exact: true }).count(), 1);
                assert.equal(await authPage.locator('input[name="remember"]').count(), 1);
                await authPage.locator('.auth-entry-switch a').click();
                await authPage.waitForURL('**/register?return_to=*');
                assert.equal(await authPage.locator('input[name="return_to"]').inputValue(), returnTo);
                await assertAuthLayout('Sign Up');
                assert.equal(await authPage.locator('.sign-nav-entry .auth-nav-outline').count(), 1);
                assert.equal(await authPage.locator('.auth-entry-switch a').getAttribute('href'), await authPage.locator('.sign-nav-entry .auth-nav-action').getAttribute('href'));
                assert.equal(await authPage.locator('input[name="password"]').getAttribute('autocomplete'), 'new-password');
                assert.equal(await authPage.locator('input[name="password_confirmation"]').getAttribute('minlength'), '8');
                assert.equal(await authPage.locator('#terms[required]').count(), 1);
                assert.equal(new URL(await authPage.locator('label[for="terms"] a').getAttribute('href')).pathname, '/terms');
                assert.equal(await authPage.locator('form input[name="_token"]').count(), 1);
                assert.deepEqual(await fixture('auth-account'), { count: 0, passwordMatches: false, loginLogs: 0 });
                const csrfRejected = await authPage.request.post(origin + '/register', { form: { email: 'auth-redesign@example.invalid', password: token, password_confirmation: token, terms: 'on' }, maxRedirects: 0 });
                assert.equal(csrfRejected.status(), 419, 'Missing CSRF token is rejected');
                await authPage.getByLabel('Email address', { exact: true }).fill('auth-redesign@example.invalid');
                await authPage.getByLabel('Password', { exact: true }).fill(token);
                await authPage.getByLabel('Confirm password', { exact: true }).fill(token + '-wrong');
                await authPage.locator('#terms').check();
                const [invalidRegistration] = await Promise.all([
                    authPage.waitForResponse(response => new URL(response.url()).pathname === '/register' && response.request().method() === 'POST'),
                    authPage.locator('.auth-entry-form').getByRole('button', { name: 'Sign Up', exact: true }).click(),
                ]);
                assert.equal(invalidRegistration.status(), 302);
                await authPage.locator('#register-password-error').waitFor();
                assert.equal(await authPage.locator('#register-password').getAttribute('aria-invalid'), 'true');
                assert.deepEqual(await fixture('auth-account'), { count: 0, passwordMatches: false, loginLogs: 0 });
                await authPage.getByLabel('Password', { exact: true }).fill(token);
                await authPage.getByLabel('Confirm password', { exact: true }).fill(token);
                await authPage.locator('#terms').check();
                const [registration] = await Promise.all([
                    authPage.waitForResponse(response => new URL(response.url()).pathname === '/register' && response.request().method() === 'POST'),
                    authPage.locator('.auth-entry-form').getByRole('button', { name: 'Sign Up', exact: true }).click(),
                ]);
                assert.equal(registration.status(), 302);
                await authPage.waitForURL(returnTo);
                await authPage.getByText('Registration successful', { exact: true }).waitFor();
                assert.deepEqual(await fixture('auth-account'), { count: 1, passwordMatches: true, loginLogs: 1 });
                assert.equal((await go(authPage, '/register/success')).status(), 200);
                await authPage.locator('form[action$="/logout"] button').click();
                await authPage.waitForURL(origin + '/');
                assert.equal((await go(authPage, entry)).status(), 200);
                await authPage.getByLabel('Email address', { exact: true }).fill('auth-redesign@example.invalid');
                await authPage.getByLabel('Password', { exact: true }).fill(token + '-wrong');
                const [invalidLogin] = await Promise.all([
                    authPage.waitForResponse(response => new URL(response.url()).pathname === '/login' && response.request().method() === 'POST'),
                    authPage.locator('.auth-entry-form').getByRole('button', { name: 'Sign In', exact: true }).click(),
                ]);
                assert.equal(invalidLogin.status(), 302);
                await authPage.locator('#login-email-error').waitFor();
                assert.equal(await authPage.locator('#login-email').getAttribute('aria-invalid'), 'true');
                await authPage.getByLabel('Password', { exact: true }).fill(token);
                const [loginResponse] = await Promise.all([
                    authPage.waitForResponse(response => new URL(response.url()).pathname === '/login' && response.request().method() === 'POST'),
                    authPage.locator('.auth-entry-form').getByRole('button', { name: 'Sign In', exact: true }).click(),
                ]);
                assert.equal(loginResponse.status(), 302);
                await authPage.waitForURL(returnTo);
                assert.equal((await go(authPage, '/register/success')).status(), 200);
                await authPage.getByText('Registration successful', { exact: true }).waitFor();
                assert.deepEqual(await fixture('auth-account'), { count: 1, passwordMatches: true, loginLogs: 1 });
                await authPage.close();
                console.log('PASS Auth redesign: desktop/mobile and themes, preserved OAuth link, CSRF and password mismatch rejection, persisted registration, invalid login rejection and real successful login.');
            }
        }
    }
    }
} catch (error) {
    console.error(ci ? logs.replaceAll(token, '[synthetic-token]') : logs);
    throw error;
} finally {
    try {
        await browser?.close();
    } finally {
        if (server && server.exitCode === null && server.signalCode === null) {
            const exited = once(server, 'exit');
            server.kill();
            await exited;
        }
        assert.equal(dirname(await realpath(scratch)), temporary);
        assert.ok(basename(scratch).startsWith('admin-forms-'));
        await rm(scratch, { recursive: true, maxRetries: 5, retryDelay: 250 });
    }
}
