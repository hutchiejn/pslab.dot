<?php
    $meta_pixel = $meta_pixel ?? extension('meta_pixel') ?? (object) ['status' => false, 'credentials' => (object) []];
    $pixelId = $meta_pixel->credentials->pixel_id ?? null;
?>
<?php if($meta_pixel->status && !empty($pixelId)): ?>
    <script>
        (function(window, document, pixelId) {
            if (!pixelId) {
                return;
            }

            if (!window.fbq) {
                !function(f, b, e, v, n, t, s) {
                    if (f.fbq) {
                        return;
                    }
                    n = f.fbq = function() {
                        n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);
                    };
                    if (!f._fbq) {
                        f._fbq = n;
                    }
                    n.push = n;
                    n.loaded = true;
                    n.version = '2.0';
                    n.queue = [];
                    t = b.createElement(e);
                    t.async = true;
                    t.src = v;
                    s = b.getElementsByTagName(e)[0];
                    s.parentNode.insertBefore(t, s);
                }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
            }

            if (window.__metaPixelInitialized !== pixelId) {
                // Keep Meta's automatic button-click detection out of the explicit funnel.
                window.fbq('set', 'autoConfig', false, pixelId);
                window.fbq('init', pixelId);
                window.__metaPixelInitialized = pixelId;
            }

            window.trackMetaPixelEvent = function(eventName, parameters) {
                if (typeof window.fbq !== 'function' || !eventName) {
                    return;
                }

                window.fbq('track', eventName, parameters || {});
            };

            window.trackMetaPixelEvent('PageView');
        })(window, document, <?php echo json_encode($pixelId, 15, 512) ?>);
    </script>
    <noscript>
        <img
            height="1"
            width="1"
            style="display:none"
            src="https://www.facebook.com/tr?id=<?php echo e($pixelId); ?>&ev=PageView&noscript=1"
        />
    </noscript>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\configurations\meta-pixel.blade.php ENDPATH**/ ?>