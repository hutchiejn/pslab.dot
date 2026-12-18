import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const baseURL = process.env.APP_URL || 'http://pscriptlab.test';
const artifacts = new URL('../../../output/playwright/', import.meta.url);
await mkdir(artifacts, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const errors = [];

try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    page.on('pageerror', error => errors.push(error.message));

    async function open(path) {
        const response = await page.goto(`${baseURL}${path}`, { waitUntil: 'load' });
        assert.equal(response.status(), 200);
        await page.evaluate(() => document.fonts.ready);
        if (await page.locator('#acceptCookie').count()) {
            await page.locator('#acceptCookie').click();
            await page.locator('#acceptCookie').waitFor({ state: 'hidden' });
        }
        if (await page.locator('.phpdebugbar-close-btn:visible').count()) await page.locator('.phpdebugbar-close-btn:visible').click();
        await page.waitForFunction(() => !document.querySelector('.section-inner[data-aos]') || document.querySelector('.section-inner').classList.contains('aos-animate'));
        await page.waitForFunction(() => Number(getComputedStyle(document.querySelector('.section-inner')).opacity) === 1);
    }

    async function shell() {
        return page.evaluate(() => ({
            navbar: document.querySelector('.nav-bar').outerHTML,
            footer: document.querySelector('.ldp-footer-container').outerHTML,
            font: getComputedStyle(document.querySelector('h1')).fontFamily,
            stepCard: (() => {
                const style = getComputedStyle(document.querySelector('.tl-step-card'));
                return { padding: style.padding, radius: style.borderRadius };
            })(),
        }));
    }

    await open('/pricing');
    const reference = await shell();
    await open('/affiliates');
    const affiliate = await shell();
    assert.equal(affiliate.font, reference.font, 'Typography must match the existing Pricing page');
    assert.deepEqual(affiliate.stepCard, reference.stepCard, 'Setup cards must share the Pricing page spacing and border radius');
    assert.equal(await page.locator('.nav-bar-primary a').count(), 4);
    assert.equal(await page.locator('.ldp-footer-container a[href$="/affiliates/terms"]').count(), 1);
    assert.equal(await page.locator('.affiliate-demo__label').filter({ hasText: 'Demo data' }).count(), 1);
    assert.equal(await page.locator('.af-hero .affiliate-demo').count(), 0);
    assert.equal(await page.locator('.af-referral-timeline li').count(), 3);
    assert.equal(await page.locator('h1').count(), 1);
    assert.match(await page.locator('[data-affiliate-join]').getAttribute('href'), /\/(register|login|user\/settings\/affiliate)/);
    assert.equal(await page.locator('link[href*="affiliates.css"], script[src*="gsap"], script[src*="affiliates.js"]').count(), 0);
    assert.equal(await page.locator('.tl-step-card').count(), 3);
    const estimator = page.locator('[data-affiliate-estimator]');
    assert.ok(await estimator.isVisible());
    const publicRate = Number(await estimator.getAttribute('data-rate'));
    const currency = await estimator.getAttribute('data-currency');
    const currencyFirst = await estimator.getAttribute('data-currency-position') === '1';
    function estimatedMoney(value) {
        const amount = new Intl.NumberFormat('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value);
        return currencyFirst ? `${currency} ${amount}` : `${amount} ${currency}`;
    }
    const interval = page.locator('#referral-estimate-interval');
    const plan = page.locator('#referral-estimate-plan');
    const amount = page.locator('#referral-estimate-amount');
    if (await plan.count()) {
        const intervals = await interval.locator('option').evaluateAll(options => options.map(option => option.value));
        for (const intervalValue of intervals) {
            await interval.selectOption(intervalValue);
            const planOptions = await plan.locator('option[data-price]').evaluateAll(options =>
                options.map(option => ({ value: option.value, interval: option.dataset.interval, price: Number(option.dataset.price) }))
            );
            assert.ok(planOptions.length);
            for (const option of planOptions) {
                assert.equal(option.interval, intervalValue);
                await plan.selectOption(option.value);
                assert.equal(Number(await amount.inputValue()), option.price);
                assert.equal(await page.locator('[data-estimate-result]').textContent(), estimatedMoney(50 * option.price * publicRate / 100));
            }
        }
        await plan.selectOption('');
    }
    assert.equal(await page.locator('[data-estimate-result]').textContent(), estimatedMoney(50 * publicRate));
    for (const payments of [5, 10, 25]) {
        const preset = estimator.getByRole('button', { name: `${payments} payments`, exact: true });
        await preset.click();
        assert.equal(await preset.getAttribute('aria-pressed'), 'true');
        assert.equal(await estimator.locator('[data-estimate-preset][aria-pressed="true"]').count(), 1);
        assert.equal(await page.locator('[data-estimate-count]').textContent(), String(payments));
        assert.equal(await page.locator('[data-estimate-result]').textContent(), estimatedMoney(payments * publicRate));
    }
    await page.locator('#referral-estimate-count').focus();
    await page.keyboard.press('Home');
    await page.keyboard.press('ArrowRight');
    assert.equal(await page.locator('[data-estimate-count]').textContent(), '10');
    assert.equal(await estimator.getByRole('button', { name: '10 payments', exact: true }).getAttribute('aria-pressed'), 'true');
    await page.locator('#referral-estimate-amount').fill('99.50');
    assert.equal(await page.locator('[data-estimate-result]').textContent(), estimatedMoney(9.95 * publicRate));
    await page.locator('#referral-estimate-amount').fill('');
    assert.equal(await page.locator('#referral-estimate-amount').getAttribute('aria-invalid'), 'true');
    assert.equal(await page.locator('[data-estimate-result]').textContent(), 'Enter a valid payment amount.');
    await page.locator('#referral-estimate-amount').fill('0');
    assert.equal(await page.locator('[data-estimate-result]').textContent(), estimatedMoney(0));
    await page.locator('#referral-estimate-amount').fill('100');
    await page.locator('#referral-estimate-count').evaluate(input => { input.value = '50'; input.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.getByRole('button', { name: 'Copy disclosure text' }).click();
    assert.equal(await page.locator('[data-copy-target="affiliate-disclosure-text"]').textContent(), 'Copied');
    await page.evaluate(() => { if (typeof window.toastr?.clear === 'function') window.toastr.clear(); });
    await page.locator('[data-affiliate-landing]').getByRole('link', { name: 'How It Works', exact: true }).click();
    assert.match(page.url(), /#how-it-works$/);
    const questions = page.locator('#affiliateFaq .accordion-button');
    const questionCount = await questions.count();
    assert.equal(questionCount, 11);
    for (let index = 0; index < questionCount; index++) {
        await questions.nth(index).click();
        await page.locator(`#affiliate-answer-${index}`).waitFor({ state: 'visible' });
        assert.equal(await questions.nth(index).getAttribute('aria-expanded'), 'true');
    }

    for (const width of [1440, 1024, 390, 360]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const theme of ['dark', 'light']) {
            await page.evaluate(value => window.PinescriptLabTheme.set(value), theme);
            await page.evaluate(() => window.scrollTo(0, 0));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${width}px ${theme} has horizontal overflow`);
            const hero = await page.locator('.af-hero').evaluate(header => {
                const h1 = header.querySelector('h1');
                return { titleLines: h1.getBoundingClientRect().height / parseFloat(getComputedStyle(h1).lineHeight), actionsBottom: header.querySelector('.tl-actions').getBoundingClientRect().bottom };
            });
            assert.ok(hero.titleLines <= 3.1, `${width}px headline wraps too far`);
            assert.ok(hero.actionsBottom < 800, `${width}px hero actions must fit in the first viewport`);
            const primaryContrasts = await page.locator('[data-affiliate-landing] .ldp-btn-gradient').evaluateAll(buttons => {
                const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
                function luminance(color) {
                    context.fillStyle = color;
                    context.fillRect(0, 0, 1, 1);
                    return [...context.getImageData(0, 0, 1, 1).data].slice(0, 3).map(value => {
                        value /= 255;
                        return value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4;
                    }).reduce((total, value, index) => total + value * [.2126, .7152, .0722][index], 0);
                }
                return buttons.flatMap(button => {
                    const style = getComputedStyle(button);
                    const text = luminance(style.color);
                    return (style.backgroundImage.match(/rgba?\([^)]*\)|color\([^)]*\)/g) || []).map(color => {
                        const background = luminance(color);
                        return (Math.max(text, background) + .05) / (Math.min(text, background) + .05);
                    });
                });
            });
            assert.equal(primaryContrasts.length, 4, 'Both primary CTAs must retain the two-color brand gradient');
            assert.ok(primaryContrasts.every(ratio => ratio >= 4.5), `${theme} primary CTA contrast: ${primaryContrasts}`);
            await page.screenshot({ path: fileURLToPath(new URL(`affiliates-shared-${width}-${theme}.png`, artifacts)), fullPage: true });
        }
    }

    await page.locator('.nav-bar-menu-btn').click();
    assert.ok(await page.locator('#navbarMenu').evaluate(menu => menu.classList.contains('show') || menu.classList.contains('active')));
    await page.locator('.nav-bar-menu-close').click();
    await page.emulateMedia({ reducedMotion: 'reduce' });
    assert.ok(await page.locator('[data-affiliate-join]').isVisible());
    await page.locator('#referral-estimate-amount').fill('-1');
    assert.equal(await page.locator('#referral-estimate-amount').getAttribute('aria-invalid'), 'true');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'Mobile validation feedback must not overflow');
    await page.locator('#referral-estimate-amount').fill('100');
    assert.deepEqual(errors, []);
    console.log(JSON.stringify({ sharedShell: 'shared Tradeless shell with affiliate section navigation', themes: 'light and dark', widths: [1440, 1024, 390, 360], estimator: 'passed', disclosureCopy: 'passed', conditionsAccordion: 'passed', pageErrors: errors }, null, 2));
} finally {
    await browser.close();
}
