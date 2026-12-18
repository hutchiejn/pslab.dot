import { bars, lineChart, records, rowEditor } from './crypto-tool-views.js';

const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 2 });
const decimal = new Intl.NumberFormat('en-US', { maximumSignificantDigits: 9 });
const percentFormat = new Intl.NumberFormat('en-US', { style: 'percent', maximumFractionDigits: 2 });

function number(value, label, min = 0, max = Infinity, allowMinimum = false) {
    const n = Number(value);
    if (value == null || String(value).trim() === '' || !Number.isFinite(n) || (allowMinimum ? n < min : n <= min) || n > max) {
        throw new Error('Check ' + label + ' and enter a value within range.');
    }
    return n;
}
const percentage = (value, label) => number(value, label, 0, 100, true) / 100;
function display(n, format = decimal) {
    if (!Number.isFinite(n)) throw new Error('These values exceed the calculation range.');
    return format.format(n);
}
const usd = n => display(n, money);
const pct = n => display(n, percentFormat);
function series(text) {
    const values = text.trim().split(/[\s,;]+/);
    if (values.length > 20000) throw new Error('Enter up to 20,000 prices.');
    return values.map(v => number(v, 'each price'));
}

const calculators = {
    'crypto-profit-calculator'(v, views) {
        const budget = number(v.budget, 'purchase budget');
        const fee = percentage(v.fee, 'fee percentage');
        const units = budget / (number(v.entry, 'buy price') * (1 + fee));
        const proceeds = units * number(v.exit, 'sell price') * (1 - fee);
        views.push(bars('Investment comparison', [['Starting budget', budget, usd(budget)], ['Net sale proceeds', proceeds, usd(proceeds)]]));
        views.push(records('Fee breakdown', ['Trade','Fee (USD)'], [['Buy',usd(units * v.entry * fee)],['Sell',usd(units * v.exit * fee)]]));
        return [['Net profit / loss', usd(proceeds - budget)], ['Return on budget', pct(proceeds / budget - 1)], ['Units purchased', display(units)]];
    },
    'trading-fee-calculator'(v, views) {
        const size = number(v.order, 'order value');
        const a = size * percentage(v.rateA, 'rate A');
        const b = size * percentage(v.rateB, 'rate B');
        views.push(bars('Fee on the same order', [[v.rateA + '% rate',a,usd(a)], [v.rateB + '% rate',b,usd(b)]]));
        return [['Cost difference', usd(Math.abs(a - b))], ['Fee at rate A', usd(a)], ['Fee at rate B', usd(b)]];
    },
    'position-size-calculator'(v) {
        const entry = number(v.entry, 'entry price');
        const distance = Math.abs(entry - number(v.stop, 'stop price'));
        if (!distance) throw new Error('The stop must differ from the entry.');
        const risk = number(v.balance, 'balance') * number(v.risk, 'risk percentage (above 0 and up to 100)', 0, 100) / 100;
        return [['Position size (units)', display(risk / distance)], ['Position value at entry', usd(risk / distance * entry)], ['Risk budget', usd(risk)], ['Balance at risk', pct(risk / v.balance), risk / v.balance]];
    },
    'risk-reward-calculator'(v, views) {
        const entry = number(v.entry, 'entry price');
        const stop = number(v.stop, 'stop price') - entry;
        const target = number(v.target, 'target price') - entry;
        if (Math.sign(stop) === Math.sign(target) || !stop || !target) throw new Error('Place the stop and target on opposite sides of entry.');
        const ratio = Math.abs(target / stop);
        views.push(bars('Price levels (USD)', [['Stop-loss',Number(v.stop),display(Number(v.stop))],['Entry',entry,display(entry)],['Take-profit',Number(v.target),display(Number(v.target))]]));
        return [['Risk to reward', '1 : ' + display(ratio)], ['Break-even win rate', pct(1 / (1 + ratio))], ['Risk per unit', usd(Math.abs(stop))], ['Reward per unit', usd(Math.abs(target))]];
    },
    'liquidation-calculator'(v, views) {
        const entry = number(v.entry, 'entry price');
        const leverage = number(v.leverage, 'leverage (at least 1)', 1, Infinity, true);
        const maintenance = percentage(v.maintenance, 'maintenance rate');
        if (maintenance >= 1 / leverage) throw new Error('Initial margin must exceed maintenance margin.');
        const direction = v.side === 'Long' ? 1 : -1;
        const price = entry * (1 - direction / leverage) / (1 - direction * maintenance);
        views.push(bars('Estimated liquidation distance', [['Entry',entry,usd(entry)],['Liquidation',price,usd(price)]]));
        return [['Estimated mark price (USD)', display(price)], ['Distance from entry', pct(Math.abs(price / entry - 1))], ['Initial margin per unit', usd(entry / leverage)]];
    },
    'dca-calculator'(v, views) {
        const amount = number(v.amount, 'contribution');
        const prices = series(v.prices);
        const units = prices.reduce((sum, price) => sum + amount / price, 0);
        const cost = prices.length * amount;
        const value = units * number(v.current, 'valuation price');
        views.push(lineChart('Cumulative investment (USD)', [0,...prices.map((_,i)=>amount*(i+1))], usd, 'Before purchase', 'Purchase ' + prices.length));
        return [['Portfolio value', usd(value)], ['Total contributed', usd(cost)], ['Average cost per unit', usd(cost / units)], ['Units accumulated', display(units)], ['Unrealized gain / loss', usd(value - cost)]];
    },
    'crypto-converter'(v) {
        if (v.from === v.to) throw new Error('Select two different currencies.');
        const converted = number(v.amount, 'amount', 0, Infinity, true) * number(v.rate, 'conversion rate');
        return [['Converted amount', display(converted) + ' ' + v.to], ['Reference rate', '1 ' + v.from + ' = ' + display(Number(v.rate)) + ' ' + v.to]];
    },
    'portfolio-calculator'(v) {
        const assets = new Map();
        let basis = 0;
        let total = 0;
        for (const line of v.holdings.trim().split(/\r?\n/)) {
            const parts = line.split(',').map(cell => cell.trim());
            if (parts.length !== 4 || !parts[0]) throw new Error('Each row needs symbol, units, average cost and current price.');
            const units = number(parts[1], 'units');
            const value = units * number(parts[3], 'current price', 0, Infinity, true);
            basis += units * number(parts[2], 'average cost', 0, Infinity, true);
            total += value;
            const symbol = parts[0].toUpperCase();
            assets.set(symbol, (assets.get(symbol) ?? 0) + value);
        }
        return [['Portfolio value', usd(total)], ['Cost basis', usd(basis)], ['Unrealized gain / loss', usd(total - basis)], ['Return on cost', basis ? pct(total / basis - 1) : 'No cost basis'],
            ...Array.from(assets, ([symbol, value]) => [symbol + ' allocation', total ? pct(value / total) : 'No market value', total ? value / total : undefined])];
    },
    'exchange-comparison-tool'(v, views) {
        const order = number(v.order, 'trade value');
        const cost = name => order * percentage(v[name], name + ' trading rate') + number(v[name + 'Withdrawal'], name + ' withdrawal charge', 0, Infinity, true);
        const a = cost('binance'), b = cost('bybit');
        views.push(bars('Trade and withdrawal costs', [['Binance',a,usd(a)],['Bybit',b,usd(b)]]),
            records('Cost breakdown',['Exchange','Trading fee','Withdrawal'],[['Binance',usd(order * v.binance / 100),usd(+v.binanceWithdrawal)],['Bybit',usd(order * v.bybit / 100),usd(+v.bybitWithdrawal)]]));
        return [['Cost difference', usd(Math.abs(a - b))], ['Binance estimated total', usd(a)], ['Bybit estimated total', usd(b)]];
    },
    'strategy-backtester'(v, views) {
        const prices = series(v.prices);
        const window = number(v.window, 'moving-average window (at least 2 and shorter than the price series)', 2, prices.length - 1, true);
        if (!Number.isInteger(window)) throw new Error('Use a whole number of periods.');
        const budget = number(v.budget, 'starting capital');
        const fee = percentage(v.fee, 'fee');
        let cash = budget, units = 0, fills = 0, sum = prices.slice(0, window).reduce((a, b) => a + b, 0);
        const equity = Array(window).fill(budget), drawdown = Array(window).fill(0), trades = [];
        let peak = budget;
        for (let i = window; i < prices.length; i++) {
            const signal = prices[i - 1] > sum / window;
            if (signal && cash > 0) {
                units = cash / (prices[i] * (1 + fee));
                cash = 0;
                fills++;
                trades.push([i + 1, 'Buy', display(prices[i]), display(units)]);
            } else if (!signal && units > 0) {
                trades.push([i + 1, 'Sell', display(prices[i]), display(units)]);
                cash = units * prices[i] * (1 - fee);
                units = 0;
                fills++;
            }
            sum += prices[i] - prices[i - window];
            const balance = cash + units * prices[i];
            peak = Math.max(peak, balance);
            equity.push(balance);
            drawdown.push(balance / peak - 1);
        }
        const end = cash + units * prices.at(-1);
        views.push(lineChart('Equity at each close', equity, usd, 'Close 1', 'Close ' + prices.length),
            lineChart('Drawdown from peak', drawdown, pct, 'Close 1', 'Close ' + prices.length),
            records('Executed fills', ['Close','Side','Price (USD)','Units'], trades));
        return [['Ending equity', usd(end)], ['Strategy return', pct(end / budget - 1)], ['Buy-and-hold return', pct(prices.at(-1) / (prices[0] * (1 + fee)) - 1)], ['Executed fills', display(fills)]];
    },
    'bitcoin-halving-tracker'(v, views) {
        const height = number(v.height, 'block height', 0, Number.MAX_SAFE_INTEGER, true);
        if (!Number.isInteger(height)) throw new Error('Use a whole block height.');
        const era = Math.floor(height / 210000);
        const milestones = Array.from({length: Math.min(era,33)}, (_,i)=>[display(210000 * (i+1)), display(Math.floor(5000000000 / 2 ** (i+1)) / 100000000) + ' BTC']);
        views.push(records('Halvings through the entered height', ['Block height','New subsidy'], milestones));
        const subsidy = Math.floor(5000000000 / 2 ** era) / 100000000;
        if (!subsidy) return [['Block subsidy', '0 BTC'], ['Next halving', 'Subsidy schedule complete']];
        const next = (era + 1) * 210000;
        const progress = (height % 210000) / 210000;
        return [['Blocks remaining', display(next - height)], ['Cycle completed', pct(progress), progress], ['Next halving height', display(next)], ['Estimated time remaining', display((next - height) / 144) + ' days'], ['Current block subsidy', display(subsidy) + ' BTC'], ['Next subsidy', display(Math.floor(5000000000 / 2 ** (era + 1)) / 100000000) + ' BTC']];
    },
};

function sentiment(payload, views) {
    if (!Array.isArray(payload.data) || !payload.data.length) throw new Error('The provider returned no readings.');
    const data = payload.data.map(row => {
        const value = number(row.value, 'index value', 0, 100, true);
        const time = new Date(number(row.timestamp, 'reading date') * 1000);
        return { value, date: time.toISOString().slice(0, 10), label: row.value_classification };
    });
    const values = data.map(row => row.value);
    views.push(lineChart('Sentiment history · index points', values.slice().reverse(), display, data.at(-1).date, data[0].date));
    return [['Latest reading', data[0].value + ' / 100 · ' + data[0].label, data[0].value / 100], ['Observation date (UTC)', data[0].date],
        ['Average over ' + data.length + ' readings', display(values.reduce((a, b) => a + b, 0) / values.length)],
        ['Period range', Math.min(...values) + ' – ' + Math.max(...values)],
        ...data.slice(1, 7).map(row => [row.date, row.value + ' · ' + row.label])];
}

function start(root) {
    const slug = root.dataset.cryptoTool;
    const form = root.querySelector('form');
    const status = root.querySelector('#ct-status');
    const results = root.querySelector('#ct-results');
    const visuals = root.querySelector('#ct-visuals');
    const freshness = root.querySelector('#ct-freshness');
    if (slug === 'dca-calculator') rowEditor(form.elements.prices, ['Purchase price (USD)']);
    if (slug === 'portfolio-calculator') rowEditor(form.elements.holdings, ['Symbol','Units','Average cost','Current price']);
    let generation = 0;
    function render(rows, views) {
        const list = document.createElement('dl');
        for (const [name, value, fraction] of rows) {
            const term = document.createElement('dt');
            const detail = document.createElement('dd');
            term.textContent = name;
            detail.textContent = value;
            if (fraction !== undefined) {
                const meter = document.createElement('meter');
                meter.value = fraction;
                meter.setAttribute('aria-label', name);
                meter.setAttribute('aria-valuetext', value);
                detail.append(meter);
            }
            const metric = document.createElement('div');
            metric.append(term,detail);
            list.append(metric);
        }
        results.replaceChildren(list);
        visuals.replaceChildren(...views);
    }
    function empty(message) {
        results.textContent = message;
        visuals.replaceChildren();
    }
    function reportCompletedAction() {
        const url = root.dataset.analyticsUrl;
        const token = root.dataset.analyticsToken;
        if (!url || !token) return;
        // Only send the allowlisted tool slug and event type. Never send form inputs.
        try {
            void fetch(url, {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ tool: slug, event: 'completed' }),
            }).catch(() => {});
        } catch { /* analytics must not interfere with tool output */ }
    }
    function calculate(track = false) {
        empty('Review the inputs to calculate your result.');
        status.textContent = '';
        const views = [];
        try {
            render(calculators[slug](Object.fromEntries(new FormData(form)), views), views);
            if (track) reportCompletedAction();
        }
        catch (error) { status.textContent = error.message; }
    }
    async function load(track = false) {
        const current = ++generation;
        const fields = form.elements;
        status.textContent = 'Loading source data…';
        empty('Waiting for source data…');
        freshness.textContent = '';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const endpoints = {
                'market-sentiment-tracker': 'https://api.alternative.me/fng/?limit=' + (fields.days?.value ?? ''),
                'bitcoin-halving-tracker': 'https://mempool.space/api/blocks/tip/height',
                'crypto-converter': 'https://api.coinbase.com/v2/exchange-rates?currency=' + (fields.from?.value ?? ''),
            };
            const response = await fetch(endpoints[slug], { signal: controller.signal, credentials: 'omit' });
            if (!response.ok) throw new Error('Data source unavailable');
            const payload = await response.json();
            if (generation !== current) return;
            const views = [];
            if (slug === 'market-sentiment-tracker') render(sentiment(payload, views), views);
            else {
                if (slug === 'bitcoin-halving-tracker') fields.height.value = number(payload, 'block height', 0, Number.MAX_SAFE_INTEGER, true);
                else fields.rate.value = number(payload.data?.rates?.[fields.to.value], 'reference rate');
                if (!form.reportValidity()) { status.textContent = 'Review your inputs.'; return; }
                render(calculators[slug](Object.fromEntries(new FormData(form)), views), views);
            }
            freshness.textContent = 'Source retrieved ' + new Date().toLocaleString() + '.';
            status.textContent = 'Data loaded.';
            if (track) reportCompletedAction();
        } catch {
            if (generation === current) {
                empty('No result available.');
                status.textContent = slug === 'market-sentiment-tracker' ? 'Readings are unavailable. Try loading them again.' : 'Could not load reference data. Enter a value manually or try again.';
            }
        } finally { clearTimeout(timeout); }
    }
    form.addEventListener('input', event => {
        generation++;
        empty(slug === 'market-sentiment-tracker' ? 'Load readings for the selected window.' : 'Inputs changed. Calculate to update.');
        status.textContent = '';
        if (['height','rate','from','to','days'].includes(event.target.name)) freshness.textContent = '';
        if (slug === 'crypto-converter' && ['from', 'to'].includes(event.target.name)) form.elements.rate.value = '';
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        generation++;
        if (slug === 'market-sentiment-tracker') load(true);
        else calculate(true);
    });
    root.querySelector('#ct-fetch')?.addEventListener('click', () => load(true));
    root.querySelector('#ct-swap')?.addEventListener('click', () => {
        const {from,to,rate} = form.elements;
        const previous = Number(rate.value);
        [from.value,to.value] = [to.value,from.value];
        generation++;
        rate.value = previous > 0 ? 1 / previous : '';
        freshness.textContent = '';
        calculate();
    });
    form.addEventListener('reset', () => {
        generation++;
        queueMicrotask(() => {
            freshness.textContent = '';
            if (['market-sentiment-tracker','bitcoin-halving-tracker','crypto-converter'].includes(slug)) load();
            else calculate();
        });
    });
    if (slug === 'market-sentiment-tracker' || slug === 'bitcoin-halving-tracker' || slug === 'crypto-converter') load();
    else calculate();
}

const root = document.querySelector('[data-crypto-tool]');
if (root) start(root);
