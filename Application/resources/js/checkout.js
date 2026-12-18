document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('checkoutForm');
    if (!form) return;

    const fingerprint = form.elements.namedItem('trial_browser_fingerprint');
    if (fingerprint) {
        window.fingerprintTracker?.getHash().then(hash => {
            if (typeof hash === 'string' && /^[a-f0-9]{32}$/i.test(hash)) {
                fingerprint.value = hash;
            }
        }).catch(() => {});
    }

});
