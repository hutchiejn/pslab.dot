import { execFile } from 'node:child_process';
import { mkdtemp } from 'node:fs/promises';
import { createServer } from 'node:http';
import { join } from 'node:path';
import { promisify } from 'node:util';
import { chromium } from 'playwright';

const profile = await mkdtemp(join(process.env.TEMP, 'browser-'));
const syntheticVariables = Object.keys(process.env);
const server = createServer((request, response) => {
    if (request.url === '/redirect') {
        response.writeHead(302, { Location: 'http://192.0.2.1:8080/boundary' }).end();
        return;
    }
    response.end(request.url === '/boundary' ? 'sandbox-boundary' : 'synthetic fixture');
});
let sandboxBrowser;
try {
    await new Promise((resolve, reject) => server.once('error', reject).listen(0, '127.0.0.1', resolve));
    const url = `http://127.0.0.1:${server.address().port}/boundary`;
    const { stdout } = await promisify(execFile)('C:\\pslab-test\\php\\php.exe', [
        '-c', 'C:\\pslab-test\\php\\test.ini', 'tests/Isolation/http-probe.php', url,
    ], { timeout: 12000, windowsHide: true });

    sandboxBrowser = await chromium.launchPersistentContext(profile, {
        executablePath: 'C:\\pslab-test\\browser\\chrome-headless-shell.exe',
        headless: true,
        args: ['--no-proxy-server'],
    });
    const page = sandboxBrowser.pages()[0];
    await page.goto(url, { timeout: 5000 });
    const guestLoopback = (await page.locator('body').innerText()) === 'sandbox-boundary';
    const cleanProfile = (await sandboxBrowser.cookies()).length === 0;
    let outsideStatus = null;
    let outsideError = null;
    try {
        const response = await page.goto('http://192.0.2.1:8080/boundary', { timeout: 5000 });
        outsideStatus = response?.status() ?? null;
    } catch (error) {
        outsideError = error.message.match(/ERR_[A-Z_]+/)?.[0] ?? error.name;
    }
    const blockedErrors = new Set([
        'ERR_ADDRESS_UNREACHABLE', 'ERR_CONNECTION_FAILED', 'ERR_CONNECTION_REFUSED', 'ERR_CONNECTION_TIMED_OUT',
        'ERR_INTERNET_DISCONNECTED', 'ERR_NETWORK_ACCESS_DENIED', 'ERR_NETWORK_CHANGED', 'ERR_TIMED_OUT', 'TimeoutError',
    ]);
    const checks = {
        ...JSON.parse(stdout),
        chromium_loopback: guestLoopback,
        chromium_egress_denied: blockedErrors.has(outsideError) && outsideStatus === null,
        chromium_profile_empty: cleanProfile,
        no_proxy_environment: syntheticVariables.every(name => !/proxy/i.test(name)),
    };
    if (process.env.PSLAB_NETWORK_PROBE === 'extended') {
        const { stdout: workerOutput } = await promisify(execFile)('C:\\pslab-test\\php\\php.exe', [
            '-c', 'C:\\pslab-test\\php\\test.ini', 'vendor/bin/phpunit', '--do-not-cache-result',
            'tests/Isolation/NetworkBoundaryProbeTest.php',
        ], { env: { ...process.env, PSLAB_LOOPBACK_BASE: new URL(url).origin }, timeout: 30000, windowsHide: true });
        const details = workerOutput.split(/\r?\n/).find(line => line.startsWith('{"stream_loopback"'));
        if (!details) throw new Error('The queued PHP child did not export its stream and proxy checks.');
        Object.assign(checks, JSON.parse(details));
        await page.goto(url, { timeout: 5000 });
        const browserWorker = await page.evaluate(async localUrl => {
            const script = new Blob([`onmessage = async ({ data: localUrl }) => {
                const local = await fetch(localUrl, { signal: AbortSignal.timeout(2500) });
                const loopback = local.ok && (await local.text()) === 'sandbox-boundary';
                try { await fetch('http://192.0.2.1:8080/boundary', { mode: 'no-cors', signal: AbortSignal.timeout(2500) }); postMessage({ loopback, denied: false }); }
                catch { postMessage({ loopback, denied: true }); }
            };`], { type: 'text/javascript' });
            const scriptUrl = URL.createObjectURL(script);
            const worker = new Worker(scriptUrl);
            try {
                return await new Promise(resolve => {
                    worker.onmessage = event => resolve(event.data);
                    worker.onerror = () => resolve({ loopback: false, denied: false });
                    setTimeout(() => resolve({ loopback: false, denied: false }), 6000);
                    worker.postMessage(localUrl);
                });
            } finally { worker.terminate(); URL.revokeObjectURL(scriptUrl); }
        }, url);
        checks.chromium_worker_loopback = browserWorker.loopback;
        checks.chromium_worker_egress_denied = browserWorker.denied;
    }
    console.log(JSON.stringify({ ...checks, chromium_external_error: outsideError, chromium_external_status: outsideStatus }));
    process.exitCode = Object.values(checks).every(Boolean) ? 0 : 1;
} finally {
    await sandboxBrowser?.close();
    server.close();
}
