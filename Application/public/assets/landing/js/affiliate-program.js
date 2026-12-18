(() => {
    'use strict';
    const estimator = document.querySelector('[data-affiliate-estimator]');
    if (!estimator) return;

    const count = estimator.querySelector('#referral-estimate-count');
    const amount = estimator.querySelector('#referral-estimate-amount');
    const interval = estimator.querySelector('#referral-estimate-interval');
    const plan = estimator.querySelector('#referral-estimate-plan');
    const countLabel = estimator.querySelector('[data-estimate-count]');
    const result = estimator.querySelector('[data-estimate-result]');
    const presets = estimator.querySelectorAll('[data-estimate-preset]');
    const rate = Number(estimator.dataset.rate);
    const format = new Intl.NumberFormat(document.documentElement.lang || 'en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function update() {
        countLabel.value = count.value;
        presets.forEach(preset => preset.setAttribute('aria-pressed', String(preset.dataset.estimatePreset === count.value)));
        const valid = amount.validity.valid && Number.isFinite(amount.valueAsNumber);
        amount.setAttribute('aria-invalid', valid ? 'false' : 'true');
        if (!valid) {
            result.value = 'Enter a valid payment amount.';
            return;
        }
        const estimate = format.format(count.valueAsNumber * amount.valueAsNumber * rate / 100);
        result.value = estimator.dataset.currencyPosition === '1'
            ? `${estimator.dataset.currency} ${estimate}`
            : `${estimate} ${estimator.dataset.currency}`;
    }

    count.addEventListener('input', update);
    presets.forEach(preset => preset.addEventListener('click', () => {
        count.value = preset.dataset.estimatePreset;
        update();
    }));
    let customAmount = amount.value;
    amount.addEventListener('input', () => {
        customAmount = amount.value;
        update();
    });

    if (plan && interval) {
        const options = [...plan.querySelectorAll('option[data-interval]')];
        const custom = plan.querySelector('option[value=""]');

        function updatePayment() {
            const price = plan.selectedOptions[0].dataset.price;
            amount.readOnly = price !== undefined;
            amount.value = amount.readOnly ? Number(price).toFixed(2) : customAmount;
            update();
        }

        function updatePlans() {
            const current = plan.selectedOptions[0];
            const available = options.filter(option => option.dataset.interval === interval.value);
            const matching = available.find(option => option.dataset.tier === current?.dataset.tier);
            plan.replaceChildren(...available, custom);
            plan.value = (current === custom ? custom : (matching ?? available[0] ?? custom)).value;
            updatePayment();
        }

        interval.addEventListener('change', updatePlans);
        plan.addEventListener('change', updatePayment);
        updatePlans();
    } else {
        update();
    }
    estimator.hidden = false;
})();
