/**
 * Extensions JavaScript
 * Handles initialization of third-party extensions
 */

// Google Analytics 4
window.initGoogleAnalytics = function(measurementId) {
    window.dataLayer = window.dataLayer || [];
    function gtag() {
        dataLayer.push(arguments);
    }
    gtag("js", new Date());
    gtag("config", measurementId);
};

// Tawk.to Chat Widget
window.initTawkTo = function(apiKey) {
    var Tawk_API = Tawk_API || {},
        Tawk_LoadStart = new Date();
    (function() {
        var s1 = document.createElement('script'),
            s0 = document.getElementsByTagName('script')[0];
        s1.async = true;
        s1.src = 'https://embed.tawk.to/' + apiKey;
        s1.charset = 'UTF-8';
        s1.setAttribute('crossorigin', '*');
        s0.parentNode.insertBefore(s1, s0);
    })();
};

// Trustlip Widget
window.initTrustlip = function(apiKey) {
    (function(w, d, s, u, a, b) {
        w['TrustlipObject'] = a;
        w[a] = w[a] || function() {
            (w[a].q = w[a].q || []).push(arguments)
        };
        b = d.createElement(s);
        b.async = 1;
        b.src = u;
        d.getElementsByTagName(s)[0].parentNode.insertBefore(b, d.getElementsByTagName(s)[0]);
    })(window, document, 'script', 'https://cdn.trustlip.com/widget.js', 'trustlip');
    trustlip('init', apiKey);
};

// Meta Pixel (Facebook Pixel)
window.initMetaPixel = function(pixelId) {
    !function(f, b, e, v, n, t, s) {
        if (f.fbq) return;
        n = f.fbq = function() {
            n.callMethod ?
                n.callMethod.apply(n, arguments) : n.queue.push(arguments)
        };
        if (!f._fbq) f._fbq = n;
        n.push = n;
        n.loaded = !0;
        n.version = '2.0';
        n.queue = [];
        t = b.createElement(e);
        t.async = !0;
        t.src = v;
        s = b.getElementsByTagName(e)[0];
        s.parentNode.insertBefore(t, s)
    }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', pixelId);
    fbq('track', 'PageView');
};
