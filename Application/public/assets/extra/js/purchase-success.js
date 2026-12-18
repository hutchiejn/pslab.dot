(function () {
    function init() {
        const element = document.getElementById('purchase-success-data');
        if (!element) return;
        const data = JSON.parse(element.textContent);

        if (data.pending) {
            const key = 'pslab:confirmation:' + data.reference;
            try {
                const attempts = Number(sessionStorage.getItem(key) || 0);
                if (attempts < 12) {
                    sessionStorage.setItem(key, attempts + 1);
                    window.setTimeout(function () { window.location.reload(); }, 5000);
                }
            } catch (_) { /* The status link remains available without browser storage. */ }
            return;
        }

        const purchase = data.purchase;
        const trial = data.trial;
        const conversion = purchase || trial;
        if (!conversion) return;

        function once(channel, send) {
            const key = 'pslab:' + (purchase ? 'purchase:' : 'trial:') + channel + ':' + conversion.transaction_id;
            try {
                if (localStorage.getItem(key)) return;
            } catch (_) { /* Tracking still works when storage is unavailable. */ }
            if (window[key]) return;
            send();
            window[key] = true;
            // ponytail: browser-only deduplication; use server events for cross-device delivery.
            try { localStorage.setItem(key, '1'); } catch (_) {}
        }

        const { total, ...ecommerce } = purchase || {};
        if (purchase && data.google) {
            once('google:' + data.google, function () {
                window.dataLayer = window.dataLayer || [];
                function gtag() { window.dataLayer.push(arguments); }
                gtag('event', 'purchase', { ...ecommerce, send_to: data.google });
            });
        }
        if (data.meta) {
            function trackMetaConversion() {
                // The bootstrap queue alone does not mean Meta's library loaded.
                if (typeof window.fbq !== 'function' || typeof window.fbq.callMethod !== 'function') return;
                once('meta:' + data.meta, function () {
                    window.fbq('track', purchase ? 'Purchase' : 'StartTrial', purchase ? {
                        value: total,
                        currency: purchase.currency,
                        content_ids: purchase.items.map(function (item) { return item.item_id; }),
                        content_type: 'product',
                        num_items: 1,
                    } : { value: trial.value, currency: trial.currency }, { eventID: conversion.transaction_id });
                });
            }
            document.querySelector('script[src="https://connect.facebook.net/en_US/fbevents.js"]')
                ?.addEventListener('load', trackMetaConversion, { once: true });
            trackMetaConversion();
        }
        if (purchase) once('dataLayer', function () {
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({ event: 'pslab_purchase', ecommerce: ecommerce });
            window.dispatchEvent(new CustomEvent('pslab:purchase', { detail: purchase }));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
