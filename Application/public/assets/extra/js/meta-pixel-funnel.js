(function () {
    function init() {
        if (typeof window.trackMetaPixelEvent !== 'function') return;

        const form = document.getElementById('checkoutForm');
        if (form && !form.dataset.metaCheckoutTracked) {
            window.trackMetaPixelEvent('InitiateCheckout', {
                content_ids: [form.dataset.checkoutPlan],
                content_type: 'product',
                currency: form.dataset.checkoutCurrency,
                num_items: 1,
                value: Number(form.dataset.checkoutValue),
            });
            form.dataset.metaCheckoutTracked = '1';
        }

        const groups = document.querySelectorAll('[data-meta-pixel-view-content]');
        if (!groups.length || typeof IntersectionObserver !== 'function') return;

        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                const group = entry.target;
                if (!entry.isIntersecting || group.dataset.metaContentTracked) return;

                window.trackMetaPixelEvent('ViewContent', JSON.parse(group.dataset.metaPixelViewContent));
                group.dataset.metaContentTracked = '1';
                observer.unobserve(group);
            });
        }, { threshold: 0.1 });
        groups.forEach(function (group) { observer.observe(group); });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
