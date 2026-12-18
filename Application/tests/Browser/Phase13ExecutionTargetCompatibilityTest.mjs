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
            return `function refreshExecutionTargetCompatibility() ${source.slice(bodyStart, index + 1)}`;
        }
    }

    throw new Error(`Unclosed ${marker}`);
}

function fixture(reasonAttribute) {
    const target = (id, market, environment) => `
        <label class="bot-choice form-check">
            <input type="checkbox" name="additional_exchange_api_key_ids[]" value="${id}"
                data-market-type="${market}" data-environment="${environment}">
            <span ${reasonAttribute} hidden></span>
        </label>`;

    return `
        <form id="form">
            <select id="primary">
                <option value="">-- Select --</option>
                <option value="1" data-market-type="futures" data-environment="testnet">Futures</option>
                <option value="3" data-market-type="spot" data-environment="testnet">Spot</option>
            </select>
            <div id="picker" data-max-targets="3">
                ${target(1, 'futures', 'testnet')}
                ${target(2, 'futures', 'testnet')}
                ${target(3, 'spot', 'testnet')}
                ${target(4, 'futures', 'testnet')}
                ${target(5, 'spot', 'testnet')}
                ${target(6, 'futures', 'live')}
                ${target(7, 'futures', 'testnet')}
                <span id="count"></span>
            </div>
        </form>`;
}

async function runSelector(browser, kind, source, marker) {
    const page = await browser.newPage();
    const normal = kind === 'normal';
    const reasonAttribute = normal
        ? 'data-execution-target-reason'
        : 'data-copy-execution-target-reason';
    const refresh = extractFunction(source, marker);

    await page.setContent(fixture(reasonAttribute));
    await page.addScriptTag({ content: `
        const ${normal ? 'accountSelect' : 'exchangeAccount'} = document.getElementById('primary');
        const targetPicker = document.getElementById('picker');
        const targetCheckboxes = Array.from(targetPicker.querySelectorAll('input[type="checkbox"]'));
        const targetCount = document.getElementById('count');
        const maxTargets = Number(targetPicker.dataset.maxTargets || 1);
        const ${normal ? 'syncTargetInvestmentCards' : 'syncTargetCards'} = function () {};
        ${refresh}
        window.refreshExecutionTargetCompatibility = refreshExecutionTargetCompatibility;
    ` });

    const state = async () => page.evaluate((reasonSelector) => {
        const targets = {};
        document.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            const reason = checkbox.closest('label').querySelector(reasonSelector);
            targets[checkbox.value] = {
                checked: checkbox.checked,
                disabled: checkbox.disabled,
                reason: reason.hidden ? '' : reason.textContent,
            };
        });

        return {
            count: document.getElementById('count').textContent,
            targets,
            submitted: Array.from(new FormData(document.getElementById('form')).values()),
        };
    }, `[${reasonAttribute}]`);
    const setPrimary = (value) => page.selectOption('#primary', value);
    const setChecked = (id, checked) => page.evaluate(({ id, checked }) => {
        document.querySelector(`input[value="${id}"]`).checked = checked;
    }, { id, checked });
    const refreshPage = () => page.evaluate(() => window.refreshExecutionTargetCompatibility());

    await setPrimary('1');
    await refreshPage();
    let current = await state();
    assert.equal(current.count, '1');
    assert.equal(current.targets['2'].disabled, false, `${kind}: same-market target should remain selectable`);
    assert.equal(current.targets['3'].disabled, true, `${kind}: Spot should be disabled for Futures`);
    assert.equal(current.targets['3'].reason, 'Incompatible market type');
    assert.equal(current.targets['6'].reason, 'Incompatible environment');

    await setChecked('2', true);
    await setChecked('4', true);
    await refreshPage();
    current = await state();
    assert.equal(current.count, '3');
    assert.equal(current.targets['7'].reason, 'Plan exchange limit reached');
    assert.equal(current.targets['3'].reason, 'Incompatible market type');

    await setChecked('4', false);
    await refreshPage();
    current = await state();
    assert.equal(current.targets['7'].disabled, false, `${kind}: plan-limit release should restore compatible Futures`);
    assert.equal(current.targets['3'].disabled, true, `${kind}: plan-limit release must not restore Spot`);

    await setChecked('3', true);
    await refreshPage();
    current = await state();
    assert.equal(current.targets['3'].checked, false, `${kind}: stale incompatible target must be cleared`);
    assert.equal(current.submitted.includes('3'), false, `${kind}: stale incompatible target must not submit`);

    await setPrimary('3');
    await refreshPage();
    current = await state();
    assert.equal(current.targets['2'].disabled, true, `${kind}: Futures should be disabled for Spot`);
    assert.equal(current.targets['5'].disabled, false, `${kind}: same-market Spot should remain selectable`);

    await setPrimary('');
    await refreshPage();
    current = await state();
    assert.equal(current.count, '0');
    assert.equal(Object.values(current.targets).every((target) => !target.disabled), true, `${kind}: no anchor should restore eligibility`);

    await setChecked('2', true);
    await refreshPage();
    current = await state();
    assert.equal(current.targets['3'].disabled, true, `${kind}: first checked target should anchor market type`);
    await setChecked('2', false);
    await refreshPage();
    current = await state();
    assert.equal(Object.values(current.targets).every((target) => !target.disabled), true, `${kind}: clearing final target should restore eligibility`);

    await page.close();
}

const browser = await chromium.launch({ headless: true });

try {
    await runSelector(
        browser,
        'normal',
        readFileSync('../assets/extra/js/bot-create.js', 'utf8'),
        'function refreshExecutionTargetCompatibility()'
    );
    await runSelector(
        browser,
        'copier',
        readFileSync('resources/views/copy-trade/accept.blade.php', 'utf8'),
        'const refreshExecutionTargetCompatibility = function ()'
    );
    console.log('Phase 13 execution-target compatibility browser checks passed (2 selectors).');
} finally {
    await browser.close();
}
