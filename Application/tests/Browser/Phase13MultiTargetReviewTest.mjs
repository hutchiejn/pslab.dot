import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

function extractFunction(source, marker) {
    const start = source.indexOf(marker);
    assert.notEqual(start, -1, `Missing ${marker}`);
    const bodyStart = source.indexOf('{', start);
    let depth = 0;

    for (let index = bodyStart; index < source.length; index++) {
        if (source[index] === '{') depth++;
        if (source[index] !== '}') continue;
        depth--;
        if (depth === 0) {
            return source.slice(start, index + 1);
        }
    }

    throw new Error(`Unclosed ${marker}`);
}

function targetCard(id, label, type, investment, percentage, leverage) {
    return `
        <div data-target-investment-card data-account-id="${id}" data-market-kind="futures"
            data-account-label="${label}" data-market-label="Futures" data-environment="Testnet">
            <select data-target-investment-type name="execution_target_configs[${id}][investment_type]">
                <option ${type === 'Fixed' ? 'selected' : ''}>Fixed</option>
                <option ${type === 'Compounding' ? 'selected' : ''}>Compounding</option>
            </select>
            <input data-target-investment-value name="execution_target_configs[${id}][investment_value]" value="${investment}">
            <input data-target-compounding-percentage name="execution_target_configs[${id}][compounding_percentage]" value="${percentage}">
            <input data-target-leverage-input name="execution_target_configs[${id}][leverage]" value="${leverage}">
        </div>`;
}

const source = readFileSync('../assets/extra/js/bot-create.js', 'utf8');
const refresh = extractFunction(source, 'function refreshExecutionTargetReview()');
const browser = await chromium.launch({ headless: true });

try {
    const page = await browser.newPage();
    await page.setContent(`
        <form id="form">
            <select id="primary"><option value="1">Primary</option></select>
            <input type="checkbox" id="second" value="2" checked>
            <input type="checkbox" id="third" value="3">
            ${targetCard(1, 'Futures A — Primary', 'Fixed', 25, 0, 10)}
            ${targetCard(2, 'Futures B — Secondary', 'Compounding', 60, 35, 5)}
            ${targetCard(3, 'Futures C — Unselected', 'Fixed', 99, 0, 3)}
            <div data-review-targets></div>
        </form>`);
    await page.addScriptTag({ content: `
        const accountSelect = document.getElementById('primary');
        const targetCheckboxes = [document.getElementById('second'), document.getElementById('third')];
        const targetInvestmentCards = Array.from(document.querySelectorAll('[data-target-investment-card]'));
        const isEditMode = false;
        const formatMoney = (value) => Number.isFinite(value)
            ? value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : '--';
        ${refresh}
        window.refreshExecutionTargetReview = refreshExecutionTargetReview;
    ` });

    const review = async () => page.evaluate(() => ({
        text: document.querySelector('[data-review-targets]').textContent.replace(/\s+/g, ' ').trim(),
        targets: Array.from(document.querySelectorAll('[data-review-targets] > section')).map((target) => ({
            text: target.textContent.replace(/\s+/g, ' ').trim(),
            items: Object.fromEntries(Array.from(target.querySelectorAll('.bot-review-item')).map((item) => [
                item.querySelector('span').textContent,
                item.querySelector('strong').textContent,
            ])),
        })),
        payload: Array.from(new FormData(document.getElementById('form')).entries()),
    }));

    await page.evaluate(() => window.refreshExecutionTargetReview());
    let current = await review();
    assert.equal(current.targets.length, 2, 'renders every selected target only');
    assert.match(current.targets[0].text, /Futures A — Primary/, 'primary target renders first');
    assert.match(current.targets[1].text, /Futures B — Secondary/, 'additional target follows form order');
    assert.equal(current.targets[0].items['Investment Type'], 'Fixed', 'fixed target exposes its type');
    assert.equal(current.targets[0].items['Initial Margin'], '25.00 USDT', 'fixed target exposes its own investment');
    assert.equal(current.targets[0].items.Leverage, '10x', 'fixed target exposes its own leverage');
    assert.equal(current.targets[0].items['Compounding Percentage'], undefined, 'fixed target omits inactive compounding percentage');
    assert.equal(current.targets[1].items['Investment Type'], 'Compounding', 'compounding target exposes its type');
    assert.equal(current.targets[1].items['Initial Margin'], '60.00 USDT', 'compounding target retains required base investment');
    assert.equal(current.targets[1].items['Compounding Percentage'], '35.00%', 'compounding target exposes its own percentage');
    assert.equal(current.targets[1].items.Leverage, '5x', 'compounding target exposes its own leverage');
    assert.doesNotMatch(current.text, /Futures C — Unselected/, 'unselected target cannot bleed into review');

    const payloadBeforeRefresh = current.payload;
    await page.evaluate(() => window.refreshExecutionTargetReview());
    assert.deepEqual((await review()).payload, payloadBeforeRefresh, 'review refresh does not alter submission payload');

    await page.evaluate(() => {
        const card = document.querySelector('[data-account-id="2"]');
        card.querySelector('[data-target-investment-value]').value = '80';
        card.querySelector('[data-target-leverage-input]').value = '6';
        card.querySelector('[data-target-investment-type]').value = 'Fixed';
        window.refreshExecutionTargetReview();
    });
    current = await review();
    assert.equal(current.targets[1].items['Initial Margin'], '80.00 USDT', 'returning after edits reads current target controls');
    assert.equal(current.targets[1].items.Leverage, '6x', 'edited leverage refreshes independently');
    assert.equal(current.targets[1].items['Compounding Percentage'], undefined, 'changed fixed target removes inactive compounding percentage');

    await page.evaluate(() => {
        document.getElementById('second').checked = false;
        window.refreshExecutionTargetReview();
    });
    assert.equal((await review()).targets.length, 1, 'deselected target is removed on refresh');
    console.log('Phase 13 multi-target review browser checks passed (16 assertions).');
    await page.close();
} finally {
    await browser.close();
}
